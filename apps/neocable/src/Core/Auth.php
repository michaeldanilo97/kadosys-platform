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

    /** "Manter conectado": cookie com seletor + validador; no banco so o hash do validador. */
    private const COOKIE = 'neo_lembrar';
    private const DIAS = 30;

    public function login(Usuario $usuario, bool $manterConectado = false): void
    {
        Session::regenerate();
        Session::set(self::SESSION_USER_ID, $usuario->id);
        Session::set(self::SESSION_ULTIMO_USO, time());
        self::$cache = $usuario;

        if ($manterConectado) {
            $this->criarLembranca($usuario->id);
        }
    }

    public function logout(): void
    {
        self::$cache = null;
        [$seletor] = $this->cookie();

        if ($seletor !== null) {
            Database::connection()->prepare('DELETE FROM sessoes_lembradas WHERE seletor = ?')->execute([$seletor]);
        }

        $this->apagarCookie();
        Session::destroy();
    }

    /** Encerra todos os "manter conectado" do usuario (troca de senha, desativacao). */
    public static function esquecerAparelhos(int $usuarioId): void
    {
        Database::connection()->prepare('DELETE FROM sessoes_lembradas WHERE usuario_id = ?')->execute([$usuarioId]);
    }

    private function criarLembranca(int $usuarioId): void
    {
        $seletor = bin2hex(random_bytes(12));
        $validador = bin2hex(random_bytes(32));
        $pdo = Database::connection();
        $pdo->exec('DELETE FROM sessoes_lembradas WHERE expira_em < NOW()');
        $pdo->prepare('INSERT INTO sessoes_lembradas (usuario_id, seletor, validador_hash, expira_em, user_agent) VALUES (?, ?, ?, NOW() + INTERVAL ' . self::DIAS . ' DAY, ?)')
            ->execute([$usuarioId, $seletor, hash('sha256', $validador), mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 190)]);
        $this->gravarCookie($seletor . ':' . $validador, time() + self::DIAS * 86400);
    }

    /** Id do usuario do cookie "manter conectado", se valido. */
    private function usuarioDoCookie(): ?int
    {
        [$seletor, $validador] = $this->cookie();

        if ($seletor === null) {
            return null;
        }

        try {
            $stmt = Database::connection()->prepare('SELECT usuario_id, validador_hash FROM sessoes_lembradas WHERE seletor = ? AND expira_em > NOW()');
            $stmt->execute([$seletor]);
            $linha = $stmt->fetch();
        } catch (\PDOException) {
            return null; // tabela ainda nao criada (antes da migracao)
        }

        if (!$linha || !hash_equals((string) $linha['validador_hash'], hash('sha256', $validador))) {
            $this->apagarCookie();

            return null;
        }

        Database::connection()->prepare('UPDATE sessoes_lembradas SET ultimo_uso_em = NOW() WHERE seletor = ?')->execute([$seletor]);

        return (int) $linha['usuario_id'];
    }

    /** @return array{0:?string, 1:?string} */
    private function cookie(): array
    {
        $valor = (string) ($_COOKIE[self::COOKIE] ?? '');

        return preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $valor, $m) ? [$m[1], $m[2]] : [null, null];
    }

    private function gravarCookie(string $valor, int $expira): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }

        setcookie(self::COOKIE, $valor, ['expires' => $expira, 'path' => '/', 'secure' => Session::isHttps(), 'httponly' => true, 'samesite' => 'Lax']);
    }

    private function apagarCookie(): void
    {
        if (isset($_COOKIE[self::COOKIE])) {
            $this->gravarCookie('', time() - 3600);
            unset($_COOKIE[self::COOKIE]);
        }
    }

    public function user(): ?Usuario
    {
        $id = Session::get(self::SESSION_USER_ID);

        if ($id === null) {
            // sessao acabou (ou navegador reaberto): entra pelo "manter conectado"
            $id = $this->usuarioDoCookie();

            if ($id === null) {
                return null;
            }

            Session::regenerate();
            Session::set(self::SESSION_USER_ID, $id);
            Session::set(self::SESSION_ULTIMO_USO, time());
        }

        $ultimo = (int) Session::get(self::SESSION_ULTIMO_USO, 0);

        // inatividade: encerra, a menos que o aparelho esteja com "manter conectado" valido
        if ($ultimo > 0 && time() - $ultimo > (int) ($this->config['sessao_inatividade'] ?? 14400) && $this->usuarioDoCookie() !== (int) $id) {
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

        // o pulso automatico da tela (bate-papo, lembretes) nao conta como uso
        if (($_SERVER['HTTP_X_NEO_PULSO'] ?? '') !== '1') {
            Session::set(self::SESSION_ULTIMO_USO, time());
        }

        return self::$cache;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }
}
