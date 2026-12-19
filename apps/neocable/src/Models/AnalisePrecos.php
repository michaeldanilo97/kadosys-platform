<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;
use Neo\Core\Formato;

/**
 * Fase 4 - Inteligencia de precos. Tres comparacoes, todas sem IPI e em
 * precos unitarios (contas em DECIMAL no banco, sem float):
 *
 *  - vendas:            Tabela x Venda       (item do pedido)
 *  - faturamento:       Tabela x Faturamento (item da nota)
 *  - venda_faturamento: Venda x Faturamento  (item da nota x item do pedido)
 *
 * Regras aprovadas pelo gestor:
 *  1. Vigencia: vale a tabela da competencia do MES DE ABERTURA do pedido
 *     (para o pedido e para as notas dele). Havendo mais de uma versao da
 *     competencia, vale a ultima importada. Sem tabela do mes = sem
 *     referencia (nunca a tabela atual nem a anterior).
 *  2. Frete: referencia = preco da tabela x (1 + % de frete do cliente /
 *     100) so quando o Tp Frete do pedido e CIF; no FOB, preco puro da
 *     tabela. O % e o vigente na abertura do pedido (historico do
 *     cliente); antes do primeiro % registrado vale o primeiro.
 *  3. ICMS da nota: herdado do item do pedido (mesmo produto) e conferido
 *     com o numero da coluna "Tabela de Precos" da nota; se nao bater,
 *     pendencia.
 *  4. Coluna EXP: cliente com UF "EX" e ICMS 0%. EX com ICMS diferente de
 *     0%, ou 0% fora do EX: pendencia (dados inconsistentes).
 *  5. PIS/COFINS: a tabela tem PIS/COFINS. Nota com NOP sem PIS/COFINS
 *     ("S PCI" ou "S PC", ex. "6.101 S PCI", "6.401 S PC") compara com
 *     tabela x (1 + frete/100) x (1 - 9,25/100). "S IPI" nao muda nada
 *     (a tabela e sem IPI). Pedido e nota ja saem sem os 9,25%: Venda x
 *     Faturamento nao muda. Tabela x Venda: item do pedido com Valor PIS
 *     e Valor COFINS zerados (os dois informados e = 0) segue a mesma
 *     conta; vazio (nao informado) compara com a tabela cheia.
 *
 * Preco praticado = preco unitario do relatorio (pedido: "Preco Sem(IPI)";
 * nota: "Preco Venda", que no relatorio e sempre igual a Total sem IPI /
 * Qtd). Em alguns pedidos o "Total (sem IPI)" do UNO nao bate com
 * Qtd x Preco: o item e comparado pelo preco unitario e fica marcado.
 */
final class AnalisePrecos
{
    public const ABAS = [
        'vendas' => 'Tabela x Venda',
        'faturamento' => 'Tabela x Faturamento',
        'venda_faturamento' => 'Venda x Faturamento',
    ];

    /** Por que um item ficou sem comparacao. */
    public const MOTIVOS = [
        'icms' => 'ICMS não identificado',
        'exp' => 'EX x ICMS 0% inconsistente',
        'sem_data' => 'Pedido sem data de abertura',
        'sem_tabela' => 'Sem tabela de preços do mês',
        'sem_preco' => 'Produto sem preço na coluna',
        'unidade' => 'Unidade da tabela diferente do produto',
        'frete_tipo' => 'Tipo de frete não informado',
        'sem_frete' => 'Cliente sem % de frete',
        'sem_pedido' => 'Nota sem pedido vinculado',
        'sem_item_pedido' => 'Produto não está no pedido',
        'pedido_varios_precos' => 'Produto com mais de um preço no pedido',
        'qtd' => 'Quantidade ou preço zerado',
    ];

    /** Origem/falha da aliquota herdada pela nota (nota_itens.aliquota_origem). */
    public const ORIGEM_ALIQUOTA = [
        'pedido+tabela' => 'Herdada do pedido e conferida com a coluna Tabela de Preços da nota',
        'pedido' => 'Herdada do pedido (a nota não informa a tabela)',
        'sem_pedido' => 'A nota não está ligada a um pedido importado',
        'sem_item_pedido' => 'O produto da nota não está no pedido',
        'pedido_sem_icms' => 'O ICMS do item do pedido não foi identificado',
        'pedido_icms_divergente' => 'O produto aparece no pedido com mais de uma alíquota',
        'tabela_divergente' => 'A coluna Tabela de Preços da nota indica outra alíquota',
    ];

    /** % de PIS + COFINS que a tabela tem e a nota "S PCI"/"S PC" nao tem. */
    public const PIS_COFINS = '9.25';

    public const ORDENS = ['data' => 'Mais recentes', 'desconto' => 'Maior desconto', 'acrescimo' => 'Maior acréscimo', 'valor' => 'Maior valor'];

    private const TABELA_DO_MES = '(SELECT competencia, MAX(id) AS id FROM tabelas_preco GROUP BY competencia)';

    private const FAMILIA_NOME = "COALESCE(f.nome_exibicao, TRIM(CONCAT(f.subgrupo_02, ' ', f.secao)))";

    /** % de frete do cliente vigente numa data (antes do primeiro registro, o primeiro). */
    private static function freteVigente(string $cliente, string $data, string $atual): string
    {
        return "COALESCE(
            (SELECT h.percentual_frete FROM cliente_frete_historico h WHERE h.cliente_id = $cliente AND h.percentual_frete IS NOT NULL
                AND h.vigente_desde <= $data ORDER BY h.vigente_desde DESC, h.id DESC LIMIT 1),
            (SELECT h.percentual_frete FROM cliente_frete_historico h WHERE h.cliente_id = $cliente AND h.percentual_frete IS NOT NULL
                ORDER BY h.vigente_desde, h.id LIMIT 1),
            $atual)";
    }

    private static function modalidade(string $tipoFrete): string
    {
        return "CASE WHEN UPPER(TRIM($tipoFrete)) LIKE 'CIF%' THEN 'CIF' WHEN UPPER(TRIM($tipoFrete)) LIKE 'FOB%' THEN 'FOB' END";
    }

    /** 1 quando a NOP e sem PIS/COFINS ("S PCI" ou "S PC"; regra 5). */
    public static function semPisCofins(string $nop): string
    {
        return "(UPPER(COALESCE($nop, '')) REGEXP 'S/? ?PC(I)?([^A-Z]|\$)')";
    }

    /** Coluna da tabela pela aliquota identificada e pela UF (regra 4). */
    private static function coluna(string $status, string $aliquota, string $uf): string
    {
        return "CASE WHEN $status <> 'identificada' THEN NULL
                     WHEN $uf = 'EX' AND $aliquota = 0 THEN 'EXP'
                     WHEN $uf <> 'EX' AND $aliquota IN (4, 7, 12, 18) THEN CAST(CAST($aliquota AS UNSIGNED) AS CHAR)
                END";
    }

    /** Motivo de "sem comparacao" das comparacoes com a tabela (null = comparavel). */
    private const MOTIVO_TABELA = "CASE
            WHEN b.aliquota_status <> 'identificada' THEN 'icms'
            WHEN b.coluna IS NULL THEN 'exp'
            WHEN b.competencia IS NULL THEN 'sem_data'
            WHEN tv.id IS NULL THEN 'sem_tabela'
            WHEN ti.id IS NULL THEN 'sem_preco'
            WHEN ti.unidade IS NOT NULL AND b.unidade IS NOT NULL AND ti.unidade <> b.unidade THEN 'unidade'
            WHEN b.modalidade IS NULL THEN 'frete_tipo'
            WHEN b.frete IS NULL THEN 'sem_frete'
            WHEN b.quantidade <= 0 OR b.preco IS NULL OR b.preco <= 0 THEN 'qtd'
        END";

    /** Item do pedido com a referencia da tabela. */
    private static function sqlVendas(): string
    {
        $base = "SELECT pi.id, p.codigo_uno AS documento, NULL AS documento_2, p.situacao, DATE(p.data_abertura) AS data_ref,
                    p.cliente_id, c.codigo_uno AS cliente_codigo, c.razao_social AS cliente_nome,
                    p.grupo_economico_id AS grupo_id, g.nome AS grupo_nome, COALESCE(p.uf_cliente, '') AS uf,
                    pi.produto_id, pi.produto_codigo, pr.descricao_tecnica, pr.unidade, pr.familia_id, " . self::FAMILIA_NOME . " AS familia_nome,
                    pi.quantidade, pi.preco_sem_ipi AS preco, pi.total_sem_ipi AS total_uno, pi.aliquota_icms, pi.aliquota_status,
                    (pi.valor_pis = 0 AND pi.valor_cofins = 0) AS sem_pis_cofins,
                    DATE_FORMAT(p.data_abertura, '%Y-%m') AS competencia,
                    " . self::coluna('pi.aliquota_status', 'pi.aliquota_icms', "COALESCE(p.uf_cliente, '')") . " AS coluna,
                    " . self::modalidade('p.tipo_frete') . " AS modalidade, p.tipo_frete,
                    CASE WHEN " . self::modalidade('p.tipo_frete') . " = 'CIF' THEN " . self::freteVigente('p.cliente_id', 'p.data_abertura', 'c.percentual_frete') . "
                         WHEN " . self::modalidade('p.tipo_frete') . " = 'FOB' THEN 0 END AS frete
                 FROM pedido_itens pi
                 JOIN pedidos p ON p.id = pi.pedido_id
                 JOIN clientes c ON c.id = p.cliente_id
                 LEFT JOIN grupos_economicos g ON g.id = p.grupo_economico_id
                 LEFT JOIN produtos pr ON pr.id = pi.produto_id
                 LEFT JOIN familias f ON f.id = pr.familia_id";

        return self::comTabela($base);
    }

    /** Item da nota com a referencia da tabela (aliquota herdada do pedido). */
    private static function sqlFaturamento(): string
    {
        $abertura = 'COALESCE(p.data_abertura, n.data_abertura)';
        $base = "SELECT ni.id, n.numero AS documento, n.pedido_codigo_uno AS documento_2, n.nop AS situacao, n.data_faturamento AS data_ref,
                    n.cliente_id, c.codigo_uno AS cliente_codigo, c.razao_social AS cliente_nome,
                    n.grupo_economico_id AS grupo_id, g.nome AS grupo_nome, COALESCE(p.uf_cliente, n.uf, '') AS uf,
                    ni.produto_id, ni.produto_codigo, pr.descricao_tecnica, pr.unidade, pr.familia_id, " . self::FAMILIA_NOME . " AS familia_nome,
                    ni.quantidade, ni.preco_unitario AS preco, ni.total_sem_ipi AS total_uno, ni.aliquota_icms, ni.aliquota_status,
                    " . self::semPisCofins('n.nop') . " AS sem_pis_cofins,
                    DATE_FORMAT($abertura, '%Y-%m') AS competencia,
                    " . self::coluna('ni.aliquota_status', 'ni.aliquota_icms', "COALESCE(p.uf_cliente, n.uf, '')") . " AS coluna,
                    " . self::modalidade('p.tipo_frete') . " AS modalidade, p.tipo_frete,
                    CASE WHEN " . self::modalidade('p.tipo_frete') . " = 'CIF' THEN " . self::freteVigente('n.cliente_id', $abertura, 'c.percentual_frete') . "
                         WHEN " . self::modalidade('p.tipo_frete') . " = 'FOB' THEN 0 END AS frete
                 FROM nota_itens ni
                 JOIN notas n ON n.id = ni.nota_id
                 LEFT JOIN pedidos p ON p.id = n.pedido_id
                 JOIN clientes c ON c.id = n.cliente_id
                 LEFT JOIN grupos_economicos g ON g.id = n.grupo_economico_id
                 LEFT JOIN produtos pr ON pr.id = ni.produto_id
                 LEFT JOIN familias f ON f.id = pr.familia_id";

        return self::comTabela($base);
    }

    private static function comTabela(string $base): string
    {
        return "SELECT b.*, tv.id AS tabela_id, ti.preco AS preco_tabela, ti.preco * (1 + b.frete / 100)
                        * CASE WHEN b.sem_pis_cofins = 1 THEN 1 - CAST('" . self::PIS_COFINS . "' AS DECIMAL(5,2)) / 100 ELSE 1 END AS preco_ref,
                    " . self::MOTIVO_TABELA . " AS motivo
                FROM ($base) b
                LEFT JOIN " . self::TABELA_DO_MES . " tv ON tv.competencia = b.competencia
                LEFT JOIN tabela_preco_itens ti ON ti.tabela_preco_id = tv.id AND ti.produto_codigo = b.produto_codigo AND ti.coluna = b.coluna";
    }

    /** Item da nota x mesmo produto no pedido. */
    private static function sqlVendaFaturamento(): string
    {
        return "SELECT ni.id, n.numero AS documento, n.pedido_codigo_uno AS documento_2, n.nop AS situacao, n.data_faturamento AS data_ref,
                    n.cliente_id, c.codigo_uno AS cliente_codigo, c.razao_social AS cliente_nome,
                    n.grupo_economico_id AS grupo_id, g.nome AS grupo_nome, COALESCE(n.uf, '') AS uf,
                    ni.produto_id, ni.produto_codigo, pr.descricao_tecnica, pr.unidade, pr.familia_id, " . self::FAMILIA_NOME . " AS familia_nome,
                    ni.quantidade, ni.preco_unitario AS preco, ni.total_sem_ipi AS total_uno, 0 AS sem_pis_cofins,
                    NULL AS competencia, NULL AS coluna, NULL AS modalidade, NULL AS tipo_frete, NULL AS frete, NULL AS tabela_id, NULL AS preco_tabela,
                    CASE WHEN pa.precos = 1 THEN pa.preco END AS preco_ref,
                    CASE WHEN n.pedido_id IS NULL THEN 'sem_pedido'
                         WHEN pa.precos IS NULL THEN 'sem_item_pedido'
                         WHEN pa.precos > 1 THEN 'pedido_varios_precos'
                         WHEN ni.quantidade <= 0 OR ni.preco_unitario IS NULL OR ni.preco_unitario <= 0 OR pa.preco <= 0 THEN 'qtd'
                    END AS motivo
                 FROM nota_itens ni
                 JOIN notas n ON n.id = ni.nota_id
                 JOIN clientes c ON c.id = n.cliente_id
                 LEFT JOIN grupos_economicos g ON g.id = n.grupo_economico_id
                 LEFT JOIN produtos pr ON pr.id = ni.produto_id
                 LEFT JOIN familias f ON f.id = pr.familia_id
                 LEFT JOIN (SELECT pedido_id, produto_codigo, COUNT(DISTINCT preco_sem_ipi) AS precos, MIN(preco_sem_ipi) AS preco
                            FROM pedido_itens GROUP BY pedido_id, produto_codigo) pa
                        ON pa.pedido_id = n.pedido_id AND pa.produto_codigo = ni.produto_codigo";
    }

    /** Linhas da comparacao com os valores calculados (DECIMAL, exatos). */
    private static function sql(string $aba): string
    {
        $interna = match ($aba) {
            'faturamento' => self::sqlFaturamento(),
            'venda_faturamento' => self::sqlVendaFaturamento(),
            default => self::sqlVendas(),
        };

        return "SELECT x.*, x.quantidade * x.preco AS valor, x.quantidade * x.preco_ref AS valor_ref,
                    (x.preco - x.preco_ref) / x.preco_ref * 100 AS pct,
                    (x.total_uno IS NOT NULL AND ROUND(x.quantidade * x.preco, 2) <> x.total_uno) AS total_diverge
                FROM ($interna) x";
    }

    /**
     * As linhas da comparacao (um item por linha, com preco, preco_ref, pct,
     * motivo...), para consultas de fora (assistente). Mesmas regras da tela.
     */
    public static function linhas(string $aba): string
    {
        return self::sql($aba);
    }

    private static function tipoRegra(string $aba): string
    {
        return $aba === 'vendas' ? 'situacao_pedido' : 'nop';
    }

    /** Ha alguma situacao/NOP marcada como "conta" para esta aba? */
    public static function temRegra(string $aba): bool
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM regras_indicadores WHERE tipo = ? AND conta_nos_indicadores = 1');
        $stmt->execute([self::tipoRegra($aba)]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /** Valores de situacao (pedido) ou NOP (nota) conhecidos, para o filtro. @return array<int, string> */
    public static function situacoes(string $aba): array
    {
        $stmt = Database::connection()->prepare('SELECT valor FROM regras_indicadores WHERE tipo = ? ORDER BY valor');
        $stmt->execute([self::tipoRegra($aba)]);

        return array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * @param array{de?:string, ate?:string, q?:string, grupo?:string, familia?:string, uf?:string, situacao?:string, resultado?:string, ordem?:string} $f
     * @return array{0:string, 1:array<int, mixed>} WHERE e parametros
     */
    private static function filtros(string $aba, array $f): array
    {
        $cond = [];
        $params = [];

        if (($f['de'] ?? '') !== '') {
            $cond[] = 'y.data_ref >= ?';
            $params[] = $f['de'];
        }

        if (($f['ate'] ?? '') !== '') {
            $cond[] = 'y.data_ref <= ?';
            $params[] = $f['ate'];
        }

        if (($f['q'] ?? '') !== '') {
            $cond[] = '(y.cliente_codigo = ? OR y.cliente_nome LIKE ? OR y.documento = ? OR y.documento_2 = ? OR y.produto_codigo LIKE ?)';
            $q = $f['q'];
            array_push($params, $q, '%' . $q . '%', $q, $q, $q . '%');
        }

        if (($f['grupo'] ?? '') === 'sem') {
            $cond[] = 'y.grupo_id IS NULL';
        } elseif (ctype_digit($f['grupo'] ?? '')) {
            $cond[] = 'y.grupo_id = ?';
            $params[] = (int) $f['grupo'];
        }

        if (ctype_digit($f['familia'] ?? '')) {
            $cond[] = 'y.familia_id = ?';
            $params[] = (int) $f['familia'];
        }

        if (($f['uf'] ?? '') !== '') {
            $cond[] = 'y.uf = ?';
            $params[] = $f['uf'];
        }

        $situacao = $f['situacao'] ?? '';

        if ($situacao === 'contam') {
            $cond[] = 'y.situacao IN (SELECT valor FROM regras_indicadores WHERE tipo = ? AND conta_nos_indicadores = 1)';
            $params[] = self::tipoRegra($aba);
        } elseif ($situacao !== '' && $situacao !== 'todas') {
            $cond[] = 'y.situacao = ?';
            $params[] = $situacao;
        }

        return [$cond === [] ? '' : ' WHERE ' . implode(' AND ', $cond), $params];
    }

    /**
     * Resumo, quebras e itens de uma aba.
     * @return array{resumo: array, motivos: array<string, int>, grupos: array, familias: array, clientes: array, sem_tabela: array, itens: array, total: int}
     */
    public static function analisar(string $aba, array $f, int $pagina, int $porPagina = 50): array
    {
        $pdo = Database::connection();
        $sql = self::sql($aba);
        [$where, $params] = self::filtros($aba, $f);
        $de = "FROM ($sql) y $where";
        $comparaveis = $where === '' ? ' WHERE y.motivo IS NULL' : ' AND y.motivo IS NULL';
        $consulta = static function (string $q) use ($pdo, $params): array {
            $stmt = $pdo->prepare($q);
            $stmt->execute($params);

            return $stmt->fetchAll();
        };
        $somas = 'COUNT(*) AS itens, ROUND(SUM(y.valor), 2) AS valor, ROUND(SUM(y.valor_ref), 2) AS valor_ref,
                  ROUND(SUM(y.valor) - SUM(y.valor_ref), 2) AS dif, ROUND((SUM(y.valor) - SUM(y.valor_ref)) / SUM(y.valor_ref) * 100, 2) AS pct';

        $resumo = $consulta("SELECT $somas, SUM(y.pct > 0) AS acima, SUM(y.pct < 0) AS abaixo, SUM(y.pct = 0) AS iguais,
                                    SUM(y.total_diverge) AS total_diverge $de$comparaveis")[0];

        $motivos = [];

        foreach ($consulta("SELECT y.motivo, COUNT(*) AS n $de" . ($where === '' ? ' WHERE' : ' AND') . ' y.motivo IS NOT NULL GROUP BY y.motivo ORDER BY n DESC') as $r) {
            $motivos[$r['motivo']] = (int) $r['n'];
        }

        $semTabela = $aba === 'venda_faturamento' ? [] : $consulta(
            "SELECT y.competencia, COUNT(*) AS itens $de" . ($where === '' ? ' WHERE' : ' AND') . " y.motivo = 'sem_tabela' GROUP BY y.competencia ORDER BY y.competencia DESC"
        );

        $quebra = static fn (string $chave, string $nome, int $limite) => $consulta(
            "SELECT $chave AS chave, $nome AS nome, $somas $de$comparaveis GROUP BY $chave, $nome ORDER BY SUM(y.valor_ref) DESC LIMIT $limite"
        );

        $ordem = match ($f['ordem'] ?? '') {
            'desconto' => 'y.motivo IS NOT NULL, y.pct ASC, y.id',
            'acrescimo' => 'y.motivo IS NOT NULL, y.pct DESC, y.id',
            'valor' => 'y.valor DESC, y.id',
            default => 'y.data_ref DESC, y.documento DESC, y.id',
        };
        $resultado = $f['resultado'] ?? '';
        $filtroResultado = match (true) {
            $resultado === 'comparados' => ' AND y.motivo IS NULL',
            $resultado === 'sem' => ' AND y.motivo IS NOT NULL',
            $resultado === 'total_diverge' => ' AND y.total_diverge = 1',
            isset(self::MOTIVOS[$resultado]) => " AND y.motivo = '" . $resultado . "'",
            default => '',
        };
        $deItens = $de . ($filtroResultado !== '' ? ($where === '' ? ' WHERE 1=1' : '') . $filtroResultado : '');

        $total = (int) $consulta("SELECT COUNT(*) AS n $deItens")[0]['n'];
        $inicio = max(0, ($pagina - 1) * $porPagina);
        $itens = $consulta(
            "SELECT y.id, y.documento, y.documento_2, y.situacao, y.data_ref, y.cliente_id, y.cliente_codigo, y.cliente_nome, y.grupo_nome, y.uf,
                    y.produto_id, y.produto_codigo, y.descricao_tecnica, y.unidade, y.familia_nome, y.quantidade, y.competencia, y.coluna,
                    y.modalidade, y.tipo_frete, y.frete, y.tabela_id, y.motivo, y.sem_pis_cofins, y.total_diverge, y.total_uno,
                    ROUND(y.preco, 4) AS preco, ROUND(y.preco_tabela, 4) AS preco_tabela, ROUND(y.preco_ref, 4) AS preco_ref,
                    ROUND(y.valor, 2) AS valor, ROUND(y.valor_ref, 2) AS valor_ref, ROUND(y.valor - y.valor_ref, 2) AS dif, ROUND(y.pct, 2) AS pct
             $deItens ORDER BY $ordem LIMIT $inicio, $porPagina"
        );

        return [
            'resumo' => $resumo,
            'motivos' => $motivos,
            'grupos' => $quebra('COALESCE(y.grupo_id, 0)', "COALESCE(y.grupo_nome, 'Sem grupo econômico')", 30),
            'familias' => $quebra('COALESCE(y.familia_id, 0)', "COALESCE(y.familia_nome, 'Sem família')", 30),
            'clientes' => $quebra('y.cliente_id', "CONCAT(y.cliente_codigo, ' · ', y.cliente_nome)", 15),
            'sem_tabela' => $semTabela,
            'itens' => $itens,
            'total' => $total,
        ];
    }

    // --- sincronizacao (aliquota das notas e pendencias) --------------------

    /**
     * Recalcula a aliquota herdada das notas e abre/fecha as pendencias de
     * preco. Rodado depois de cada importacao (vendas, notas, tabela).
     * @return array{abertas:int, resolvidas:int}
     */
    public static function sincronizar(?int $importacaoId, ?int $usuarioId): array
    {
        self::aliquotasDasNotas();
        $esperadas = [];
        $abertas = 0;
        $pdo = Database::connection();

        // 1) competencia sem tabela: uma pendencia por mes
        foreach (['vendas', 'faturamento'] as $aba) {
            $sql = 'SELECT y.competencia, COUNT(*) AS itens, COUNT(DISTINCT y.documento) AS documentos FROM (' . self::sql($aba) . ") y
                    WHERE y.motivo = 'sem_tabela' GROUP BY y.competencia";

            foreach ($pdo->query($sql)->fetchAll() as $r) {
                $chave = 'competencia:' . $r['competencia'];
                $esperadas['preco_referencia_ausente'][$chave] = true;
                $abertas += (int) Pendencia::abrir('preco_referencia_ausente', $chave,
                    'Não há tabela de preços importada para ' . TabelaPreco::competenciaTexto($r['competencia']) . ': itens de pedidos e notas abertos nesse mês ficam sem comparação de preço até a tabela do mês ser importada.',
                    ['dados' => ['competencia' => $r['competencia']]], $importacaoId);
            }

            // 2) produto sem preco na coluna da tabela do mes
            $sql = 'SELECT y.competencia, y.coluna, y.produto_codigo, MAX(y.produto_id) AS produto_id, MIN(y.documento) AS documento, COUNT(*) AS itens
                    FROM (' . self::sql($aba) . ") y WHERE y.motivo = 'sem_preco' GROUP BY y.competencia, y.coluna, y.produto_codigo";

            foreach ($pdo->query($sql)->fetchAll() as $r) {
                $chave = 'preco:' . $r['competencia'] . ':' . $r['coluna'] . ':' . $r['produto_codigo'];
                $esperadas['preco_referencia_ausente'][$chave] = true;
                $abertas += (int) Pendencia::abrir('preco_referencia_ausente', $chave,
                    'O produto ' . $r['produto_codigo'] . ' não tem preço na coluna ' . TabelaPreco::COLUNAS[$r['coluna']] . ' da tabela de ' . TabelaPreco::competenciaTexto($r['competencia']) . '.',
                    ['documento' => $r['documento'], 'produto_id' => $r['produto_id'], 'produto_codigo' => $r['produto_codigo'], 'dados' => ['competencia' => $r['competencia'], 'coluna' => $r['coluna']]], $importacaoId);
            }

            // 3) EX x ICMS 0% e unidade diferente
            $sql = 'SELECT y.id, y.documento, y.cliente_id, y.produto_id, y.produto_codigo, y.uf, y.aliquota_icms, y.unidade, ti.unidade AS tabela_unidade, y.tabela_id
                    FROM (' . self::sql($aba) . ") y LEFT JOIN tabela_preco_itens ti ON ti.tabela_preco_id = y.tabela_id AND ti.produto_codigo = y.produto_codigo AND ti.coluna = y.coluna
                    WHERE y.motivo IN ('exp', 'unidade')";

            foreach ($pdo->query($sql)->fetchAll() as $r) {
                $doc = ($aba === 'vendas' ? 'Pedido ' : 'Nota ') . $r['documento'];

                if ($r['tabela_unidade'] !== null) {
                    $chave = 'unidade_tabela:' . $r['tabela_id'] . ':' . $r['produto_codigo'];
                    $esperadas['unidade_incompativel'][$chave] = true;
                    $abertas += (int) Pendencia::abrir('unidade_incompativel', $chave,
                        'O produto ' . $r['produto_codigo'] . ' está em ' . $r['unidade'] . ' no cadastro e em ' . $r['tabela_unidade'] . ' na tabela de preços: a comparação não é feita.',
                        ['documento' => $doc, 'produto_id' => $r['produto_id'], 'produto_codigo' => $r['produto_codigo']], $importacaoId);
                    continue;
                }

                $chave = 'exp:' . $aba . ':' . $r['id'];
                $esperadas['dados_inconsistentes'][$chave] = true;
                $abertas += (int) Pendencia::abrir('dados_inconsistentes', $chave,
                    $r['uf'] === 'EX'
                        ? 'Cliente de UF EX com ICMS de ' . Formato::numero((string) $r['aliquota_icms']) . '%' . ': a coluna EXP vale só para ICMS 0%.'
                        : 'ICMS 0% para cliente fora do EX (UF ' . ($r['uf'] !== '' ? $r['uf'] : 'não informada') . '): a coluna EXP vale só para clientes EX.',
                    ['documento' => $doc, 'cliente_id' => $r['cliente_id'], 'produto_id' => $r['produto_id'], 'produto_codigo' => $r['produto_codigo']], $importacaoId);
            }
        }

        // 4) ICMS da nota nao herdado
        $sql = "SELECT ni.id, ni.produto_id, ni.produto_codigo, ni.aliquota_origem, ni.total_sem_ipi, n.numero, n.cliente_id, n.pedido_codigo_uno, n.tabela_precos_informada
                FROM nota_itens ni JOIN notas n ON n.id = ni.nota_id WHERE ni.aliquota_status = 'nao_identificada'";

        foreach ($pdo->query($sql)->fetchAll() as $r) {
            $chave = 'nota_item:' . $r['id'];
            $esperadas['icms_nao_identificado'][$chave] = true;
            $abertas += (int) Pendencia::abrir('icms_nao_identificado', $chave,
                'ICMS da nota ' . $r['numero'] . ' (produto ' . $r['produto_codigo'] . ') não identificado: ' . self::minuscula(self::ORIGEM_ALIQUOTA[$r['aliquota_origem']] ?? 'Motivo não informado') . '.',
                ['documento' => 'Nota ' . $r['numero'], 'cliente_id' => $r['cliente_id'], 'produto_id' => $r['produto_id'], 'produto_codigo' => $r['produto_codigo'], 'valor' => $r['total_sem_ipi'],
                 'dados' => ['pedido' => $r['pedido_codigo_uno'], 'tabela_de_precos_da_nota' => $r['tabela_precos_informada']]], $importacaoId);
        }

        // fecha sozinhas as que deixaram de existir (so as chaves desta rotina)
        $prefixos = ['preco_referencia_ausente' => ['competencia:', 'preco:'], 'unidade_incompativel' => ['unidade_tabela:'], 'dados_inconsistentes' => ['exp:'], 'icms_nao_identificado' => ['nota_item:']];
        $resolvidas = 0;

        foreach ($prefixos as $tipo => $lista) {
            foreach ($lista as $prefixo) {
                $stmt = $pdo->prepare("SELECT chave FROM pendencias WHERE tipo = ? AND chave LIKE ? AND status IN ('pendente', 'em_analise')");
                $stmt->execute([$tipo, $prefixo . '%']);

                foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $chave) {
                    if (!isset($esperadas[$tipo][$chave])) {
                        Pendencia::resolverAutomatico($tipo, (string) $chave, 'Resolvida automaticamente: a referência de preço passou a existir (nova importação ou cadastro).', $usuarioId);
                        $resolvidas++;
                    }
                }
            }
        }

        return ['abertas' => $abertas, 'resolvidas' => $resolvidas];
    }

    private static function minuscula(string $t): string
    {
        return mb_strtolower(mb_substr($t, 0, 1)) . mb_substr($t, 1);
    }

    /** Regra 3: aliquota da nota herdada do pedido e conferida com "Tabela de Precos". */
    private static function aliquotasDasNotas(): void
    {
        $informada = "CAST(NULLIF(REGEXP_SUBSTR(TRIM(n.tabela_precos_informada), '[0-9]+$'), '') AS UNSIGNED)";
        $falha = "CASE WHEN n.pedido_id IS NULL THEN 'sem_pedido'
                       WHEN pa.itens IS NULL THEN 'sem_item_pedido'
                       WHEN pa.identificados < pa.itens THEN 'pedido_sem_icms'
                       WHEN pa.minima <> pa.maxima THEN 'pedido_icms_divergente'
                       WHEN $informada IS NOT NULL AND $informada <> pa.minima THEN 'tabela_divergente'
                  END";

        Database::connection()->exec(
            "UPDATE nota_itens ni
             JOIN notas n ON n.id = ni.nota_id
             LEFT JOIN (SELECT pedido_id, produto_codigo, COUNT(*) AS itens, SUM(aliquota_status = 'identificada') AS identificados,
                               MIN(aliquota_icms) AS minima, MAX(aliquota_icms) AS maxima
                        FROM pedido_itens GROUP BY pedido_id, produto_codigo) pa
                    ON pa.pedido_id = n.pedido_id AND pa.produto_codigo = ni.produto_codigo
             SET ni.aliquota_status = CASE WHEN ($falha) IS NULL THEN 'identificada' ELSE 'nao_identificada' END,
                 ni.aliquota_icms = CASE WHEN ($falha) IS NULL THEN pa.minima END,
                 ni.aliquota_origem = COALESCE($falha, CASE WHEN $informada IS NULL THEN 'pedido' ELSE 'pedido+tabela' END)"
        );
    }
}
