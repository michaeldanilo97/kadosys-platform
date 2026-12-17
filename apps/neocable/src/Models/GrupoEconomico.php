<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;
use PDO;

final class GrupoEconomico
{
    /** @return array<int, array> grupos com a quantidade de clientes */
    public static function todos(bool $somenteAtivos = false): array
    {
        $sql = 'SELECT g.*, COUNT(c.id) AS clientes, SUM(c.ativo = 1) AS clientes_ativos
                FROM grupos_economicos g LEFT JOIN clientes c ON c.grupo_economico_id = g.id'
            . ($somenteAtivos ? ' WHERE g.ativo = 1' : '')
            . ' GROUP BY g.id ORDER BY g.ativo DESC, g.nome';

        return Database::connection()->query($sql)->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM grupos_economicos WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public static function idPorNome(string $nome): ?int
    {
        $stmt = Database::connection()->prepare('SELECT id FROM grupos_economicos WHERE nome = ?');
        $stmt->execute([$nome]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    public static function criar(string $nome, int $usuarioId): int
    {
        Database::connection()->prepare('INSERT INTO grupos_economicos (nome) VALUES (?)')->execute([$nome]);
        $id = (int) Database::connection()->lastInsertId();
        Alteracao::registrar('grupo', $id, [], ['nome' => $nome, 'ativo' => true], 'manual', $usuarioId);

        return $id;
    }

    public static function atualizar(array $grupo, string $nome, bool $ativo, int $usuarioId): void
    {
        Database::transacao(static function (PDO $pdo) use ($grupo, $nome, $ativo, $usuarioId): void {
            $pdo->prepare('UPDATE grupos_economicos SET nome = ?, ativo = ? WHERE id = ?')->execute([$nome, (int) $ativo, $grupo['id']]);
            Alteracao::registrar('grupo', (int) $grupo['id'], ['nome' => $grupo['nome'], 'ativo' => (bool) $grupo['ativo']], ['nome' => $nome, 'ativo' => $ativo], 'manual', $usuarioId);
        });
    }

    /**
     * So exclui grupo que nunca teve cliente nem documento: o historico
     * dos documentos antigos depende dele. Caso contrario, inative.
     */
    public static function podeExcluir(int $id): bool
    {
        $pdo = Database::connection();

        foreach (['clientes', 'cliente_grupo_historico', 'pedidos', 'notas'] as $tabela) {
            $stmt = $pdo->prepare("SELECT 1 FROM {$tabela} WHERE grupo_economico_id = ? LIMIT 1");
            $stmt->execute([$id]);

            if ($stmt->fetchColumn()) {
                return false;
            }
        }

        return true;
    }

    public static function excluir(array $grupo, int $usuarioId): void
    {
        Database::connection()->prepare('DELETE FROM grupos_economicos WHERE id = ?')->execute([$grupo['id']]);
        Alteracao::registrar('grupo', (int) $grupo['id'], ['nome' => $grupo['nome']], ['nome' => '(excluído)'], 'manual', $usuarioId);
    }
}
