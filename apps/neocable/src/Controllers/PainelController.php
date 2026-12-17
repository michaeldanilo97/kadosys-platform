<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Menu;
use Neo\Core\Router;

final class PainelController extends Controller
{
    /** Pagina inicial: o que o usuario pode acessar e o andamento das fases. */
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

    public function logistica(): void
    {
        $this->pagina('modulos.logistica', 'Logística', 'logistica');
    }
}
