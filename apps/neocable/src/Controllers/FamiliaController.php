<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Router;
use Neo\Models\Familia;
use Neo\Models\Produto;

/**
 * Familias de cabos (SECAO / SUBGRUPO / SUBGRUPO 02) e fotos proprias da
 * Neocable. Indicadores de venda por familia entram na Fase 5.
 */
final class FamiliaController extends Controller
{
    private const PASTA_FOTOS = 'uploads/familias';
    private const TIPOS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    private const TAMANHO_MAXIMO = 5 * 1024 * 1024;

    public function index(): void
    {
        $this->pagina('familias.index', 'Famílias de cabos', 'produtos', ['arvore' => Familia::arvore()]);
    }

    public function ver(string $id): void
    {
        $familia = $this->buscar($id);
        $fotos = Familia::fotos();
        $this->pagina('familias.ver', Familia::nome($familia), 'produtos', [
            'familia' => $familia,
            'fotos' => $fotos,
            'foto' => Familia::fotoDe($familia, $fotos),
            'produtos' => Produto::buscar(['familia' => (string) $familia['id']], 1, 1000)['itens'],
        ]);
    }

    public function renomear(string $id): void
    {
        $familia = $this->buscar($id);
        $nome = trim(preg_replace('/\s+/u', ' ', (string) $this->request->input('nome_exibicao', '')) ?? '');

        if (mb_strlen($nome) > 160) {
            $this->voltarComErro('Nome de exibição até 160 caracteres.', '/comercial/familias/' . $familia['id']);
        }

        Familia::renomear($familia, $nome !== '' ? $nome : null, $this->usuario()->id);
        $this->sucesso($nome !== '' ? 'Nome de exibição salvo.' : 'Nome de exibição removido (volta a usar o nome da regra: Subgrupo 02, ou NU + Seção).');
        $this->redirect('/comercial/familias/' . $familia['id']);
    }

    public function enviarFoto(string $id): void
    {
        $familia = $this->buscar($id);
        $voltar = '/comercial/familias/' . $familia['id'];
        $nivel = (string) $this->request->input('nivel', '');

        if (!isset(Familia::NIVEIS[$nivel])) {
            $this->voltarComErro('Escolha para qual nível é a foto.', $voltar);
        }

        $arquivo = $this->request->file('foto');

        if ($arquivo === null || $arquivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'])) {
            $this->voltarComErro('Escolha uma imagem (JPG, PNG ou WEBP).', $voltar);
        }

        if ($arquivo['size'] > self::TAMANHO_MAXIMO) {
            $this->voltarComErro('Imagem maior que 5 MB.', $voltar);
        }

        // Tipo pelo conteudo (nao pelo nome) e precisa ser imagem de verdade.
        $tipo = (new \finfo(FILEINFO_MIME_TYPE))->file($arquivo['tmp_name']);

        if (!isset(self::TIPOS[$tipo]) || @getimagesize($arquivo['tmp_name']) === false) {
            $this->voltarComErro('Formato não aceito: envie JPG, PNG ou WEBP.', $voltar);
        }

        $pasta = $this->pastaFotos();
        $nome = bin2hex(random_bytes(12)) . '.' . self::TIPOS[$tipo];

        if (!move_uploaded_file($arquivo['tmp_name'], $pasta . '/' . $nome)) {
            $this->voltarComErro('Não foi possível salvar a imagem no servidor.', $voltar);
        }

        $anterior = Familia::definirFoto($nivel, Familia::chaveFoto($nivel, $familia), $nome, $this->usuario()->id);
        $this->apagar($anterior);
        $this->sucesso('Foto salva para ' . mb_strtolower(Familia::NIVEIS[$nivel]) . '.');
        $this->redirect($voltar);
    }

    public function removerFoto(string $id): void
    {
        $familia = $this->buscar($id);
        $nivel = (string) $this->request->input('nivel', '');

        if (isset(Familia::NIVEIS[$nivel])) {
            $this->apagar(Familia::removerFoto($nivel, Familia::chaveFoto($nivel, $familia), $this->usuario()->id));
            $this->sucesso('Foto removida.');
        }

        $this->redirect('/comercial/familias/' . $familia['id']);
    }

    private function pastaFotos(): string
    {
        $pasta = dirname(__DIR__, 2) . '/public/' . self::PASTA_FOTOS;

        if (!is_dir($pasta)) {
            mkdir($pasta, 0755, true);
        }

        // Nada executa nesta pasta: so imagens sao servidas.
        if (!is_file($pasta . '/.htaccess')) {
            file_put_contents($pasta . '/.htaccess', "Options -Indexes -ExecCGI\nRemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar\nRemoveType .php .phtml .phar\n<FilesMatch \"(?i)\\.(php\\d?|phtml|phar|cgi|pl|py|sh)$\">\n    Require all denied\n</FilesMatch>\n<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n");
        }

        return $pasta;
    }

    private function apagar(?string $arquivo): void
    {
        if ($arquivo !== null && preg_match('/^[a-f0-9]{24}\.(jpg|png|webp)$/', $arquivo)) {
            @unlink(dirname(__DIR__, 2) . '/public/' . self::PASTA_FOTOS . '/' . $arquivo);
        }
    }

    private function buscar(string $id): array
    {
        $familia = ctype_digit($id) ? Familia::find((int) $id) : null;

        if ($familia === null) {
            Router::erro(404, 'Família não encontrada', 'Esta família não existe.', $this->config);
        }

        return $familia;
    }
}
