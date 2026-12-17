<?php

declare(strict_types=1);

namespace Neo\Core;

use Neo\Core\Middleware\PermissaoMiddleware;

/**
 * Router com parametros ({id}), middlewares por rota e duas protecoes
 * aplicadas no backend a toda rota:
 *  - "perm:chave" na lista de middlewares exige essa permissao
 *    ("perm:a|b": qualquer uma delas)
 *    (PermissaoMiddleware); "gestor" exige o perfil gestor;
 *  - todo POST precisa do token CSRF da sessao.
 */
final class Router
{
    /** @var array<int, array{method:string, regex:string, handler:mixed, middlewares:array}> */
    private array $routes = [];

    public function __construct(
        private readonly Request $request,
        private readonly string $basePath,
        private readonly array $config = [],
    ) {
    }

    public function get(string $pattern, mixed $handler, array $middlewares = []): void
    {
        $this->addRoute('GET', $pattern, $handler, $middlewares);
    }

    public function post(string $pattern, mixed $handler, array $middlewares = []): void
    {
        $this->addRoute('POST', $pattern, $handler, $middlewares);
    }

    private function addRoute(string $method, string $pattern, mixed $handler, array $middlewares): void
    {
        $regex = preg_replace('#\{([a-zA-Z_]+)\}#', '(?P<$1>[^/]+)', $pattern);
        $this->routes[] = ['method' => $method, 'regex' => '#^' . $regex . '$#', 'handler' => $handler, 'middlewares' => $middlewares];
    }

    public function dispatch(): void
    {
        $uri = $this->request->uri;

        if ($this->basePath !== '' && str_starts_with($uri, $this->basePath)) {
            $uri = substr($uri, strlen($this->basePath));
        }

        $uri = $uri === '' ? '/' : $uri;

        foreach ($this->routes as $route) {
            if ($route['method'] !== $this->request->method || !preg_match($route['regex'], $uri, $matches)) {
                continue;
            }

            // Arquivo maior que o limite do PHP: o corpo chega vazio (sem o token).
            if ($this->request->method === 'POST' && $this->request->body === [] && (int) ($this->request->server['CONTENT_LENGTH'] ?? 0) > self::limitePost()) {
                self::erro(413, 'Arquivo grande demais', 'O arquivo passa do limite de envio do servidor (' . ini_get('post_max_size') . '). Envie um arquivo menor.', $this->config);
            }

            if ($this->request->method === 'POST' && !Csrf::verify(is_string($this->request->input('_csrf_token')) ? $this->request->input('_csrf_token') : null)) {
                self::erro(419, 'Sessão expirada', 'O formulário expirou. Volte, recarregue a página e tente de novo.', $this->config);
            }

            foreach ($route['middlewares'] as $middleware) {
                $this->executarMiddleware($middleware);
            }

            $params = array_filter($matches, static fn ($key) => is_string($key), ARRAY_FILTER_USE_KEY);
            // [Controller, metodo, ...argumentos fixos] + parametros da URL
            [$controllerClass, $method] = $route['handler'];
            $fixos = array_slice($route['handler'], 2);
            (new $controllerClass($this->request, $this->config))->$method(...$fixos, ...array_values($params));

            return;
        }

        self::erro(404, 'Página não encontrada', 'O endereço acessado não existe.', $this->config);
    }

    /** post_max_size em bytes. */
    public static function limitePost(): int
    {
        $valor = trim((string) ini_get('post_max_size'));
        $numero = (int) $valor;

        return match (strtoupper(substr($valor, -1))) {
            'G' => $numero * 1024 ** 3,
            'M' => $numero * 1024 ** 2,
            'K' => $numero * 1024,
            default => $numero,
        } ?: PHP_INT_MAX;
    }

    private function executarMiddleware(string $middleware): void
    {
        if (str_starts_with($middleware, 'perm:')) {
            (new PermissaoMiddleware($this->config, substr($middleware, 5)))->handle($this->request);

            return;
        }

        if ($middleware === 'gestor') {
            (new PermissaoMiddleware($this->config, null))->handle($this->request);

            return;
        }

        /** @var MiddlewareInterface $instancia */
        $instancia = new $middleware($this->config);
        $instancia->handle($this->request);
    }

    /** Pagina de erro (403, 404, 419) e encerra. */
    public static function erro(int $status, string $titulo, string $mensagem, array $config): never
    {
        http_response_code($status);

        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'erro' => $mensagem], JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo View::render('erros.erro', ['config' => $config, 'status' => $status, 'titulo' => $titulo, 'mensagem' => $mensagem, 'pageTitle' => $titulo . ' - NeoCable Intelligence'], 'auth');
        exit;
    }
}
