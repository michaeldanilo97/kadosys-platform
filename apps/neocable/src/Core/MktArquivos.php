<?php

declare(strict_types=1);

namespace Neo\Core;

/**
 * Arquivos do marketing (catalogos, banners, fichas...). Ficam em
 * storage/marketing (fora do public, com "Require all denied") e saem so
 * pelo controller, que confere a permissao ou o link do cliente.
 *
 * Imagens ganham uma previa JPEG reduzida (GD); a imagem original continua
 * disponivel para download em alta.
 */
final class MktArquivos
{
    public const PASTA = 'storage/marketing';
    public const MAXIMO = 60 * 1024 * 1024;

    /** extensao => [mime gravado, mimes aceitos do finfo] */
    public const TIPOS = [
        'pdf' => ['application/pdf', ['application/pdf']],
        'jpg' => ['image/jpeg', ['image/jpeg']],
        'jpeg' => ['image/jpeg', ['image/jpeg']],
        'png' => ['image/png', ['image/png']],
        'webp' => ['image/webp', ['image/webp']],
        'gif' => ['image/gif', ['image/gif']],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream']],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream']],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream']],
        'mp4' => ['video/mp4', ['video/mp4', 'application/mp4']],
        'zip' => ['application/zip', ['application/zip', 'application/x-zip-compressed']],
    ];

    /** Mostrados no navegador (com ?ver=1); o resto sempre baixa. */
    public const EM_LINHA = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'video/mp4'];

    public static function pasta(): string
    {
        $pasta = dirname(__DIR__, 2) . '/' . self::PASTA;

        if (!is_dir($pasta)) {
            mkdir($pasta, 0750, true);
            file_put_contents($pasta . '/.htaccess', "Require all denied\n");
        }

        return $pasta;
    }

    public static function valido(?string $arquivo): bool
    {
        return $arquivo !== null && preg_match('/^[a-f0-9]{32}$/', $arquivo) === 1;
    }

    public static function caminho(string $arquivo): ?string
    {
        return self::valido($arquivo) && is_file(self::pasta() . '/' . $arquivo) ? self::pasta() . '/' . $arquivo : null;
    }

    public static function aceitos(): string
    {
        return implode(',', array_map(static fn ($e) => '.' . $e, array_keys(self::TIPOS)));
    }

    /**
     * Valida e guarda um upload ($_FILES de um campo).
     * @return array{arquivo:string, nome_original:string, mime:string, tamanho:int, previa:?string}
     */
    public static function salvar(array $f): array
    {
        if (in_array($f['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new \InvalidArgumentException('O arquivo passou do limite de upload do servidor (' . ini_get('upload_max_filesize') . '). Peça para aumentar upload_max_filesize e post_max_size no PHP do cPanel.');
        }

        if (($f['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            throw new \InvalidArgumentException('O envio do arquivo falhou. Tente de novo.');
        }

        $nome = mb_substr(basename(str_replace('\\', '/', (string) $f['name'])), 0, 190);
        $ext = mb_strtolower(pathinfo($nome, PATHINFO_EXTENSION));

        if (!isset(self::TIPOS[$ext])) {
            throw new \InvalidArgumentException('Tipo de arquivo não aceito. Use PDF, imagem (JPG, PNG, WEBP, GIF), PowerPoint, Word, Excel, MP4 ou ZIP.');
        }

        if ((int) $f['size'] > self::MAXIMO || (int) $f['size'] <= 0) {
            throw new \InvalidArgumentException('Arquivo vazio ou maior que ' . intdiv(self::MAXIMO, 1048576) . ' MB.');
        }

        [$mime, $aceitos] = self::TIPOS[$ext];
        $real = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $f['tmp_name']);

        if (!in_array($real, $aceitos, true)) {
            throw new \InvalidArgumentException('O conteúdo de "' . $nome . '" não corresponde à extensão .' . $ext . '.');
        }

        $imagem = str_starts_with($mime, 'image/');

        if ($imagem && @getimagesize((string) $f['tmp_name']) === false) {
            throw new \InvalidArgumentException('Imagem inválida.');
        }

        $arquivo = bin2hex(random_bytes(16));

        if (!move_uploaded_file((string) $f['tmp_name'], self::pasta() . '/' . $arquivo)) {
            throw new \RuntimeException('Não foi possível salvar o arquivo no servidor.');
        }

        return [
            'arquivo' => $arquivo,
            'nome_original' => $nome,
            'mime' => $mime,
            'tamanho' => (int) $f['size'],
            'previa' => $imagem ? self::previa(self::pasta() . '/' . $arquivo, 960) : null,
        ];
    }

    /** Imagem enviada so para exibir (banner de campanha, capa): vira JPEG. */
    public static function salvarImagem(array $f, int $largura = 1920): string
    {
        if (($f['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            throw new \InvalidArgumentException('O envio da imagem falhou (limite do servidor: ' . ini_get('upload_max_filesize') . ').');
        }

        $real = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $f['tmp_name']);

        if (!in_array($real, ['image/jpeg', 'image/png', 'image/webp'], true) || (int) $f['size'] > 15 * 1048576) {
            throw new \InvalidArgumentException('Use uma imagem JPG, PNG ou WEBP de até 15 MB.');
        }

        $previa = self::previa((string) $f['tmp_name'], $largura);

        if ($previa === null) {
            throw new \InvalidArgumentException('Não foi possível ler a imagem.');
        }

        return $previa;
    }

    /** JPEG reduzido (largura maxima), com fundo branco onde era transparente. */
    public static function previa(string $origem, int $largura): ?string
    {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }

        $info = @getimagesize($origem);

        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 60_000_000) {
            return null;
        }

        $img = @imagecreatefromstring((string) file_get_contents($origem));

        if ($img === false) {
            return null;
        }

        $w = min($largura, $info[0]);
        $h = max(1, (int) round($info[1] * $w / $info[0]));
        $saida = imagecreatetruecolor($w, $h);
        imagefill($saida, 0, 0, (int) imagecolorallocate($saida, 255, 255, 255));
        imagecopyresampled($saida, $img, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
        $arquivo = bin2hex(random_bytes(16));
        $ok = imagejpeg($saida, self::pasta() . '/' . $arquivo, 84);
        imagedestroy($img);
        imagedestroy($saida);

        return $ok ? $arquivo : null;
    }

    public static function apagar(?string ...$arquivos): void
    {
        foreach ($arquivos as $a) {
            if (self::valido($a)) {
                @unlink(self::pasta() . '/' . $a);
            }
        }
    }

    /** Envia o arquivo. $emLinha so vale para PDF, imagem e MP4. */
    public static function enviar(string $arquivo, string $mime, string $nome, bool $emLinha, bool $cachePublico = false): never
    {
        $caminho = self::caminho($arquivo);

        if ($caminho === null) {
            http_response_code(404);
            exit('Arquivo não encontrado.');
        }

        $emLinha = $emLinha && in_array($mime, self::EM_LINHA, true);
        $nome = str_replace(['"', '\\', "\r", "\n"], '', $nome);
        header('Content-Type: ' . ($emLinha ? $mime : 'application/octet-stream'));
        header('Content-Length: ' . filesize($caminho));
        header('Content-Disposition: ' . ($emLinha ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\x20-\x7E]/', '_', $nome) . '"; filename*=UTF-8\'\'' . rawurlencode($nome));
        header('X-Content-Type-Options: nosniff');
        // PDF precisa abrir num quadro da propria pagina (visualizador)
        header('X-Frame-Options: SAMEORIGIN');
        header($mime === 'application/pdf' ? "Content-Security-Policy: frame-ancestors 'self'" : "Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'; sandbox");
        header('Cache-Control: ' . ($cachePublico ? 'public, max-age=86400' : 'private, max-age=300'));
        readfile($caminho);
        exit;
    }

    public static function tamanhoTexto(?int $bytes): string
    {
        $bytes = (int) $bytes;

        return match (true) {
            $bytes >= 1048576 => number_format($bytes / 1048576, 1, ',', '.') . ' MB',
            $bytes >= 1024 => number_format($bytes / 1024, 0, ',', '.') . ' KB',
            default => $bytes . ' B',
        };
    }
}
