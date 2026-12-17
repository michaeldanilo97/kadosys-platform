<?php

declare(strict_types=1);

namespace Neo\Core;

use Neo\Models\Usuario;

/**
 * Login, logout e usuario da sessao. A sessao expira por inatividade
 * (config sessao_inatividade) e e encerrada se o usuario for
 * desativado.
 */
final class Auth
{
    private const SESSION_USER_ID = '_neo_usuario_id';
    private const SESSION_ULTIMO_USO = '_neo_ultimo_uso';

    private static ?Usuario $cache = null;

    public function __construct(private readonly array $config)
    {
    }

    public function login(Usuario $usuario): void
    {
        Session::regenerate();
        Session::set(self::SESSION_USER_ID, $usuario->id);
        Session::set(self::SESSION_ULTIMO_USO, time());
        self::$cache = $usuario;
    }

    public function logout(): void
    {
        self::$cache = null;
        Session::destroy();
    }

    public function user(): ?Usuario
    {
        $id = Session::get(self::SESSION_USER_ID);

        if ($id === null) {
            return null;
        }

        $ultimo = (int) Session::get(self::SESSION_ULTIMO_USO, 0);

        if ($ultimo > 0 && time() - $ultimo > (int) ($this->config['sessao_inatividade'] ?? 14400)) {
            $this->logout();

            return null;
        }

        if (self::$cache === null || self::$cache->id !== (int) $id) {
            self::$cache = Usuario::find((int) $id);
        }

        if (self::$cache === null || !self::$cache->ativo) {
            $this->logout();

            return null;
        }

        Session::set(self::SESSION_ULTIMO_USO, time());

        return self::$cache;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }
}
