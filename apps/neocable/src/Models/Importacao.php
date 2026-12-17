<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/** Historico de importacoes (todos os tipos). */
final class Importacao
{
    public const TIPOS = [
        'vendas' => 'Relatório de Venda (pedidos)',
        'notas' => 'Relatório de Notas',
        'tabela_precos' => 'Tabela de preços',
        'cadastro_produtos' => 'Cadastro de produtos',
    ];

    /** @return array{itens: array<int, array>, total: int} */
    public static function buscar(array $f, int $pagina, int $porPagina = 30): array
    {
        $cond = [];
        $params = [];

        if (isset(self::TIPOS[$f['tipo'] ?? ''])) {
            $cond[] = 'i.tipo = ?';
            $params[] = $f['tipo'];
        }

        $where = $cond === [] ? '' : 'WHERE ' . implode(' AND ', $cond);
        $pdo = Database::connection();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM importacoes i {$where}");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();
        $stmt = $pdo->prepare(
            "SELECT i.*, u.nome AS usuario_nome, t.competencia FROM importacoes i LEFT JOIN usuarios u ON u.id = i.usuario_id
             LEFT JOIN tabelas_preco t ON t.importacao_id = i.id {$where} ORDER BY i.id DESC LIMIT " . $porPagina . ' OFFSET ' . (max(1, $pagina) - 1) * $porPagina
        );
        $stmt->execute($params);

        return ['itens' => $stmt->fetchAll(), 'total' => $total];
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT i.*, u.nome AS usuario_nome, t.competencia, t.id AS tabela_preco_id FROM importacoes i LEFT JOIN usuarios u ON u.id = i.usuario_id
             LEFT JOIN tabelas_preco t ON t.importacao_id = i.id WHERE i.id = ?'
        );
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    /** @return array<string, int> pendencias da importacao por status */
    public static function pendencias(int $id): array
    {
        $stmt = Database::connection()->prepare('SELECT status, COUNT(*) total FROM pendencias WHERE importacao_id = ? GROUP BY status');
        $stmt->execute([$id]);

        return array_map('intval', array_column($stmt->fetchAll(), 'total', 'status'));
    }
}
