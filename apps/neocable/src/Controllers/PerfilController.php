<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Avatar;
use Neo\Core\Controller;
use Neo\Models\LogOperacao;
use Neo\Models\Usuario;

/** Meu perfil: foto, cargo, contatos de trabalho, "sobre" e troca da propria senha. */
final class PerfilController extends Controller
{
    private const FOTO_MAXIMA = 5 * 1024 * 1024;
    private const LADO = 320;

    public function mostrar(): void
    {
        $this->pagina('perfil.index', 'Meu perfil', 'perfil', ['form' => $this->dadosDevolvidos()]);
    }

    public function salvar(): void
    {
        $d = [];

        foreach (['cargo' => 80, 'telefone' => 30, 'ramal' => 20, 'sobre' => 500] as $campo => $max) {
            $valor = $this->request->input($campo, '');
            $d[$campo] = trim(is_string($valor) ? $valor : '');

            if (mb_strlen($d[$campo]) > $max) {
                $this->voltarComErro('O campo ' . $campo . ' aceita até ' . $max . ' caracteres.', '/perfil', $d);
            }
        }

        $d['email_lembretes'] = $this->request->input('email_lembretes') === '1';
        $usuario = $this->usuario();
        Usuario::atualizarPerfil($usuario->id, $d);
        LogOperacao::registrar($usuario->id, 'perfil_atualizado', null, [], $this->ip());
        $this->sucesso('Perfil atualizado.');
        $this->redirect('/perfil');
    }

    public function enviarFoto(): void
    {
        $arquivo = $this->arquivoEnviado('foto', '/perfil', self::FOTO_MAXIMA, 'uma foto (JPG, PNG ou WEBP)');
        $tipo = (new \finfo(FILEINFO_MIME_TYPE))->file($arquivo['tmp_name']);
        $info = @getimagesize($arquivo['tmp_name']);

        if (!in_array($tipo, ['image/jpeg', 'image/png', 'image/webp'], true) || $info === false) {
            $this->voltarComErro('Formato não aceito: envie JPG, PNG ou WEBP.', '/perfil');
        }

        if ($info[0] * $info[1] > 40_000_000 || $info[0] < 32 || $info[1] < 32) {
            $this->voltarComErro('Imagem com tamanho fora do esperado (mínimo 32 px, máximo 40 megapixels).', '/perfil');
        }

        // Regrava a imagem (quadrada, 320 px, JPEG): tira metadados (localizacao do celular etc.)
        // e garante que o arquivo publicado e so uma imagem.
        $origem = @imagecreatefromstring((string) file_get_contents($arquivo['tmp_name']));

        if ($origem === false) {
            $this->voltarComErro('Não foi possível ler a imagem.', '/perfil');
        }

        $lado = min(imagesx($origem), imagesy($origem));
        $destino = imagecreatetruecolor(self::LADO, self::LADO);
        imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255));
        imagecopyresampled($destino, $origem, 0, 0, intdiv(imagesx($origem) - $lado, 2), intdiv(imagesy($origem) - $lado, 2), self::LADO, self::LADO, $lado, $lado);
        $pasta = dirname(__DIR__, 2) . '/public/' . Avatar::PASTA;

        if (!is_dir($pasta)) {
            mkdir($pasta, 0755, true);
        }

        $nome = bin2hex(random_bytes(12)) . '.jpg';

        if (!imagejpeg($destino, $pasta . '/' . $nome, 86)) {
            $this->voltarComErro('Não foi possível salvar a foto no servidor.', '/perfil');
        }

        $usuario = $this->usuario();
        $this->apagar(Usuario::definirFoto($usuario->id, $nome));
        LogOperacao::registrar($usuario->id, 'perfil_foto', null, [], $this->ip());
        $this->sucesso('Foto atualizada.');
        $this->redirect('/perfil');
    }

    public function removerFoto(): void
    {
        $this->apagar(Usuario::definirFoto($this->usuario()->id, null));
        $this->sucesso('Foto removida.');
        $this->redirect('/perfil');
    }

    public function trocarSenha(): void
    {
        $usuario = $this->usuario();

        if (!$usuario->verificarSenha((string) $this->request->input('senha_atual', ''))) {
            $this->falha('A senha atual está incorreta.');
            $this->redirect('/perfil');
        }

        $erro = AuthController::validarSenha((string) $this->request->input('senha', ''), (string) $this->request->input('senha_confirmacao', ''));

        if ($erro !== null) {
            $this->falha($erro);
            $this->redirect('/perfil');
        }

        Usuario::trocarSenha($usuario->id, (string) $this->request->input('senha'));
        LogOperacao::registrar($usuario->id, 'senha_alterada', null, [], $this->ip());
        $this->sucesso('Senha alterada.');
        $this->redirect('/perfil');
    }

    private function apagar(?string $arquivo): void
    {
        if (Avatar::valido($arquivo)) {
            @unlink(dirname(__DIR__, 2) . '/public/' . Avatar::PASTA . '/' . $arquivo);
        }
    }
}
