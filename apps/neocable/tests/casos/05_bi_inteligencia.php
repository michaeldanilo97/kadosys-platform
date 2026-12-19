<?php

declare(strict_types=1);

use Neo\Models\Indicadores;
use Neo\Models\Inteligencia;
use Neo\Models\ResumoGerencial;

// BI comercial e Inteligencia Comercial sobre numeros conhecidos.

/**
 * Cliente 900 (GO): P1 (MT) e P2 (KG).
 *  - 03/2025: P1 1.000 m R$ 20.000 · P2 100 kg R$ 5.000
 *  - 03/2026: P1   600 m R$ 13.200 · P2 100 kg R$ 5.000
 *  - 03/2026: cotacao perdida (nao conta) P1 5.000 m
 */
function baseBi(): void
{
    $fam = Fx::familia('MULTIPLEXADO', 'FINO');
    Fx::produto('P1', 'MT', $fam);
    Fx::produto('P2', 'KG', Fx::familia('NU', 'CA'));
    Fx::cliente('900', 'GO');
    Fx::importarVendas([
        Fx::venda(['pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '1000', 'preco' => '20', 'total' => '20000', 'icms' => '1400', 'abertura' => '10/03/2025 09:00']),
        Fx::venda(['pedido' => '1', 'cliente' => '900', 'produto' => 'P2', 'qtd' => '100', 'preco' => '50', 'total' => '5000', 'icms' => '350', 'abertura' => '10/03/2025 09:00']),
        null,
        Fx::venda(['pedido' => '2', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '600', 'preco' => '22', 'total' => '13200', 'icms' => '924', 'abertura' => '10/03/2026 09:00']),
        Fx::venda(['pedido' => '2', 'cliente' => '900', 'produto' => 'P2', 'qtd' => '100', 'preco' => '50', 'total' => '5000', 'icms' => '350', 'abertura' => '10/03/2026 09:00']),
        null,
        Fx::venda(['pedido' => '3', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '5000', 'preco' => '20', 'total' => '100000', 'icms' => '7000', 'abertura' => '11/03/2026 09:00', 'situacao' => 'Cotação Perdida']),
    ]);
}

function marcarSoFaturado(): void
{
    Neo\Core\Database::connection()->exec("UPDATE regras_indicadores SET conta_nos_indicadores = (valor = 'Faturado (NF)')");
}

Teste::caso('BI: nada conta até o gestor marcar as regras dos indicadores', function (): void {
    baseBi();
    Teste::igual(null, Indicadores::totais('vendas', [])['valor'], 'sem regra marcada: zero');
    Teste::igual(false, Indicadores::temRegra('vendas'), 'sem regra');

    marcarSoFaturado();
    Teste::igual('43200.00', Indicadores::totais('vendas', [])['valor'], 'só "Faturado (NF)" conta (cotação perdida fora)');
});

Teste::caso('BI: totais, MT e KG separados, região e período', function (): void {
    baseBi();
    marcarSoFaturado();
    $t = Indicadores::totais('vendas', ['de' => '2026-01-01', 'ate' => '2026-12-31']);

    Teste::igual(['18200.00', 1, '600.000', '100.000', 1, '18200.00'], [$t['valor'], $t['docs'], $t['mt'], $t['kg'], $t['clientes'], $t['ticket']], 'valor, pedidos, m, kg, clientes, ticket');
    Teste::igual(['Centro-Oeste'], array_column(Indicadores::ranking('vendas', 'regiao', []), 'nome'), 'GO = Centro-Oeste');
    Teste::igual(['2025-03', '2026-03'], array_keys(Indicadores::mensal('vendas', [])), 'série mensal');
    $fam = Indicadores::ranking('vendas', 'familia', ['de' => '2026-01-01', 'ate' => '2026-12-31']);
    Teste::igual(['72.53', '27.47'], array_column($fam, 'participacao'), 'participação por família (13.200 e 5.000 de 18.200)');
});

Teste::caso('BI: períodos equivalentes e comparativo de consumo', function (): void {
    baseBi();
    marcarSoFaturado();
    $p = Indicadores::periodos('2026-03-31');

    Teste::igual([['2026-01-01', '2026-03-31'], ['2025-01-01', '2025-03-31']], [$p['ano']['atual'], $p['ano']['anterior']], 'acumulado do ano');
    Teste::igual([['2026-03-01', '2026-03-31'], ['2025-03-01', '2025-03-31']], [$p['mes']['atual'], $p['mes']['anterior']], 'mês');
    Teste::igual([['2025-04-01', '2026-03-31'], ['2024-04-01', '2025-03-31']], [$p['12m']['atual'], $p['12m']['anterior']], '12 meses');

    $c = Indicadores::comparativo('vendas', ['clientes' => [(int) Fx::um("SELECT id FROM clientes WHERE codigo_uno = '900'")]], $p['ano']);
    $porUnidade = array_column($c['familias'], null, 'unidade');
    Teste::igual(['1000.000', '600.000', '-400.000', '-40.00'], [$porUnidade['MT']['anterior'], $porUnidade['MT']['atual'], $porUnidade['MT']['dif'], $porUnidade['MT']['pct']], 'MT: -40%');
    Teste::igual(['100.000', '100.000', '0.00'], [$porUnidade['KG']['anterior'], $porUnidade['KG']['atual'], $porUnidade['KG']['pct']], 'KG estável');
});

Teste::caso('Inteligência: queda relevante, texto com período e sem causas, critérios do gestor', function (): void {
    baseBi();
    marcarSoFaturado();
    $p = Indicadores::periodos('2026-03-31')['ano'];
    $cfg = Inteligencia::config();
    $q = Inteligencia::consumo('vendas', 'cliente', 'queda', [], $p, $cfg);

    Teste::igual(1, $q['total'], 'uma queda (P1 -40%; P2 estável)');
    $l = $q['linhas'][0];
    Teste::igual(['MT', '1000.000', '600.000', '-40.00', '20000.00'], [$l['unidade'], $l['anterior'], $l['atual'], $l['pct'], $l['valor_anterior']], 'linha da queda');
    Teste::igual([['produto' => 'P1', 'dif' => '-400.000']], $l['produtos'], 'produto da queda');

    $texto = ResumoGerencial::queda('cliente', $l);
    Teste::verdade(str_contains($texto, 'redução de 40,00%') && str_contains($texto, '1.000 m') && str_contains($texto, '600 m') && str_contains($texto, 'P1 (-400 m)'), 'texto: ' . $texto);
    foreach (['mercado', 'concorr', 'demanda', 'porque', 'devido'] as $proibida) {
        Teste::verdade(!str_contains(mb_strtolower($texto), $proibida), 'texto sem causa inventada ("' . $proibida . '")');
    }

    // criterio mais alto: a queda de 40% sai
    Inteligencia::salvarConfig(['variacao_minima' => '50.00'], Fx::$gestor);
    Teste::igual(0, Inteligencia::consumo('vendas', 'cliente', 'queda', [], $p, Inteligencia::config())['total'], 'variação mínima 50%: nenhuma queda');
    // valor minimo acima do anterior: sai
    Inteligencia::salvarConfig(['variacao_minima' => '20.00', 'valor_minimo' => '20000.01'], Fx::$gestor);
    Teste::igual(0, Inteligencia::consumo('vendas', 'cliente', 'queda', [], $p, Inteligencia::config())['total'], 'valor mínimo acima de R$ 20.000: nenhuma queda');
});

Teste::caso('Inteligência: preço médio ponderado e participação', function (): void {
    baseBi();
    marcarSoFaturado();
    $p = Indicadores::periodos('2026-03-31')['ano'];
    $cfg = ['variacao_minima' => '5.00', 'valor_minimo' => '1000.00', 'variacao_preco' => '5.00'];
    $precos = array_column(Inteligencia::precos('vendas', [], $p, $cfg)['linhas'], null, 'produto');

    Teste::igual(['20.0000', '22.0000', '10.00'], [$precos['P1']['preco_anterior'], $precos['P1']['preco_atual'], $precos['P1']['pct']], 'P1: R$ 20 -> R$ 22 (+10%)');
    Teste::verdade(!isset($precos['P2']), 'P2 sem variação não aparece');

    $part = array_column(Inteligencia::participacao('vendas', [], $p, $cfg)['linhas'], null, 'produto');
    // P2: 5.000/25.000 = 20% -> 5.000/18.200 = 27,47%
    Teste::igual(['20.0000', '27.4725', '7.4725', '37.36'], [$part['P2']['part_anterior'], $part['P2']['part_atual'], $part['P2']['pontos'], $part['P2']['crescimento']], 'P2 ganhou participação');
});

Teste::caso('BI: pedidos x faturamento', function (): void {
    baseBi();
    Fx::importarNotas([Fx::nota(['nota' => '8001', 'pedido' => '2', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '300', 'preco' => '22', 'total' => '6600', 'faturamento' => '20/03/2026'])]);
    Fx::contarTudo();
    marcarSoFaturado();
    Neo\Core\Database::connection()->exec("UPDATE regras_indicadores SET conta_nos_indicadores = 1 WHERE tipo = 'nop'");
    $r = Indicadores::pedidosFaturados(['de' => '2026-01-01', 'ate' => '2026-12-31'])['resumo'];

    Teste::igual(['1', '18200.00', '6600.00', '11600.00', '36.26'], [(string) $r['pedidos'], $r['pedido'], $r['faturado'], $r['saldo'], $r['percentual']], 'pedido, faturado, saldo, %');
    Teste::igual('6600.00', Indicadores::totais('faturamento', [])['valor'], 'faturamento pelas notas');
});

Teste::caso('BI: regras dos indicadores recuperadas dos pedidos e notas gravados', function (): void {
    baseBi();
    Fx::importarNotas([Fx::nota(['nota' => '501', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '10', 'preco' => '20', 'total' => '200', 'nop' => '6.101 VENDA'])]);
    Neo\Core\Database::connection()->exec('DELETE FROM regras_indicadores');
    Teste::igual(false, Indicadores::temRegra('vendas'), 'sem regras gravadas');
    Teste::igual([true, true], [Indicadores::temDocumentos('vendas'), Indicadores::temDocumentos('faturamento')], 'há documentos');

    $r = Neo\Models\RegraIndicador::todas();
    Teste::igual(['Cotação Perdida', 'Faturado (NF)'], array_column($r['situacao_pedido'], 'valor'), 'situações voltam (sem contar)');
    Teste::igual(['6.101 VENDA'], array_column($r['nop'], 'valor'), 'NOP volta');
    Teste::igual([0, 0], array_map('intval', array_column($r['situacao_pedido'], 'conta_nos_indicadores')), 'entram sem contar');
    Neo\Models\RegraIndicador::todas();
    Teste::igual(3, (int) Fx::um('SELECT COUNT(*) FROM regras_indicadores'), 'sem duplicar');
});
