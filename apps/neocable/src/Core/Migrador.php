<?php

declare(strict_types=1);

namespace Neo\Core;

use PDO;
use PDOException;

/**
 * Aplica sozinho os arquivos de database/migracoes/*.sql ainda nao
 * aplicados (em ordem de nome), para o banco ja instalado acompanhar as
 * fases sem passo manual no cPanel. Na instalacao, install.sql ja tem o
 * esquema completo e todas as migracoes sao so marcadas como aplicadas.
 */
final class Migrador
{
    private const PASTA = __DIR__ . '/../../database/migracoes';

    /** @return array<int, string> nomes dos arquivos, em ordem */
    public static function arquivos(): array
    {
        $arquivos = array_map('basename', glob(self::PASTA . '/*.sql') ?: []);
        sort($arquivos, SORT_STRING);

        return $arquivos;
    }

    /** Chamado a cada requisicao: uma consulta leve quando nao ha nada novo. */
    public static function aplicarPendentes(): void
    {
        $arquivos = self::arquivos();

        if ($arquivos === []) {
            return;
        }

        $pdo = Database::connection();

        try {
            $aplicadas = $pdo->query('SELECT arquivo FROM migracoes')->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException) {
            // Sem tabela de controle: so cria se o sistema ja foi instalado.
            if (!self::instalado($pdo)) {
                return;
            }

            self::criarControle($pdo);
            $aplicadas = [];
        }

        $pendentes = array_values(array_diff($arquivos, $aplicadas));

        if ($pendentes === []) {
            return;
        }

        // Duas requisicoes ao mesmo tempo nao aplicam a mesma migracao.
        if ((int) $pdo->query("SELECT GET_LOCK('neo_migracao', 30)")->fetchColumn() !== 1) {
            return;
        }

        try {
            $aplicadas = $pdo->query('SELECT arquivo FROM migracoes')->fetchAll(PDO::FETCH_COLUMN);

            foreach (array_diff($arquivos, $aplicadas) as $arquivo) {
                foreach (self::comandos((string) file_get_contents(self::PASTA . '/' . $arquivo)) as $comando) {
                    $pdo->exec($comando);
                }

                $pdo->prepare('INSERT INTO migracoes (arquivo) VALUES (?)')->execute([$arquivo]);
                error_log('[neo] migracao aplicada: ' . $arquivo);
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('neo_migracao')");
        }
    }

    /** Na instalacao: o esquema ja esta completo, so registra. */
    public static function marcarTodasAplicadas(): void
    {
        $pdo = Database::connection();
        self::criarControle($pdo);
        $ins = $pdo->prepare('INSERT IGNORE INTO migracoes (arquivo) VALUES (?)');

        foreach (self::arquivos() as $arquivo) {
            $ins->execute([$arquivo]);
        }
    }

    /** @return array<int, string> comandos SQL do arquivo (sem comentarios "--") */
    public static function comandos(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';

        return array_values(array_filter(array_map('trim', explode(';', $sql))));
    }

    private static function instalado(PDO $pdo): bool
    {
        try {
            $pdo->query('SELECT 1 FROM usuarios LIMIT 1');

            return true;
        } catch (PDOException) {
            return false;
        }
    }

    private static function criarControle(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS migracoes (
            arquivo VARCHAR(120) NOT NULL PRIMARY KEY,
            aplicada_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
}
