<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/**
 * Versoes da tabela de precos. Cada importacao e uma versao preservada,
 * com competencia (AAAA-MM) e data de importacao. "Atual" = versao mais
 * recente da competencia mais recente; versoes antigas nunca mudam.
 * (Qual versao vale para cada pedido/nota - vigencia - e regra da Fase 4.)
 */
final class TabelaPreco
{
    public const COLUNAS = ['18' => '18%', '12' => '12%', '7' => '7%', '4' => '4%', 'EXP' => 'EXP'];

    private const ORDEM = 'ORDER BY t.competencia DESC, t.id DESC';

    private const BASE = "SELECT t.*, i.arquivo_nome, i.arquivo_hash, i.concluida_em, u.nome AS usuario_nome,
            (SELECT COUNT(DISTINCT x.produto_codigo) FROM tabela_preco_itens x WHERE x.tabela_preco_id = t.id) AS produtos,
            (SELECT COUNT(*) FROM tabela_preco_itens x WHERE x.tabela_preco_id = t.id) AS precos
        FROM tabelas_preco t LEFT JOIN importacoes i ON i.id = t.importacao_id LEFT JOIN usuarios u ON u.id = i.usuario_id";

    public static function competenciaTexto(string $competencia): string
    {
        return preg_match('/^(\d{4})-(\d{2})$/', $competencia, $m) ? $m[2] . '/' . $m[1] : $competencia;
    }

    /** @return array<int, array> todas as versoes, da mais recente para a mais antiga, com o numero da versao na competencia */
    public static function todas(): array
    {
        $todas = Database::connection()->query(self::BASE . ' ' . self::ORDEM)->fetchAll();
        $contagem = array_count_values(array_column($todas, 'competencia'));
        $vistas = [];

        foreach ($todas as $i => $t) {
            $vistas[$t['competencia']] = ($vistas[$t['competencia']] ?? 0) + 1;
            $todas[$i]['versao'] = $contagem[$t['competencia']] - $vistas[$t['competencia']] + 1;
            $todas[$i]['versoes_competencia'] = $contagem[$t['competencia']];
        }

        return $todas;
    }

    public static function find(int $id): ?array
    {
        foreach (self::todas() as $t) {
            if ((int) $t['id'] === $id) {
                return $t;
            }
        }

        return null;
    }

    public static function atual(): ?array
    {
        return self::todas()[0] ?? null;
    }

    /** Versao imediatamente anterior a esta (competencia anterior ou versao anterior da mesma). */
    public static function anterior(int $id): ?array
    {
        $todas = self::todas();

        foreach ($todas as $i => $t) {
            if ((int) $t['id'] === $id) {
                return $todas[$i + 1] ?? null;
            }
        }

        return null;
    }

    public static function mesmoArquivo(string $hash): ?array
    {
        $stmt = Database::connection()->prepare(self::BASE . ' WHERE i.arquivo_hash = ? ' . self::ORDEM . ' LIMIT 1');
        $stmt->execute([$hash]);

        return $stmt->fetch() ?: null;
    }

    /** @return array<int, array> */
    public static function daCompetencia(string $competencia): array
    {
        $stmt = Database::connection()->prepare(self::BASE . ' WHERE t.competencia = ? ' . self::ORDEM);
        $stmt->execute([$competencia]);

        return $stmt->fetchAll();
    }

    /** @return array<string, array<string, string>> codigo => coluna => preco */
    public static function precosPorCodigo(int $tabelaId): array
    {
        $stmt = Database::connection()->prepare('SELECT produto_codigo, coluna, preco FROM tabela_preco_itens WHERE tabela_preco_id = ?');
        $stmt->execute([$tabelaId]);
        $saida = [];

        foreach ($stmt->fetchAll() as $r) {
            $saida[(string) $r['produto_codigo']][$r['coluna']] = $r['preco'];
        }

        return $saida;
    }

    /**
     * Produtos da versao (uma linha por produto, uma coluna por aliquota).
     * @param array{q?:string, sem?:string} $f sem = coluna sem preco
     * @return array{itens: array<int, array>, total: int}
     */
    public static function itens(int $tabelaId, array $f, int $pagina, int $porPagina = 50): array
    {
        $params = [$tabelaId];
        $where = '';
        $q = trim((string) ($f['q'] ?? ''));

        if ($q !== '') {
            $where = ' AND (i.produto_codigo LIKE ? OR p.descricao_tecnica LIKE ?)';
            array_push($params, "%{$q}%", "%{$q}%");
        }

        $pivot = [];

        foreach (array_keys(self::COLUNAS) as $c) {
            $pivot[] = "MAX(CASE WHEN i.coluna = '{$c}' THEN i.preco END) AS `p{$c}`";
            $pivot[] = "MAX(CASE WHEN i.coluna = '{$c}' THEN i.preco_original END) AS `o{$c}`";
        }

        $having = isset(self::COLUNAS[$f['sem'] ?? '']) ? ' HAVING `p' . $f['sem'] . '` IS NULL' : '';
        $sql = 'SELECT i.produto_codigo, MAX(i.unidade) AS unidade, MAX(i.produto_id) AS produto_id, MAX(p.descricao_tecnica) AS descricao, ' . implode(', ', $pivot)
            . ' FROM tabela_preco_itens i LEFT JOIN produtos p ON p.codigo_uno = i.produto_codigo WHERE i.tabela_preco_id = ?' . $where
            . ' GROUP BY i.produto_codigo' . $having;
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM (' . $sql . ') x');
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();
        $stmt = $pdo->prepare($sql . ' ORDER BY i.produto_codigo LIMIT ' . $porPagina . ' OFFSET ' . (max(1, $pagina) - 1) * $porPagina);
        $stmt->execute($params);

        return ['itens' => $stmt->fetchAll(), 'total' => $total];
    }

    /** @return array<string, int> coluna => produtos da versao SEM preco nela */
    public static function semPrecoPorColuna(int $tabelaId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(DISTINCT produto_codigo) total, ' . implode(', ', array_map(
                static fn ($c) => "COUNT(DISTINCT CASE WHEN coluna = '{$c}' THEN produto_codigo END) AS `c{$c}`",
                array_keys(self::COLUNAS)
            )) . ' FROM tabela_preco_itens WHERE tabela_preco_id = ?'
        );
        $stmt->execute([$tabelaId]);
        $r = $stmt->fetch();
        $saida = [];

        foreach (array_keys(self::COLUNAS) as $c) {
            $saida[$c] = (int) $r['total'] - (int) $r['c' . $c];
        }

        return $saida;
    }

    /**
     * Comparacao entre duas versoes (de -> para), calculada no banco com
     * DECIMAL (sem float). @return array<string, array<int, array>>
     */
    public static function comparar(int $de, int $para): array
    {
        $pdo = Database::connection();
        $q = static function (string $sql, array $params) use ($pdo): array {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            return $stmt->fetchAll();
        };

        return [
            'alterados' => $q(
                'SELECT a.produto_codigo, a.coluna, a.preco AS de, b.preco AS para, ROUND((b.preco - a.preco) / a.preco * 100, 2) AS variacao, p.descricao_tecnica AS descricao
                 FROM tabela_preco_itens a JOIN tabela_preco_itens b ON b.tabela_preco_id = ? AND b.produto_codigo = a.produto_codigo AND b.coluna = a.coluna
                 LEFT JOIN produtos p ON p.codigo_uno = a.produto_codigo
                 WHERE a.tabela_preco_id = ? AND a.preco <> b.preco ORDER BY ABS((b.preco - a.preco) / a.preco) DESC, a.produto_codigo, a.coluna',
                [$para, $de]
            ),
            'novos' => $q(
                'SELECT b.produto_codigo, MAX(p.descricao_tecnica) AS descricao FROM tabela_preco_itens b LEFT JOIN produtos p ON p.codigo_uno = b.produto_codigo
                 WHERE b.tabela_preco_id = ? AND NOT EXISTS (SELECT 1 FROM tabela_preco_itens a WHERE a.tabela_preco_id = ? AND a.produto_codigo = b.produto_codigo)
                 GROUP BY b.produto_codigo ORDER BY b.produto_codigo',
                [$para, $de]
            ),
            'removidos' => $q(
                'SELECT a.produto_codigo, MAX(p.descricao_tecnica) AS descricao FROM tabela_preco_itens a LEFT JOIN produtos p ON p.codigo_uno = a.produto_codigo
                 WHERE a.tabela_preco_id = ? AND NOT EXISTS (SELECT 1 FROM tabela_preco_itens b WHERE b.tabela_preco_id = ? AND b.produto_codigo = a.produto_codigo)
                 GROUP BY a.produto_codigo ORDER BY a.produto_codigo',
                [$de, $para]
            ),
            'ganhou_coluna' => $q(
                'SELECT b.produto_codigo, b.coluna, b.preco FROM tabela_preco_itens b
                 WHERE b.tabela_preco_id = ? AND EXISTS (SELECT 1 FROM tabela_preco_itens a WHERE a.tabela_preco_id = ? AND a.produto_codigo = b.produto_codigo)
                   AND NOT EXISTS (SELECT 1 FROM tabela_preco_itens a WHERE a.tabela_preco_id = ? AND a.produto_codigo = b.produto_codigo AND a.coluna = b.coluna)
                 ORDER BY b.produto_codigo, b.coluna',
                [$para, $de, $de]
            ),
            'perdeu_coluna' => $q(
                'SELECT a.produto_codigo, a.coluna, a.preco FROM tabela_preco_itens a
                 WHERE a.tabela_preco_id = ? AND EXISTS (SELECT 1 FROM tabela_preco_itens b WHERE b.tabela_preco_id = ? AND b.produto_codigo = a.produto_codigo)
                   AND NOT EXISTS (SELECT 1 FROM tabela_preco_itens b WHERE b.tabela_preco_id = ? AND b.produto_codigo = a.produto_codigo AND b.coluna = a.coluna)
                 ORDER BY a.produto_codigo, a.coluna',
                [$de, $para, $para]
            ),
        ];
    }

    /** Precos de um produto em todas as versoes. @return array<int, array> */
    public static function historicoProduto(string $codigo): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT t.id, t.competencia, i2.concluida_em, ' . implode(', ', array_map(
                static fn ($c) => "MAX(CASE WHEN i.coluna = '{$c}' THEN i.preco END) AS `p{$c}`",
                array_keys(self::COLUNAS)
            )) . ' FROM tabela_preco_itens i JOIN tabelas_preco t ON t.id = i.tabela_preco_id LEFT JOIN importacoes i2 ON i2.id = t.importacao_id
             WHERE i.produto_codigo = ? GROUP BY t.id, t.competencia, i2.concluida_em ORDER BY t.competencia DESC, t.id DESC'
        );
        $stmt->execute([$codigo]);

        return $stmt->fetchAll();
    }

    /** Preco para exibir (4 casas); o valor exato fica no title. */
    public static function preco(?string $valor): string
    {
        if ($valor === null) {
            return '—';
        }

        [$i, $f] = array_pad(explode('.', $valor), 2, '');
        $f = rtrim($f, '0');

        return number_format((int) $i, 0, ',', '.') . ',' . str_pad(substr($f, 0, 4), 2, '0') . (strlen($f) > 4 ? '…' : '');
    }
}
