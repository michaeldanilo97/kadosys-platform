<?php

declare(strict_types=1);

namespace Neo\Core\Middleware;

use Neo\Core\Auth;
use Neo\Core\MiddlewareInterface;
use Neo\Core\Request;
use Neo\Core\Router;
use Neo\Models\LogOperacao;

/**
 * Exige uma permissao (ou, com $chave null, o perfil gestor). "a|b" aceita
 * qualquer uma das permissoes listadas. Sem ela:
 * HTTP 403, registrado no log de operacoes. Vem depois do AuthMiddleware.
 */
final class PermissaoMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly array $config, private readonly ?string $chave)
    {
    }

    public function handle(Request $request): void
    {
        $usuario = (new Auth($this->config))->user();

        if ($usuario === null) {
            header('Location: ' . ($this->config['base_path'] ?? '') . '/login');
            exit;
        }

        $permitido = $this->chave === null
            ? $usuario->ehGestor()
            : array_filter(explode('|', $this->chave), static fn (string $c): bool => $usuario->pode($c)) !== [];

        if (!$permitido) {
            LogOperacao::registrar($usuario->id, 'acesso_negado', $this->chave ?? 'gestor', ['uri' => $request->uri, 'metodo' => $request->method], (string) ($request->server['REMOTE_ADDR'] ?? ''));
            Router::erro(403, 'Acesso não permitido', 'Seu usuário não tem permissão para esta área. Peça ao gestor para liberar.', $this->config);
        }
    }
}
