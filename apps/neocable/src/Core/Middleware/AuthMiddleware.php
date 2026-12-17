<?php

declare(strict_types=1);

namespace Neo\Core\Middleware;

use Neo\Core\Auth;
use Neo\Core\MiddlewareInterface;
use Neo\Core\Request;

/** Rotas internas: exige login (sessao valida e usuario ativo). */
final class AuthMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly array $config)
    {
    }

    public function handle(Request $request): void
    {
        if (!(new Auth($this->config))->check()) {
            if (str_contains((string) ($request->server['HTTP_ACCEPT'] ?? ''), 'application/json')) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'erro' => 'Sessão expirada. Entre novamente.'], JSON_UNESCAPED_UNICODE);
                exit;
            }

            header('Location: ' . ($this->config['base_path'] ?? '') . '/login');
            exit;
        }
    }
}
