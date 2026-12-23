<?php

declare(strict_types=1);

namespace Alelupi;

/**
 * Acesso do responsavel pelo canal ao painel /admin (mensagens de contato).
 * A senha fica cifrada em config/app.local.php ('admin' => ['senha_hash' => ...]),
 * criado no servidor: o site so mostra a linha pronta para colar, nunca grava.
 */
final class Admin
{
    public const MAX_FALHAS = 5;
    public const BLOQUEIO_MIN = 15;
    public const SESSAO_HORAS = 8;

    public static function hash(): string
    {
        return (string) App::config('admin.senha_hash');
    }

    public static function configurado(): bool
    {
        return str_starts_with(self::hash(), '$2y$') || str_starts_with(self::hash(), '$argon2');
    }

    public static function logado(): bool
    {
        $t = $_SESSION['admin'] ?? 0;

        if (!self::configurado() || !is_int($t) || $t < time() - self::SESSAO_HORAS * 3600) {
            unset($_SESSION['admin']);

            return false;
        }

        $_SESSION['admin'] = time();

        return true;
    }

    /** @return true|string */
    public static function entrar(string $senha, string $ip): bool|string
    {
        $chave = 'admin:' . $ip;
        $pdo = Db::pdo();
        $st = $pdo->prepare('SELECT falhas, desde FROM tentativas WHERE chave = ?');
        $st->execute([$chave]);
        $t = $st->fetch();

        if ($t && strtotime($t['desde']) >= time() - self::BLOQUEIO_MIN * 60 && (int) $t['falhas'] >= self::MAX_FALHAS) {
            return 'Muitas tentativas. Espere ' . self::BLOQUEIO_MIN . ' minutos.';
        }

        if (!self::configurado() || !password_verify($senha, self::hash())) {
            $pdo->prepare('DELETE FROM tentativas WHERE chave = ? AND desde < ?')->execute([$chave, date('c', time() - self::BLOQUEIO_MIN * 60)]);
            $pdo->prepare('INSERT INTO tentativas (chave, falhas, desde) VALUES (?, 1, ?) ON CONFLICT (chave) DO UPDATE SET falhas = falhas + 1')->execute([$chave, date('c')]);

            return 'Senha incorreta.';
        }

        $pdo->prepare('DELETE FROM tentativas WHERE chave = ?')->execute([$chave]);
        session_regenerate_id(true);
        $_SESSION['admin'] = time();

        return true;
    }

    public static function sair(): void
    {
        unset($_SESSION['admin']);
        session_regenerate_id(true);
    }
}
