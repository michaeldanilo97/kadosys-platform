<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/**
 * Fase 6 - Inteligencia Comercial. Quedas, crescimentos, estados, produtos
 * e precos comparados entre periodos equivalentes (o atual x o mesmo
 * intervalo do ano anterior, ou 12 meses x 12 anteriores), calculados na
 * hora a partir dos itens que contam nos indicadores (mesma base do BI).
 *
 * Regras aprovadas:
 *  - relevancia: variacao minima (%) e valor minimo no periodo anterior
 *    (R$), configurados pelo gestor; para precos, variacao minima propria;
 *  - consumo = volume por unidade (metros com metros, quilos com quilos);
 *    item de produto sem unidade (fora do cadastro) nao entra no volume;
 *  - estados e participacao = valor sem IPI;
 *  - preco praticado = preco medio ponderado: soma do Total sem IPI / soma
 *    da Qtd, por produto e unidade, em cada periodo.
 * Nenhuma causa e atribuida: so os numeros, o periodo e a base.
 * Contas em DECIMAL no banco; o PHP so formata e ordena.
 */
final class Inteligencia
{
    public const CONFIG = [
        'variacao_minima' => ['rotulo' => 'Variação mínima de consumo e faturamento', 'unidade' => '%', 'padrao' => '20.00',
            'ajuda' => 'Quedas e crescimentos de volume (clientes, grupos, famílias) e de valor (estados, participação de produtos) só aparecem a partir desta variação.'],
        'valor_minimo' => ['rotulo' => 'Valor mínimo no período anterior', 'unidade' => 'R$', 'padrao' => '10000.00',
            'ajuda' => 'Ignora itens pequenos: a linha precisa ter pelo menos este valor (sem IPI) no período de comparação. Para produtos novos e "passou a comprar", vale o valor do período atual.'],
        'variacao_preco' => ['rotulo' => 'Variação mínima do preço médio', 'unidade' => '%', 'padrao' => '5.00',
            'ajuda' => 'Alterações de preço praticado a partir desta variação do preço médio ponderado, para mais ou para menos.'],
    ];

    public const AGRUPAR = ['cliente' => 'Cliente', 'grupo' => 'Grupo econômico'];

    // --- configuracao ---------------------------------------------------------

    /** @return array<string, string> chave => valor (DECIMAL em texto) */
    public static function config(): array
    {
        $valores = array_map(static fn (array $c) => $c['padrao'], self::CONFIG);

        foreach (Database::connection()->query('SELECT chave, valor FROM configuracoes')->fetchAll() as $r) {
            if (isset($valores[$r['chave']])) {
                $valores[$r['chave']] = (string) $r['valor'];
            }
        }

        return $valores;
    }

    /** @param array<string, string> $novos valores ja validados @return int quantos mudaram */
    public static function salvarConfig(array $novos, int $usuarioId): int
    {
        $atuais = self::config();
        $stmt = Database::connection()->prepare(
            'INSERT INTO configuracoes (chave, valor, atualizado_por) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor), atualizado_por = VALUES(atualizado_por)'
        );
        $n = 0;

        foreach ($novos as $chave => $valor) {
            if (isset(self::CONFIG[$chave]) && $valor !== $atuais[$chave]) {
                $stmt->execute([$chave, $valor, $usuarioId]);
                $n++;
            }
        }

        return $n;
    }

    // --- consumo: quedas e crescimentos de volume -----------------------------

    /**
     * Volume por alvo (cliente, grupo ou total) x familia x unidade nos dois
     * periodos.
     * @param string $alvo cliente | grupo | total
     * @param string $sentido queda | crescimento | novo
     * @return array{linhas: array<int, array>, total: int}
     */
    public static function consumo(string $base, string $alvo, string $sentido, array $f, array $p, array $cfg, int $limite = 15): array
    {
        $chave = match ($alvo) {
            'cliente' => 'x.cliente_id',
            'grupo' => 'x.grupo_id',
            default => '0',
        };
        [$sql, $params] = self::comparacao($base, $f, $p, "$chave AS alvo, COALESCE(x.familia_id, 0) AS familia, x.unidade", 'x.quantidade',
            "x.unidade IS NOT NULL AND $chave IS NOT NULL", 'alvo, familia, unidade');
        [$cond, $ordem, $extra] = self::criterio($sentido, $cfg['variacao_minima'], $cfg['valor_minimo']);
        $total = (int) Indicadores::consultar("SELECT COUNT(*) AS n FROM ($sql) y WHERE $cond", [...$params, ...$extra])[0]['n'];
        $linhas = Indicadores::consultar("SELECT y.* FROM ($sql) y WHERE $cond ORDER BY $ordem LIMIT " . max(1, min(200, $limite)), [...$params, ...$extra]);

        if ($linhas !== []) {
            $nomes = self::nomes($alvo, array_column($linhas, 'alvo'));
            $familias = self::familias();

            foreach ($linhas as &$l) {
                $l['nome'] = $nomes[(string) $l['alvo']] ?? null;
                $l['familia_nome'] = $familias[(string) $l['familia']] ?? 'Sem família';
                $l['produtos'] = $sentido === 'novo' ? [] : self::produtosDaVariacao($base, $alvo, $l, $f, $p, $sentido === 'queda');
            }
        }

        return ['linhas' => $linhas, 'total' => $total];
    }

    /** Os 2 produtos com a maior diferenca de volume (no sentido da variacao) dentro de uma linha. */
    private static function produtosDaVariacao(string $base, string $alvo, array $linha, array $f, array $p, bool $queda): array
    {
        $filtro = array_merge($f, ['familia' => (string) $linha['familia']]);

        if ($alvo === 'cliente') {
            $filtro['clientes'] = [(int) $linha['alvo']];
        } elseif ($alvo === 'grupo') {
            $filtro['grupo'] = (string) $linha['alvo'];
        }

        $semFamilia = $linha['familia'] === '0' || $linha['familia'] === 0;
        [$sql, $params] = self::comparacao($base, $semFamilia ? array_diff_key($filtro, ['familia' => 1]) : $filtro, $p, 'x.produto_codigo AS produto', 'x.quantidade',
            'x.unidade = ?' . ($semFamilia ? ' AND x.familia_id IS NULL' : ''), 'produto', [$linha['unidade']]);
        $cond = $queda ? 'y.dif < 0' : 'y.dif > 0';

        return Indicadores::consultar("SELECT y.produto, y.dif FROM ($sql) y WHERE $cond ORDER BY y.dif " . ($queda ? 'ASC' : 'DESC') . ', y.produto LIMIT 2', $params);
    }

    // --- estados: valor ---------------------------------------------------------

    /** Estados com reducao de valor (sem IPI). @return array{linhas: array<int, array>, total: int} */
    public static function estados(string $base, array $f, array $p, array $cfg, int $limite = 10): array
    {
        [$sql, $params] = self::comparacao($base, $f, $p, 'x.uf AS uf, x.regiao AS regiao', 'x.valor', "x.uf <> ''", 'uf, regiao');
        [$cond, $ordem, $extra] = self::criterio('queda', $cfg['variacao_minima'], $cfg['valor_minimo']);
        $total = (int) Indicadores::consultar("SELECT COUNT(*) AS n FROM ($sql) y WHERE $cond", [...$params, ...$extra])[0]['n'];

        return ['linhas' => Indicadores::consultar("SELECT y.* FROM ($sql) y WHERE $cond ORDER BY $ordem LIMIT " . max(1, $limite), [...$params, ...$extra]), 'total' => $total];
    }

    // --- produtos: participacao no valor ---------------------------------------

    /**
     * Produtos que aumentaram a participacao no valor total (sem IPI).
     * Participacao = valor do produto / valor de todos os produtos no periodo.
     * Entra se o valor atual >= valor minimo e a participacao cresceu pelo
     * menos a variacao minima (relativa) - ou o produto nao tinha movimento
     * no periodo anterior.
     * @return array{linhas: array<int, array>, total: int, totais: array{atual:?string, anterior:?string}}
     */
    public static function participacao(string $base, array $f, array $p, array $cfg, int $limite = 10): array
    {
        [$sql, $params] = self::comparacao($base, $f, $p, 'x.produto_codigo AS produto', 'x.valor', '1 = 1', 'produto');
        $totais = Indicadores::consultar("SELECT CAST(SUM(y.atual) AS CHAR) AS atual, CAST(SUM(y.anterior) AS CHAR) AS anterior FROM ($sql) y", $params)[0];

        if ($totais['atual'] === null || (float) $totais['atual'] == 0.0) {
            return ['linhas' => [], 'total' => 0, 'totais' => $totais];
        }

        $comPart = "SELECT y.produto, y.atual, y.anterior,
                ROUND(y.atual * 100 / CAST(? AS DECIMAL(30,2)), 4) AS part_atual,
                IF(CAST(? AS DECIMAL(30,2)) > 0, ROUND(y.anterior * 100 / CAST(? AS DECIMAL(30,2)), 4), 0) AS part_anterior,
                ROUND((y.atual * CAST(? AS DECIMAL(30,2)) - y.anterior * CAST(? AS DECIMAL(30,2))) * 100 / (CAST(? AS DECIMAL(30,2)) * CAST(? AS DECIMAL(30,2))), 4) AS pontos,
                IF(y.anterior > 0 AND CAST(? AS DECIMAL(30,2)) > 0, ROUND((y.atual * CAST(? AS DECIMAL(30,2)) - y.anterior * CAST(? AS DECIMAL(30,2))) * 100 / (y.anterior * CAST(? AS DECIMAL(30,2))), 2), NULL) AS crescimento
            FROM ($sql) y";
        $ta = $totais['atual'];
        $tb = $totais['anterior'] ?? '0';
        $pp = [$ta, $tb, $tb, $tb, $ta, $ta, $tb, $tb, $tb, $ta, $ta, ...$params];
        $cond = 'z.atual >= ? AND z.pontos > 0 AND (z.anterior = 0 OR z.crescimento >= ?)';
        $extra = [$cfg['valor_minimo'], $cfg['variacao_minima']];
        $total = (int) Indicadores::consultar("SELECT COUNT(*) AS n FROM ($comPart) z WHERE $cond", [...$pp, ...$extra])[0]['n'];
        $linhas = Indicadores::consultar("SELECT z.* FROM ($comPart) z WHERE $cond ORDER BY z.pontos DESC, z.produto LIMIT " . max(1, $limite), [...$pp, ...$extra]);
        $descricoes = self::descricoes(array_column($linhas, 'produto'));

        foreach ($linhas as &$l) {
            $l['descricao'] = $descricoes[$l['produto']] ?? null;
        }

        return ['linhas' => $linhas, 'total' => $total, 'totais' => $totais];
    }

    // --- precos praticados -------------------------------------------------------

    /**
     * Preco medio ponderado por produto e unidade nos dois periodos (os dois
     * com quantidade). @return array{linhas: array<int, array>, total: int}
     */
    public static function precos(string $base, array $f, array $p, array $cfg, int $limite = 15): array
    {
        $a = 'x.data BETWEEN ? AND ?';
        $sql = "SELECT y.*, ROUND(y.valor_atual / y.qtd_atual, 4) AS preco_atual, ROUND(y.valor_anterior / y.qtd_anterior, 4) AS preco_anterior,
                    ROUND((y.valor_atual * y.qtd_anterior - y.valor_anterior * y.qtd_atual) * 100 / (y.valor_anterior * y.qtd_atual), 2) AS pct
                FROM (SELECT x.produto_codigo AS produto, x.unidade,
                        SUM(CASE WHEN $a THEN x.valor END) AS valor_atual, SUM(CASE WHEN $a THEN x.quantidade END) AS qtd_atual,
                        SUM(CASE WHEN $a THEN x.valor END) AS valor_anterior, SUM(CASE WHEN $a THEN x.quantidade END) AS qtd_anterior
                      %s AND x.unidade IS NOT NULL GROUP BY produto, unidade) y
                WHERE y.qtd_atual > 0 AND y.qtd_anterior > 0 AND y.valor_anterior >= ?";
        [$de, $params] = Indicadores::de($base, ['de' => $p['anterior'][0], 'ate' => $p['atual'][1]] + $f);
        $sql = sprintf($sql, $de);
        $pp = [...$p['atual'], ...$p['atual'], ...$p['anterior'], ...$p['anterior'], ...$params, $cfg['valor_minimo']];
        $cond = 'ABS(z.pct) >= ?';
        $total = (int) Indicadores::consultar("SELECT COUNT(*) AS n FROM ($sql) z WHERE $cond", [...$pp, $cfg['variacao_preco']])[0]['n'];
        $linhas = Indicadores::consultar("SELECT z.* FROM ($sql) z WHERE $cond ORDER BY ABS(z.pct) DESC, z.produto LIMIT " . max(1, $limite), [...$pp, $cfg['variacao_preco']]);
        $descricoes = self::descricoes(array_column($linhas, 'produto'));

        foreach ($linhas as &$l) {
            $l['descricao'] = $descricoes[$l['produto']] ?? null;
        }

        return ['linhas' => $linhas, 'total' => $total];
    }

    // --- apoio ---------------------------------------------------------------------

    /**
     * Soma de uma medida no periodo atual e no anterior, por chave, com a
     * diferenca e a variacao em DECIMAL.
     * @return array{0:string, 1:array<int, mixed>}
     */
    private static function comparacao(string $base, array $f, array $p, string $colunas, string $medida, string $condicao, string $agrupar, array $paramsCondicao = []): array
    {
        $atual = 'x.data BETWEEN ? AND ?';
        // o intervalo total cobre os dois periodos; cada soma pega so o seu
        [$de, $params] = Indicadores::de($base, ['de' => $p['anterior'][0], 'ate' => $p['atual'][1]] + $f);
        $sql = "SELECT g.*, ROUND(g.atual - g.anterior, 3) AS dif, IF(g.anterior > 0, ROUND((g.atual - g.anterior) * 100 / g.anterior, 2), NULL) AS pct
                FROM (SELECT $colunas,
                        COALESCE(SUM(CASE WHEN $atual THEN $medida END), 0) AS atual,
                        COALESCE(SUM(CASE WHEN $atual THEN $medida END), 0) AS anterior,
                        COALESCE(SUM(CASE WHEN $atual THEN x.valor END), 0) AS valor_atual,
                        COALESCE(SUM(CASE WHEN $atual THEN x.valor END), 0) AS valor_anterior
                      $de AND $condicao GROUP BY $agrupar) g";

        return [$sql, [...$p['atual'], ...$p['anterior'], ...$p['atual'], ...$p['anterior'], ...$params, ...$paramsCondicao]];
    }

    /** WHERE, ORDER BY e parametros de cada sentido. */
    private static function criterio(string $sentido, string $variacao, string $valorMinimo): array
    {
        return match ($sentido) {
            'crescimento' => ['y.anterior > 0 AND y.valor_anterior >= ? AND y.pct >= ?', 'y.pct DESC, y.dif DESC', [$valorMinimo, $variacao]],
            'novo' => ['y.anterior = 0 AND y.atual > 0 AND y.valor_atual >= ?', 'y.valor_atual DESC', [$valorMinimo]],
            default => ['y.anterior > 0 AND y.valor_anterior >= ? AND y.pct <= -?', 'y.pct ASC, y.dif ASC', [$valorMinimo, $variacao]],
        };
    }

    /** @return array<string, string> */
    private static function nomes(string $alvo, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($alvo === 'total' || $ids === []) {
            return [];
        }

        $sql = $alvo === 'grupo'
            ? 'SELECT id, nome FROM grupos_economicos WHERE id IN (' . implode(',', $ids) . ')'
            : "SELECT id, CONCAT(codigo_uno, ' · ', COALESCE(NULLIF(nome_fantasia, ''), razao_social)) AS nome FROM clientes WHERE id IN (" . implode(',', $ids) . ')';
        $saida = [];

        foreach (Database::connection()->query($sql)->fetchAll() as $r) {
            $saida[(string) $r['id']] = (string) $r['nome'];
        }

        return $saida;
    }

    /** @return array<string, string> id => nome da familia */
    private static function familias(): array
    {
        static $cache = null;

        if ($cache === null) {
            $cache = [];

            foreach (Familia::todas() as $fa) {
                $cache[(string) $fa['id']] = Familia::nome($fa);
            }
        }

        return $cache;
    }

    /** @return array<string, string> codigo => descricao tecnica */
    private static function descricoes(array $codigos): array
    {
        $codigos = array_values(array_unique(array_map('strval', $codigos)));

        if ($codigos === []) {
            return [];
        }

        $stmt = Database::connection()->prepare('SELECT codigo_uno, descricao_tecnica FROM produtos WHERE codigo_uno IN (' . implode(',', array_fill(0, count($codigos), '?')) . ')');
        $stmt->execute($codigos);

        return array_column($stmt->fetchAll(), 'descricao_tecnica', 'codigo_uno');
    }
}
