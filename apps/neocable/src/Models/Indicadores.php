<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;
use Neo\Core\Regioes;

/**
 * Fase 5 - BI comercial. Tudo calculado dos registros importados:
 *
 *  - vendas      = itens de pedidos cuja SITUACAO conta nos indicadores,
 *                  pela data de abertura;
 *  - faturamento = itens de notas cuja NOP conta nos indicadores, pela data
 *                  de faturamento.
 *  (Regras dos indicadores: nada conta ate o gestor marcar.)
 *
 * Valores sempre SEM IPI (Total sem IPI). Volume por unidade do produto:
 * metros (MT) e quilos (KG) separados, nunca somados; item de produto fora
 * do cadastro fica em "sem unidade". Grupo economico = o gravado no
 * documento (grupo do cliente vigente na data). Regiao = regiao do IBGE pela
 * UF do cliente. Contas em DECIMAL no banco, arredondadas so na saida.
 */
final class Indicadores
{
    public const BASES = ['vendas' => 'Vendas (pedidos)', 'faturamento' => 'Faturamento (notas)'];

    public const DIMENSOES = [
        'cliente' => 'Cliente',
        'grupo' => 'Grupo econômico',
        'produto' => 'Produto',
        'familia' => 'Família',
        'uf' => 'Estado',
        'regiao' => 'Região',
        'vendedor' => 'Vendedor',
    ];

    /** Itens que contam, com as colunas de analise. */
    private static function itens(string $base): string
    {
        if ($base === 'faturamento') {
            return "SELECT n.id AS doc_id, n.numero AS doc, n.cliente_id, n.grupo_economico_id AS grupo_id, UPPER(COALESCE(n.uf, '')) AS uf,
                        " . Regioes::sql("COALESCE(n.uf, '')") . " AS regiao, COALESCE(n.vendedor, '') AS vendedor, n.data_faturamento AS data,
                        ni.produto_id, ni.produto_codigo, pr.unidade, pr.familia_id, ni.quantidade, ni.total_sem_ipi AS valor
                    FROM nota_itens ni JOIN notas n ON n.id = ni.nota_id LEFT JOIN produtos pr ON pr.id = ni.produto_id
                    WHERE n.nop IN (SELECT valor FROM regras_indicadores WHERE tipo = 'nop' AND conta_nos_indicadores = 1)";
        }

        return "SELECT p.id AS doc_id, p.codigo_uno AS doc, p.cliente_id, p.grupo_economico_id AS grupo_id, UPPER(COALESCE(p.uf_cliente, '')) AS uf,
                    " . Regioes::sql("COALESCE(p.uf_cliente, '')") . " AS regiao, COALESCE(p.vendedor, '') AS vendedor, DATE(p.data_abertura) AS data,
                    pi.produto_id, pi.produto_codigo, pr.unidade, pr.familia_id, pi.quantidade, pi.total_sem_ipi AS valor
                FROM pedido_itens pi JOIN pedidos p ON p.id = pi.pedido_id LEFT JOIN produtos pr ON pr.id = pi.produto_id
                WHERE p.situacao IN (SELECT valor FROM regras_indicadores WHERE tipo = 'situacao_pedido' AND conta_nos_indicadores = 1)";
    }

    /** Alguma situacao (vendas) / NOP (faturamento) marcada como "conta"? */
    /** Ja existe algum pedido (vendas) ou nota (faturamento) gravado? */
    public static function temDocumentos(string $base): bool
    {
        return (bool) Database::connection()->query('SELECT EXISTS (SELECT 1 FROM ' . ($base === 'faturamento' ? 'notas' : 'pedidos') . ')')->fetchColumn();
    }

    public static function temRegra(string $base): bool
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM regras_indicadores WHERE tipo = ? AND conta_nos_indicadores = 1');
        $stmt->execute([$base === 'faturamento' ? 'nop' : 'situacao_pedido']);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * FROM + WHERE dos filtros.
     * @param array{de?:string, ate?:string, cliente?:string, cliente_id?:int, clientes?:array<int,int>, familias?:array<int,int>, grupo?:string, uf?:string, regiao?:string, produto?:string, familia?:string, vendedor?:string} $f
     * @return array{0:string, 1:array<int, mixed>}
     */
    public static function de(string $base, array $f, string $join = ''): array
    {
        $cond = [];
        $p = [];

        foreach (['de' => 'x.data >= ?', 'ate' => 'x.data <= ?', 'uf' => 'x.uf = ?', 'regiao' => 'x.regiao = ?', 'vendedor' => 'x.vendedor = ?'] as $campo => $sql) {
            if (($f[$campo] ?? '') !== '') {
                $cond[] = $sql;
                $p[] = $f[$campo];
            }
        }

        if (($f['cliente'] ?? '') !== '') {
            $cond[] = 'x.cliente_id IN (SELECT id FROM clientes WHERE codigo_uno = ? OR razao_social LIKE ? OR nome_fantasia LIKE ?)';
            array_push($p, $f['cliente'], '%' . $f['cliente'] . '%', '%' . $f['cliente'] . '%');
        }

        if (isset($f['clientes'])) {
            $ids = array_map('intval', $f['clientes']) ?: [0];
            $cond[] = 'x.cliente_id IN (' . implode(',', $ids) . ')';
        }

        if (($f['grupo'] ?? '') === 'sem') {
            $cond[] = 'x.grupo_id IS NULL';
        } elseif (ctype_digit((string) ($f['grupo'] ?? ''))) {
            $cond[] = 'x.grupo_id = ?';
            $p[] = (int) $f['grupo'];
        }

        if (($f['produto'] ?? '') !== '') {
            $cond[] = 'x.produto_codigo LIKE ?';
            $p[] = $f['produto'] . '%';
        }

        if (ctype_digit((string) ($f['familia'] ?? ''))) {
            $cond[] = 'x.familia_id = ?';
            $p[] = (int) $f['familia'];
        }

        if (isset($f['familias'])) {
            $ids = array_map('intval', $f['familias']) ?: [0];
            $cond[] = 'x.familia_id IN (' . implode(',', $ids) . ')';
        }

        return ['FROM (' . self::itens($base) . ') x' . $join . ($cond === [] ? '' : ' WHERE ' . implode(' AND ', $cond)), $p];
    }

    public static function consultar(string $sql, array $params): array
    {
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    private const SOMAS = "ROUND(SUM(x.valor), 2) AS valor, COUNT(DISTINCT x.doc_id) AS docs,
        ROUND(SUM(CASE WHEN x.unidade = 'MT' THEN x.quantidade END), 3) AS mt,
        ROUND(SUM(CASE WHEN x.unidade = 'KG' THEN x.quantidade END), 3) AS kg,
        SUM(x.unidade IS NULL) AS sem_unidade";

    /** @return array{valor:?string, docs:int, mt:?string, kg:?string, sem_unidade:int, clientes:int, ticket:?string} */
    public static function totais(string $base, array $f): array
    {
        [$de, $p] = self::de($base, $f);
        $r = self::consultar('SELECT ' . self::SOMAS . ", COUNT(DISTINCT x.cliente_id) AS clientes,
                ROUND(SUM(x.valor) / NULLIF(COUNT(DISTINCT x.doc_id), 0), 2) AS ticket $de", $p)[0];
        $r['docs'] = (int) $r['docs'];
        $r['clientes'] = (int) $r['clientes'];
        $r['sem_unidade'] = (int) $r['sem_unidade'];

        return $r;
    }

    /** Serie mensal. @return array<string, array> 'YYYY-MM' => somas */
    public static function mensal(string $base, array $f): array
    {
        [$de, $p] = self::de($base, $f);
        $saida = [];

        foreach (self::consultar("SELECT DATE_FORMAT(x.data, '%Y-%m') AS mes, " . self::SOMAS . " $de GROUP BY mes HAVING mes IS NOT NULL ORDER BY mes", $p) as $r) {
            $saida[$r['mes']] = $r;
        }

        return $saida;
    }

    /**
     * Ranking por dimensao, com participacao no total.
     * @param string $ordem valor | mt | kg
     * @return array<int, array> chave, nome, somas, participacao
     */
    public static function ranking(string $base, string $dimensao, array $f, int $limite = 10, string $ordem = 'valor'): array
    {
        [$chave, $nome, $join] = match ($dimensao) {
            'cliente' => ['x.cliente_id', "CONCAT(c.codigo_uno, ' · ', c.razao_social)", ' LEFT JOIN clientes c ON c.id = x.cliente_id'],
            'grupo' => ['COALESCE(x.grupo_id, 0)', "COALESCE(g.nome, 'Sem grupo econômico')", ' LEFT JOIN grupos_economicos g ON g.id = x.grupo_id'],
            'produto' => ['x.produto_codigo', "CONCAT(x.produto_codigo, COALESCE(CONCAT(' · ', pr2.descricao_tecnica), ''))", ' LEFT JOIN produtos pr2 ON pr2.id = x.produto_id'],
            'familia' => ['COALESCE(x.familia_id, 0)', "COALESCE(f.nome_exibicao, TRIM(CONCAT(f.subgrupo_02, ' ', f.secao)), 'Sem família')", ' LEFT JOIN familias f ON f.id = x.familia_id'],
            'uf' => ['x.uf', "IF(x.uf = '', 'Sem UF', x.uf)", ''],
            'regiao' => ['x.regiao', 'x.regiao', ''],
            'vendedor' => ['x.vendedor', "IF(x.vendedor = '', 'Sem vendedor', x.vendedor)", ''],
            default => throw new \InvalidArgumentException('dimensão'),
        };
        [$de, $p] = self::de($base, $f, $join);
        $ordenar = match ($ordem) {
            'mt' => "SUM(CASE WHEN x.unidade = 'MT' THEN x.quantidade END) DESC",
            'kg' => "SUM(CASE WHEN x.unidade = 'KG' THEN x.quantidade END) DESC",
            default => 'SUM(x.valor) DESC',
        };
        $limite = max(1, min(500, $limite));
        $linhas = self::consultar("SELECT $chave AS chave, $nome AS nome, " . self::SOMAS . " $de GROUP BY $chave, $nome ORDER BY $ordenar, nome LIMIT $limite", $p);
        $total = self::totais($base, $f)['valor'];

        foreach ($linhas as &$l) {
            $l['participacao'] = self::percentual($l['valor'], $total);
        }

        return $linhas;
    }

    /** Valores por dimensao (sem limite), indexados pela chave: para comparar periodos. @return array<string, array> */
    public static function porChave(string $base, string $dimensao, array $f): array
    {
        $saida = [];

        foreach (self::ranking($base, $dimensao, $f, 500) as $l) {
            $saida[(string) $l['chave']] = $l;
        }

        return $saida;
    }

    /** Lista de vendedores com movimento (para o filtro). @return array<int, string> */
    public static function vendedores(): array
    {
        return array_map('strval', Database::connection()->query(
            "SELECT vendedor FROM pedidos WHERE vendedor IS NOT NULL AND vendedor <> '' UNION SELECT vendedor FROM notas WHERE vendedor IS NOT NULL AND vendedor <> '' ORDER BY 1"
        )->fetchAll(\PDO::FETCH_COLUMN));
    }

    // --- pedidos emitidos x faturados ---------------------------------------

    /**
     * Pedidos do periodo (que contam) x o que foi faturado deles (notas que
     * contam, ligadas ao pedido, em qualquer data).
     * @return array{resumo: array, pedidos: array<int, array>}
     */
    public static function pedidosFaturados(array $f, int $limite = 30): array
    {
        [$de, $p] = self::de('vendas', $f);
        $faturado = "SELECT n.pedido_id, SUM(ni.total_sem_ipi) AS faturado, COUNT(DISTINCT n.id) AS notas FROM nota_itens ni JOIN notas n ON n.id = ni.nota_id
                     WHERE n.pedido_id IS NOT NULL AND n.nop IN (SELECT valor FROM regras_indicadores WHERE tipo = 'nop' AND conta_nos_indicadores = 1)
                     GROUP BY n.pedido_id";
        $porPedido = "SELECT x.doc_id, x.doc, x.cliente_id, MIN(x.data) AS data, SUM(x.valor) AS pedido FROM " . substr($de, 5) . ' GROUP BY x.doc_id, x.doc, x.cliente_id';
        $sql = "SELECT y.*, COALESCE(fa.faturado, 0) AS faturado, COALESCE(fa.notas, 0) AS notas, y.pedido - COALESCE(fa.faturado, 0) AS saldo
                FROM ($porPedido) y LEFT JOIN ($faturado) fa ON fa.pedido_id = y.doc_id";

        $resumo = self::consultar("SELECT COUNT(*) AS pedidos, ROUND(SUM(z.pedido), 2) AS pedido, ROUND(SUM(z.faturado), 2) AS faturado, ROUND(SUM(z.saldo), 2) AS saldo,
                    SUM(z.faturado = 0) AS sem_nota, SUM(z.faturado > 0 AND z.saldo > 0) AS parciais, SUM(z.faturado > 0 AND z.saldo <= 0) AS completos
                FROM ($sql) z", $p)[0];
        $resumo['percentual'] = self::percentual($resumo['faturado'], $resumo['pedido']);
        $pedidos = self::consultar("SELECT z.doc, z.doc_id, z.data, z.notas, c.codigo_uno AS cliente_codigo, c.razao_social AS cliente_nome,
                    ROUND(z.pedido, 2) AS pedido, ROUND(z.faturado, 2) AS faturado, ROUND(z.saldo, 2) AS saldo
                FROM ($sql) z JOIN clientes c ON c.id = z.cliente_id WHERE z.saldo <> 0 ORDER BY z.saldo DESC LIMIT " . max(1, min(500, $limite)), $p);

        return ['resumo' => $resumo, 'pedidos' => $pedidos];
    }

    // --- consumo: periodos equivalentes -------------------------------------

    /**
     * Os tres comparativos de periodos equivalentes a partir de uma data.
     * @return array<string, array{titulo:string, atual:array{0:string,1:string}, anterior:array{0:string,1:string}}>
     */
    public static function periodos(string $referencia): array
    {
        $ref = new \DateTimeImmutable($referencia);
        $menosAno = static fn (\DateTimeImmutable $d): string => $d->modify('-1 year')->format('Y-m-d');

        return [
            'mes' => ['titulo' => 'Mês até ' . $ref->format('d/m') . ' x mesmo período do ano anterior',
                'atual' => [$ref->format('Y-m-01'), $ref->format('Y-m-d')],
                'anterior' => [$menosAno($ref->modify('first day of this month')), $menosAno($ref)]],
            'ano' => ['titulo' => 'Acumulado do ano x acumulado do ano anterior',
                'atual' => [$ref->format('Y-01-01'), $ref->format('Y-m-d')],
                'anterior' => [$menosAno($ref->modify('first day of january this year')), $menosAno($ref)]],
            '12m' => ['titulo' => 'Últimos 12 meses x 12 meses anteriores',
                'atual' => [$ref->modify('-12 months +1 day')->format('Y-m-d'), $ref->format('Y-m-d')],
                'anterior' => [$ref->modify('-24 months +1 day')->format('Y-m-d'), $ref->modify('-12 months')->format('Y-m-d')]],
        ];
    }

    /**
     * Volume e valor por familia+unidade e por produto+unidade nos dois
     * periodos, com diferenca absoluta e percentual (so a mesma unidade e
     * comparada). Ordenado da maior queda de volume para o maior crescimento.
     * @return array{familias: array<int, array>, produtos: array<int, array>, total: array}
     */
    public static function comparativo(string $base, array $f, array $periodo): array
    {
        $saida = [];

        foreach (['familia' => "COALESCE(x.familia_id, 0)", 'produto' => 'x.produto_codigo'] as $nivel => $chave) {
            $linhas = [];

            foreach (['atual', 'anterior'] as $lado) {
                [$de, $p] = self::de($base, ['de' => $periodo[$lado][0], 'ate' => $periodo[$lado][1]] + $f);
                $sql = "SELECT $chave AS chave, COALESCE(x.unidade, '') AS unidade, ROUND(SUM(x.quantidade), 3) AS volume, ROUND(SUM(x.valor), 2) AS valor $de GROUP BY $chave, unidade";

                foreach (self::consultar($sql, $p) as $r) {
                    $k = $r['chave'] . '|' . $r['unidade'];
                    $linhas[$k] ??= ['chave' => (string) $r['chave'], 'unidade' => $r['unidade'], 'atual' => null, 'anterior' => null, 'valor_atual' => null, 'valor_anterior' => null];
                    $linhas[$k][$lado] = $r['volume'];
                    $linhas[$k]['valor_' . $lado] = $r['valor'];
                }
            }

            $saida[$nivel . 's'] = self::comDiferencas(array_values($linhas), $nivel);
        }

        foreach (['atual', 'anterior'] as $lado) {
            $saida['total'][$lado] = self::totais($base, ['de' => $periodo[$lado][0], 'ate' => $periodo[$lado][1]] + $f);
        }

        return $saida;
    }

    /** Nomes + diferencas (exatas, em DECIMAL) + ordenacao. */
    private static function comDiferencas(array $linhas, string $nivel): array
    {
        if ($linhas === []) {
            return [];
        }

        $pdo = Database::connection();
        $nomes = [];

        if ($nivel === 'familia') {
            foreach ($pdo->query("SELECT id, COALESCE(nome_exibicao, TRIM(CONCAT(subgrupo_02, ' ', secao))) AS nome FROM familias")->fetchAll() as $r) {
                $nomes[(string) $r['id']] = $r['nome'];
            }
        } else {
            $codigos = array_values(array_unique(array_column($linhas, 'chave')));
            $stmt = $pdo->prepare('SELECT codigo_uno, id, descricao_tecnica FROM produtos WHERE codigo_uno IN (' . implode(',', array_fill(0, count($codigos), '?')) . ')');
            $stmt->execute($codigos);

            foreach ($stmt->fetchAll() as $r) {
                $nomes[$r['codigo_uno']] = (string) $r['descricao_tecnica'];
            }
        }

        // diferencas no banco (DECIMAL exato)
        $calc = $pdo->prepare('SELECT ROUND(CAST(? AS DECIMAL(20,3)) - CAST(? AS DECIMAL(20,3)), 3) AS dif,
                                      ROUND((CAST(? AS DECIMAL(20,3)) - CAST(? AS DECIMAL(20,3))) / NULLIF(CAST(? AS DECIMAL(20,3)), 0) * 100, 2) AS pct');

        foreach ($linhas as &$l) {
            $l['nome'] = $nivel === 'familia' ? ($nomes[$l['chave']] ?? 'Sem família') : $l['chave'];
            $l['descricao'] = $nivel === 'produto' ? ($nomes[$l['chave']] ?? 'Fora do cadastro') : null;
            $a = $l['atual'] ?? '0';
            $b = $l['anterior'] ?? '0';
            $calc->execute([$a, $b, $a, $b, $b]);
            $r = $calc->fetch();
            $l['dif'] = $r['dif'];
            $l['pct'] = $l['anterior'] === null ? null : $r['pct'];
        }

        // so ordena (os valores mostrados sao os exatos do banco)
        usort($linhas, static fn ($x, $y) => (float) $x['dif'] <=> (float) $y['dif']);

        return $linhas;
    }

    /** a / b x 100, 2 casas (DECIMAL no banco). null se b vazio ou zero. */
    public static function percentual(?string $a, ?string $b): ?string
    {
        if ($a === null || $b === null || (float) $b == 0.0) {
            return null;
        }

        $stmt = Database::connection()->prepare('SELECT ROUND(CAST(? AS DECIMAL(30,6)) / CAST(? AS DECIMAL(30,6)) * 100, 2)');
        $stmt->execute([$a, $b]);

        return (string) $stmt->fetchColumn();
    }

    /** Variacao % de b para a ((a - b) / b x 100). */
    public static function variacao(?string $a, ?string $b): ?string
    {
        if ($a === null || $b === null || (float) $b == 0.0) {
            return null;
        }

        $stmt = Database::connection()->prepare('SELECT ROUND((CAST(? AS DECIMAL(30,6)) - CAST(? AS DECIMAL(30,6))) / CAST(? AS DECIMAL(30,6)) * 100, 2)');
        $stmt->execute([$a, $b, $b]);

        return (string) $stmt->fetchColumn();
    }

    /** O mesmo periodo um ano antes (null se o periodo nao tiver inicio e fim). @return array{de:string, ate:string}|null */
    public static function anoAnterior(array $f): ?array
    {
        if (($f['de'] ?? '') === '' || ($f['ate'] ?? '') === '') {
            return null;
        }

        return [
            'de' => (new \DateTimeImmutable($f['de']))->modify('-1 year')->format('Y-m-d'),
            'ate' => (new \DateTimeImmutable($f['ate']))->modify('-1 year')->format('Y-m-d'),
        ];
    }
}
