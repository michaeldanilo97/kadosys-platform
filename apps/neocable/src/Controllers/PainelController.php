<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Menu;
use Neo\Core\Noticias;
use Neo\Core\Router;

final class PainelController extends Controller
{
    /** Pagina inicial: o que o usuario pode acessar. */
    public function index(): void
    {
        $this->pagina('painel.index', 'Início', 'inicio', ['modulos' => Menu::doUsuario($this->usuario())]);
    }

    /** Paginas do Comercial ainda nao entregues: explicam o que vira e em qual fase. */
    public function modulo(string $chave): void
    {
        $item = Menu::item($chave);

        if ($item === null) {
            Router::erro(404, 'Página não encontrada', 'O endereço acessado não existe.', $this->config);
        }

        $this->pagina('modulos.em-construcao', $item['rotulo'], $chave, ['item' => $item]);
    }

    /** Noticias do segmento para a faixa do cabecalho (JSON, cache de 30 min no servidor). */
    public function noticias(): void
    {
        $dados = Noticias::ultimas();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, max-age=300');
        echo json_encode([
            'atualizado' => $dados['atualizado'],
            'itens' => array_map(static fn (array $n): array => [
                'assunto' => $n['assunto'], 'rotulo' => $n['rotulo'], 'titulo' => $n['titulo'], 'fonte' => $n['fonte'], 'link' => $n['link'], 'data' => $n['data'],
            ], array_slice($dados['itens'], 0, 24)),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function logistica(): void
    {
        $this->pagina('modulos.logistica', 'Logística', 'logistica');
    }
}
