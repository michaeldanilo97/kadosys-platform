<?php

declare(strict_types=1);

namespace Neo\Core\Middleware;

use Neo\Core\Auth;
use Neo\Core\MiddlewareInterface;
use Neo\Core\Request;

/** Login e recuperacao de senha: quem ja esta logado vai para o painel. */
final class GuestMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly array $config)
    {
    }

    public function handle(Request $request): void
    {
        if ((new Auth($this->config))->check()) {
            header('Location: ' . ($this->config['base_path'] ?? '') . '/painel');
            exit;
        }
    }
}
