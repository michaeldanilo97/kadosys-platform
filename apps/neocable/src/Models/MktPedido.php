<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/** Pedido de material do comercial para o marketing (ex.: catálogo em espanhol). */
final class MktPedido
{
    public const SITUACOES = ['novo' => 'Novo', 'producao' => 'Em produção', 'entregue' => 'Entregue', 'recusado' => 'Não será feito'];

    public static function criar(int $usuarioId, array $d): int
    {
        Database::connection()->prepare('INSERT INTO mkt_pedidos (usuario_id, titulo, detalhes, tipo, para_quando, cliente_rotulo) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$usuarioId, $d['titulo'], $d['detalhes'], $d['tipo'], $d['para_quando'], $d['cliente_rotulo']]);

        return (int) Database::connection()->lastInsertId();
    }

    public static function buscar(int $id): ?array
    {
        $s = Database::connection()->prepare('SELECT * FROM mkt_pedidos WHERE id = ?');
        $s->execute([$id]);

        return $s->fetch() ?: null;
    }

    /** $usuarioId null = todos (marketing). */
    public static function lista(?int $usuarioId): array
    {
        $s = Database::connection()->prepare('SELECT p.*, u.nome AS solicitante, a.nome AS atendente, m.titulo AS material
            FROM mkt_pedidos p JOIN usuarios u ON u.id = p.usuario_id LEFT JOIN usuarios a ON a.id = p.atendido_por LEFT JOIN mkt_materiais m ON m.id = p.material_id'
            . ($usuarioId === null ? '' : ' WHERE p.usuario_id = ?') . "
            ORDER BY FIELD(p.situacao, 'novo', 'producao', 'entregue', 'recusado'), p.para_quando IS NULL, p.para_quando, p.id DESC LIMIT 300");
        $s->execute($usuarioId === null ? [] : [$usuarioId]);

        return $s->fetchAll();
    }

    /** Muda a situacao; quem pediu e avisado. */
    public static function mover(int $id, string $situacao, ?string $resposta, ?int $materialId, int $atendenteId): void
    {
        Database::connection()->prepare('UPDATE mkt_pedidos SET avisado = IF(situacao <> ? OR ? IS NOT NULL, 0, avisado), situacao = ?, resposta = COALESCE(?, resposta),
                material_id = COALESCE(?, material_id), atendido_por = ? WHERE id = ?')
            ->execute([$situacao, $resposta, $situacao, $resposta, $materialId, $atendenteId, $id]);
    }

    public static function excluir(int $id): void
    {
        Database::connection()->prepare('DELETE FROM mkt_pedidos WHERE id = ?')->execute([$id]);
    }

    public static function novos(): int
    {
        return (int) Database::connection()->query("SELECT COUNT(*) FROM mkt_pedidos WHERE situacao = 'novo'")->fetchColumn();
    }

    public static function paraAvisar(int $usuarioId): array
    {
        return Database::transacao(static function (\PDO $pdo) use ($usuarioId): array {
            $s = $pdo->prepare('SELECT id, titulo, situacao, material_id FROM mkt_pedidos WHERE usuario_id = ? AND avisado = 0 LIMIT 5 FOR UPDATE');
            $s->execute([$usuarioId]);
            $linhas = $s->fetchAll();
            $pdo->prepare('UPDATE mkt_pedidos SET avisado = 1 WHERE usuario_id = ? AND avisado = 0')->execute([$usuarioId]);

            return array_map(static fn ($p) => ['titulo' => (string) $p['titulo'], 'situacao' => self::SITUACOES[$p['situacao']] ?? $p['situacao'],
                'material_id' => $p['material_id'] === null ? null : (int) $p['material_id']], $linhas);
        });
    }
}
