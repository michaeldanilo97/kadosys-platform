<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/**
 * Quais situacoes de pedido e quais NOPs de nota contam nos indicadores
 * (Fase 5). Os valores entram aqui quando aparecem numa importacao, sempre
 * SEM contar; so o gestor marca o que conta. Pedidos e faturamento sao
 * configurados separadamente.
 */
final class RegraIndicador
{
    public const TIPOS = ['situacao_pedido' => 'Situações de pedido (Análise de vendas)', 'nop' => 'NOPs de nota (Análise de faturamento)'];

    /** @return array<string, array<int, array>> tipo => regras, com quantidade de documentos */
    public static function todas(): array
    {
        self::sincronizar();
        $saida = array_fill_keys(array_keys(self::TIPOS), []);
        $sql = "SELECT r.*, u.nome AS atualizado_por_nome,
                       CASE r.tipo WHEN 'situacao_pedido' THEN (SELECT COUNT(*) FROM pedidos p WHERE p.situacao = r.valor)
                                   ELSE (SELECT COUNT(*) FROM notas n WHERE n.nop = r.valor) END AS documentos
                FROM regras_indicadores r LEFT JOIN usuarios u ON u.id = r.atualizado_por ORDER BY r.tipo, r.valor";

        foreach (Database::connection()->query($sql)->fetchAll() as $r) {
            $saida[$r['tipo']][] = $r;
        }

        return $saida;
    }

    /**
     * Garante que toda situacao de pedido e NOP ja gravada apareca na
     * configuracao (entra sem contar). Cobre dados gravados antes da regra
     * existir ou importacoes que nao registraram os valores.
     */
    public static function sincronizar(): void
    {
        $pdo = Database::connection();
        $pdo->exec("INSERT IGNORE INTO regras_indicadores (tipo, valor, conta_nos_indicadores)
                    SELECT DISTINCT 'situacao_pedido', LEFT(situacao, 60), 0 FROM pedidos WHERE situacao IS NOT NULL AND situacao <> ''");
        $pdo->exec("INSERT IGNORE INTO regras_indicadores (tipo, valor, conta_nos_indicadores)
                    SELECT DISTINCT 'nop', LEFT(nop, 60), 0 FROM notas WHERE nop IS NOT NULL AND nop <> ''");
    }

    /** @param array<int, string> $marcadas ids que contam @return int alteradas */
    public static function salvar(string $tipo, array $marcadas, int $usuarioId): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM regras_indicadores WHERE tipo = ?');
        $stmt->execute([$tipo]);
        $alteradas = 0;

        foreach ($stmt->fetchAll() as $r) {
            $conta = in_array((string) $r['id'], $marcadas, true) ? 1 : 0;

            if ($conta !== (int) $r['conta_nos_indicadores']) {
                $pdo->prepare('UPDATE regras_indicadores SET conta_nos_indicadores = ?, atualizado_por = ? WHERE id = ?')->execute([$conta, $usuarioId, $r['id']]);
                Alteracao::registrar('regra_indicador', (int) $r['id'], ['conta_nos_indicadores' => (bool) $r['conta_nos_indicadores']], ['conta_nos_indicadores' => (bool) $conta], 'manual', $usuarioId);
                $alteradas++;
            }
        }

        return $alteradas;
    }
}
