<?php

declare(strict_types=1);

namespace Neo\Core;

use Neo\Models\Usuario;

abstract class Controller
{
    public function __construct(
        protected readonly Request $request,
        protected readonly array $config,
    ) {
    }

    /** Usuario logado (rotas com AuthMiddleware sempre tem um). */
    protected function usuario(): Usuario
    {
        $usuario = (new Auth($this->config))->user();

        if ($usuario === null) {
            $this->redirect('/login');
        }

        return $usuario;
    }

    /** Pagina atual (?pagina=N), minimo 1. */
    protected function paginaAtual(): int
    {
        $p = (string) $this->request->input('pagina', '1');

        return ctype_digit($p) && (int) $p > 0 ? (int) $p : 1;
    }

    /** Volta para a pagina anterior (mesmo modulo) com mensagem de erro. */
    protected function voltarComErro(string $mensagem, string $para, array $dados = []): never
    {
        $this->falha($mensagem);

        if ($dados !== []) {
            Session::flash('neo_form', $dados);
        }

        $this->redirect($para);
    }

    /** Dados do formulario devolvidos apos erro (ou null). */
    protected function dadosDevolvidos(): ?array
    {
        $dados = Session::flash('neo_form');

        return is_array($dados) ? $dados : null;
    }

    /** Renderiza uma pagina do painel (layout com menu). */
    protected function pagina(string $view, string $titulo, string $menu, array $data = []): void
    {
        echo $this->view($view, $data + [
            'pageTitle' => $titulo . ' - NeoCable Intelligence',
            'titulo' => $titulo,
            'menuAtivo' => $menu,
            'usuario' => $this->usuario(),
            'flash' => Session::flash('neo_flash'),
            'flashErro' => Session::flash('neo_flash_erro'),
        ], 'app');
    }

    protected function view(string $view, array $data = [], ?string $layout = null): string
    {
        $data['config'] = $this->config;
        $data['csrf'] = Csrf::field();

        return View::render($view, $data, $layout);
    }

    protected function sucesso(string $mensagem): void
    {
        Session::flash('neo_flash', $mensagem);
    }

    protected function falha(string $mensagem): void
    {
        Session::flash('neo_flash_erro', $mensagem);
    }

    protected function redirect(string $path): never
    {
        header('Location: ' . $this->url($path));
        exit;
    }

    protected function url(string $path = '/'): string
    {
        $base = $this->config['base_path'] ?? '';
        $path = '/' . ltrim($path, '/');

        return $path === '/' ? ($base === '' ? '/' : $base) : $base . $path;
    }

    protected function urlAbsoluta(string $path): string
    {
        $host = (string) ($this->request->server['HTTP_HOST'] ?? 'neo.kadosys.com.br');
        $https = !empty($this->request->server['HTTPS']) && $this->request->server['HTTPS'] !== 'off';

        return ($https ? 'https://' : 'http://') . $host . $this->url($path);
    }

    protected function ip(): string
    {
        return substr((string) ($this->request->server['REMOTE_ADDR'] ?? ''), 0, 45);
    }
}
