<?php

declare(strict_types=1);

namespace Alelupi;

/** Sessao, protecao CSRF e mensagens rapidas. */
final class Sessao
{
    public static function iniciar(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        session_save_path(App::storage('sessoes'));
        session_name('alelupi');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string) (60 * 60 * 24 * 30));
        session_start();
    }

    public static function token(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
    }

    public static function csrfOk(?string $t): bool
    {
        return is_string($t) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
    }

    public static function campoCsrf(): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::token() . '">';
    }

    public static function perfilId(): ?int
    {
        return isset($_SESSION['perfil']) ? (int) $_SESSION['perfil'] : null;
    }

    public static function entrar(int $id): void
    {
        session_regenerate_id(true);
        $_SESSION['perfil'] = $id;
    }

    public static function sair(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function aviso(?string $msg = null): ?string
    {
        if ($msg !== null) {
            $_SESSION['aviso'] = $msg;

            return null;
        }

        $m = $_SESSION['aviso'] ?? null;
        unset($_SESSION['aviso']);

        return $m;
    }
}
