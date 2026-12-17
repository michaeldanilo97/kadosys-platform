<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/**
 * Historico campo a campo (tabela alteracoes): quem mudou, quando, de
 * onde (manual ou importacao), valor anterior e novo.
 */
final class Alteracao
{
    /**
     * Registra so os campos que mudaram. @param array<string, mixed> $antes @param array<string, mixed> $depois
     * @return int quantidade de campos alterados
     */
    public static function registrar(string $entidade, int $id, array $antes, array $depois, string $origem, ?int $usuarioId, ?int $importacaoId = null): int
    {
        $ins = Database::connection()->prepare(
            'INSERT INTO alteracoes (entidade, entidade_id, campo, valor_anterior, valor_novo, origem, importacao_id, usuario_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $total = 0;

        foreach ($depois as $campo => $novo) {
            $anterior = $antes[$campo] ?? null;

            if (self::texto($anterior) === self::texto($novo)) {
                continue;
            }

            $ins->execute([$entidade, $id, $campo, self::texto($anterior), self::texto($novo), $origem, $importacaoId, $usuarioId]);
            $total++;
        }

        return $total;
    }

    /** @return array<int, array> */
    public static function de(string $entidade, int $id, int $limite = 100): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT a.*, u.nome AS usuario_nome FROM alteracoes a LEFT JOIN usuarios u ON u.id = a.usuario_id
             WHERE a.entidade = ? AND a.entidade_id = ? ORDER BY a.id DESC LIMIT ' . max(1, min(500, $limite))
        );
        $stmt->execute([$entidade, $id]);

        return $stmt->fetchAll();
    }

    private static function texto(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_bool($valor)) {
            return $valor ? '1' : '0';
        }

        $valor = (string) $valor;

        // "5.2500" e "5.25" sao o mesmo numero.
        if (preg_match('/^-?\d+\.\d+$/', $valor)) {
            $valor = rtrim(rtrim($valor, '0'), '.');
        }

        return $valor;
    }
}
