<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/** Lembretes de cada usuario: calendario e aviso na tela quando chega a hora. */
final class Lembrete
{
    public static function criar(int $usuarioId, string $titulo, string $quando, ?string $notas = null, ?int $tarefaId = null): int
    {
        Database::connection()->prepare('INSERT INTO lembretes (usuario_id, titulo, notas, quando, tarefa_id) VALUES (?, ?, ?, ?, ?)')
            ->execute([$usuarioId, $titulo, $notas, $quando, $tarefaId]);

        return (int) Database::connection()->lastInsertId();
    }

    /** So do proprio usuario. */
    public static function doUsuario(int $id, int $usuarioId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM lembretes WHERE id = ? AND usuario_id = ?');
        $stmt->execute([$id, $usuarioId]);

        return $stmt->fetch() ?: null;
    }

    public static function atualizar(int $id, int $usuarioId, string $titulo, string $quando, ?string $notas): void
    {
        // mudou a hora: avisa de novo
        Database::connection()->prepare('UPDATE lembretes SET titulo = ?, notas = ?, avisado_em = IF(quando = ?, avisado_em, NULL), email_em = IF(quando = ?, email_em, NULL), quando = ? WHERE id = ? AND usuario_id = ?')
            ->execute([$titulo, $notas, $quando, $quando, $quando, $id, $usuarioId]);
    }

    public static function marcarFeito(int $id, int $usuarioId, bool $feito): void
    {
        Database::connection()->prepare('UPDATE lembretes SET feito = ? WHERE id = ? AND usuario_id = ?')->execute([(int) $feito, $id, $usuarioId]);
    }

    public static function excluir(int $id, int $usuarioId): void
    {
        Database::connection()->prepare('DELETE FROM lembretes WHERE id = ? AND usuario_id = ?')->execute([$id, $usuarioId]);
    }

    /** @return array<int, array> lembretes do usuario entre as datas (inclusive) */
    public static function periodo(int $usuarioId, string $de, string $ate): array
    {
        $stmt = Database::connection()->prepare('SELECT l.*, t.titulo AS tarefa_titulo FROM lembretes l LEFT JOIN tarefas t ON t.id = l.tarefa_id
            WHERE l.usuario_id = ? AND l.quando >= ? AND l.quando < ? + INTERVAL 1 DAY ORDER BY l.quando, l.id');
        $stmt->execute([$usuarioId, $de, $ate]);

        return $stmt->fetchAll();
    }

    /** @return array<int, array> */
    public static function proximos(int $usuarioId, int $limite = 5): array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM lembretes WHERE usuario_id = ? AND feito = 0 AND quando >= NOW() ORDER BY quando LIMIT ' . max(1, min(50, $limite)));
        $stmt->execute([$usuarioId]);

        return $stmt->fetchAll();
    }

    /**
     * Lembretes que chegaram na hora e ainda nao foram avisados: marca como
     * avisados (aparecem uma vez, em uma aba).
     * @return array<int, array{id:int, titulo:string, quando:string, notas:?string, tarefa_id:?int}>
     */
    public static function vencidosParaAvisar(int $usuarioId): array
    {
        return Database::transacao(static function (\PDO $pdo) use ($usuarioId): array {
            $stmt = $pdo->prepare('SELECT id, titulo, quando, notas, tarefa_id FROM lembretes
                WHERE usuario_id = ? AND feito = 0 AND avisado_em IS NULL AND quando <= NOW() AND quando >= NOW() - INTERVAL 7 DAY
                ORDER BY quando LIMIT 5 FOR UPDATE');
            $stmt->execute([$usuarioId]);
            $linhas = $stmt->fetchAll();

            if ($linhas !== []) {
                $ids = implode(',', array_map(static fn ($l) => (int) $l['id'], $linhas));
                $pdo->exec('UPDATE lembretes SET avisado_em = NOW() WHERE id IN (' . $ids . ')');
            }

            return array_map(static fn ($l) => ['id' => (int) $l['id'], 'titulo' => (string) $l['titulo'], 'quando' => (string) $l['quando'],
                'notas' => $l['notas'], 'tarefa_id' => $l['tarefa_id'] === null ? null : (int) $l['tarefa_id']], $linhas);
        });
    }
}
