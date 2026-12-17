<?php

declare(strict_types=1);

namespace Neo\Core;

use PDO;
use PDOException;

/**
 * Conexao PDO unica com o banco da Neocable.
 */
final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $config = require dirname(__DIR__, 2) . '/config/database.php';
        $dsn = sprintf('%s:host=%s;port=%s;dbname=%s;charset=%s', $config['driver'], $config['host'], $config['port'], $config['database'], $config['charset']);

        try {
            self::$connection = new PDO($dsn, $config['username'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            // NOW() do banco na mesma hora do PHP (America/Sao_Paulo) e textos
            // calculados na consulta com a mesma collation das tabelas.
            self::$connection->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '" . date('P') . "'");
        } catch (PDOException $exception) {
            throw BancoIndisponivel::de($exception, (string) $config['database'], (string) $config['username']);
        }

        return self::$connection;
    }

    /**
     * So para os testes automatizados (tests/rodar.php, linha de comando):
     * troca a conexao por uma do banco de testes.
     */
    public static function usar(PDO $pdo): void
    {
        if (PHP_SAPI !== 'cli') {
            throw new \LogicException('Database::usar e so para os testes em linha de comando.');
        }

        self::$connection = $pdo;
    }

    /**
     * Executa $fn dentro de uma transacao (commit no fim, rollback em erro).
     *
     * @template T
     * @param callable(PDO): T $fn
     * @return T
     */
    public static function transacao(callable $fn): mixed
    {
        $pdo = self::connection();
        $pdo->beginTransaction();

        try {
            $resultado = $fn($pdo);
            $pdo->commit();

            return $resultado;
        } catch (\Throwable $erro) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $erro;
        }
    }
}
