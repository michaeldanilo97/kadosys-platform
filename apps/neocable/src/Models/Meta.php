<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;
use Neo\Core\Formato;

/**
 * Metas mensais em R$ (regras da NeoCable):
 * - base VENDAS (pedidos) ou FATURAMENTO (notas);
 * - cadastradas SEPARADAS por grupo economico e por familia de cabos;
 * - o realizado e o mesmo dos indicadores (Indicadores::porChave), no mes
 *   ou acumulado de janeiro ate o mes escolhido.
 * Contas em DECIMAL no banco (sem float, sem aproximacao).
 */
final class Meta
{
    public const TIPOS = ['grupo' => 'Grupo econômico', 'familia' => 'Família de cabos'];

    public static function competenciaValida(string $c): bool
    {
        return (bool) preg_match('/^(20\d\d)-(0[1-9]|1[0-2])$/', $c);
    }

    /** Grupos (ativos) ou familias que podem receber meta. @return array<int, string> id => nome */
    public static function alvos(string $tipo): array
    {
        $sql = $tipo === 'grupo'
            ? 'SELECT id, nome FROM grupos_economicos WHERE ativo = 1 ORDER BY nome'
            : "SELECT id, COALESCE(nome_exibicao, TRIM(CONCAT(subgrupo_02, ' ', secao))) AS nome FROM familias ORDER BY nome";
        $saida = [];

        foreach (Database::connection()->query($sql)->fetchAll() as $r) {
            $saida[(int) $r['id']] = (string) $r['nome'];
        }

        return $saida;
    }

    /** Nomes de todos (inclusive grupos inativos), para metas antigas. @return array<int, string> */
    private static function nomes(string $tipo): array
    {
        $sql = $tipo === 'grupo'
            ? 'SELECT id, nome FROM grupos_economicos'
            : "SELECT id, COALESCE(nome_exibicao, TRIM(CONCAT(subgrupo_02, ' ', secao))) AS nome FROM familias";

        return array_column(Database::connection()->query($sql)->fetchAll(), 'nome', 'id');
    }

    /** @return array<int, string> alvo_id => valor */
    public static function doMes(string $base, string $tipo, string $competencia): array
    {
        $stmt = Database::connection()->prepare('SELECT alvo_id, valor FROM metas WHERE base = ? AND tipo = ? AND competencia = ?');
        $stmt->execute([$base, $tipo, $competencia]);

        return array_map('strval', array_column($stmt->fetchAll(), 'valor', 'alvo_id'));
    }

    /** Meses que ja tem alguma meta (mais recentes primeiro). @return array<int, string> */
    public static function competencias(): array
    {
        return Database::connection()->query('SELECT DISTINCT competencia FROM metas ORDER BY competencia DESC')->fetchAll(\PDO::FETCH_COLUMN);
    }

    /**
     * Grava as metas do mes (valor vazio apaga a meta daquele alvo).
     * @param array<int|string, string> $valores alvo_id => "1.234.567,89"
     * @return array{gravadas:int, removidas:int}
     */
    public static function salvar(string $base, string $tipo, string $competencia, array $valores, int $usuarioId): array
    {
        $alvos = self::alvos($tipo);
        $limpos = [];

        foreach ($valores as $id => $texto) {
            $id = (int) $id;

            if (!isset($alvos[$id])) {
                continue;
            }

            try {
                $valor = Formato::decimal((string) $texto, 2);
            } catch (\InvalidArgumentException $e) {
                throw new \InvalidArgumentException('Meta de "' . $alvos[$id] . '": ' . $e->getMessage() . '.');
            }

            if ($valor !== null && strlen(explode('.', $valor)[0]) > 13) {
                throw new \InvalidArgumentException('Meta de "' . $alvos[$id] . '" grande demais.');
            }

            $limpos[$id] = $valor;
        }

        return Database::transacao(static function (\PDO $pdo) use ($base, $tipo, $competencia, $limpos, $usuarioId): array {
            $gravar = $pdo->prepare('INSERT INTO metas (base, tipo, alvo_id, competencia, valor, atualizado_por) VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE atualizado_por = IF(valor <> VALUES(valor), VALUES(atualizado_por), atualizado_por), valor = VALUES(valor)');
            $apagar = $pdo->prepare('DELETE FROM metas WHERE base = ? AND tipo = ? AND alvo_id = ? AND competencia = ?');
            $n = ['gravadas' => 0, 'removidas' => 0];

            foreach ($limpos as $id => $valor) {
                if ($valor === null) {
                    $apagar->execute([$base, $tipo, $id, $competencia]);
                    $n['removidas'] += $apagar->rowCount();
                } else {
                    $gravar->execute([$base, $tipo, $id, $competencia, $valor, $usuarioId]);
                    $n['gravadas']++;
                }
            }

            return $n;
        });
    }

    /** Copia as metas de um mes para outro (so onde o destino ainda nao tem meta). */
    public static function copiar(string $base, string $tipo, string $de, string $para, int $usuarioId): int
    {
        $stmt = Database::connection()->prepare('INSERT IGNORE INTO metas (base, tipo, alvo_id, competencia, valor, atualizado_por)
            SELECT base, tipo, alvo_id, ?, valor, ? FROM metas WHERE base = ? AND tipo = ? AND competencia = ?');
        $stmt->execute([$para, $usuarioId, $base, $tipo, $de]);

        return $stmt->rowCount();
    }

    /** Primeiro e ultimo dia do periodo (mes, ou janeiro ate o mes). @return array{0:string, 1:string} */
    public static function periodo(string $competencia, bool $acumulado): array
    {
        $inicio = $acumulado ? substr($competencia, 0, 4) . '-01-01' : $competencia . '-01';

        return [$inicio, date('Y-m-t', (int) strtotime($competencia . '-01'))];
    }

    /**
     * Meta x realizado de cada grupo/familia com meta no periodo.
     * @return array{linhas: array<int, array>, total: array, sem_meta: array<int, array>, realizado_base: ?string}
     */
    public static function acompanhamento(string $base, string $tipo, string $competencia, bool $acumulado): array
    {
        [$de, $ate] = self::periodo($competencia, $acumulado);
        $stmt = Database::connection()->prepare('SELECT alvo_id, SUM(valor) AS valor, COUNT(*) AS meses FROM metas
            WHERE base = ? AND tipo = ? AND competencia BETWEEN ? AND ? GROUP BY alvo_id');
        $stmt->execute([$base, $tipo, substr($de, 0, 7), $competencia]);
        $metas = $stmt->fetchAll();
        $realizado = Indicadores::porChave($base, $tipo, ['de' => $de, 'ate' => $ate]);
        $nomes = self::nomes($tipo);
        $linhas = [];

        foreach ($metas as $m) {
            $id = (int) $m['alvo_id'];
            $linhas[] = [
                'id' => $id,
                'nome' => $nomes[$id] ?? '(excluído do cadastro)',
                'meta' => (string) $m['valor'],
                'meses' => (int) $m['meses'],
                'realizado' => (string) ($realizado[(string) $id]['valor'] ?? '0.00'),
            ];
        }

        self::calcular($linhas);
        // maior % atingido primeiro (ordem de exibicao; os valores continuam exatos)
        usort($linhas, static fn ($a, $b) => (($a['pct'] === null) <=> ($b['pct'] === null)) ?: ((float) ($b['pct'] ?? 0) <=> (float) ($a['pct'] ?? 0)) ?: strcmp($a['nome'], $b['nome']));

        $total = ['meta' => self::soma(array_column($linhas, 'meta')), 'realizado' => self::soma(array_column($linhas, 'realizado'))];
        $t = [$total];
        self::calcular($t);
        $comMeta = array_flip(array_map('strval', array_column($linhas, 'id')));
        $semMeta = [];

        foreach ($realizado as $chave => $r) {
            if (!isset($comMeta[(string) $chave]) && $r['valor'] !== null && (float) $r['valor'] != 0.0) {
                $semMeta[] = ['nome' => (string) $r['nome'], 'valor' => (string) $r['valor']];
            }
        }

        return [
            'linhas' => $linhas,
            'total' => $t[0],
            'sem_meta' => $semMeta,
            'realizado_base' => Indicadores::totais($base, ['de' => $de, 'ate' => $ate])['valor'],
            'de' => $de,
            'ate' => $ate,
        ];
    }

    /** Uma consulta para todas as linhas: % atingido, falta e diferenca, em DECIMAL. */
    private static function calcular(array &$linhas): void
    {
        if ($linhas === []) {
            return;
        }

        $partes = [];
        $p = [];

        foreach (array_values($linhas) as $i => $l) {
            $partes[] = 'SELECT ? AS i, CAST(? AS DECIMAL(17,2)) AS m, CAST(? AS DECIMAL(17,2)) AS r';
            array_push($p, $i, $l['meta'], $l['realizado']);
        }

        $sql = 'SELECT i, IF(m = 0, NULL, ROUND(r / m * 100, 2)) AS pct, GREATEST(m - r, 0) AS falta, r - m AS diferenca, r >= m AS batida
                FROM (' . implode(' UNION ALL ', $partes) . ') t ORDER BY i';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($p);
        $chaves = array_keys($linhas);

        foreach ($stmt->fetchAll() as $r) {
            $k = $chaves[(int) $r['i']];
            $linhas[$k]['pct'] = $r['pct'] === null ? null : (string) $r['pct'];
            $linhas[$k]['falta'] = (string) $r['falta'];
            $linhas[$k]['diferenca'] = (string) $r['diferenca'];
            $linhas[$k]['batida'] = (bool) $r['batida'];
        }
    }

    /** Soma exata (DECIMAL) de valores em texto. */
    public static function soma(array $valores): string
    {
        $valores = array_values(array_map('strval', $valores));

        if ($valores === []) {
            return '0.00';
        }

        $stmt = Database::connection()->prepare('SELECT ' . implode(' + ', array_fill(0, count($valores), 'CAST(? AS DECIMAL(30,2))')));
        $stmt->execute($valores);

        return (string) $stmt->fetchColumn();
    }
}
