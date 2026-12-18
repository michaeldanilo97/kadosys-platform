<?php

declare(strict_types=1);

use Neo\Models\AnalisePrecos;

// Tabelas de precos (historico) e as tres comparacoes de preco.

/** Produto P1 (MT) com tabela de 03/2026: 18% 12,00 · 12% 11,00 · 7% 10,00 · 4% 9,00 · EXP 8,00. */
function tabelaMarco(): void
{
    Fx::produto('P1', 'MT', Fx::familia('MULTIPLEXADO', 'FINO'));
    Fx::importarTabela([Fx::precoTabela('P1', 'MT', ['18' => '12,00', '12' => '11,00', '7' => '10,00', '4' => '9,00', 'EXP' => '8,00'])], '2026-03');
}

/** Itens da analise de uma aba, por documento. */
function itensPreco(string $aba): array
{
    AnalisePrecos::sincronizar(null, Fx::$gestor);

    return array_column(AnalisePrecos::analisar($aba, [], 1, 100)['itens'], null, 'documento');
}

Teste::caso('tabelas: histórico por competência preservado; mesmo arquivo na mesma competência é recusado', function (): void {
    tabelaMarco();
    $linhas = [Fx::precoTabela('P1', 'MT', ['18' => '13,00', '12' => '12,00', '7' => '11,00', '4' => '10,00'])];
    Fx::importarTabela($linhas, '2026-04', 'abril.csv');

    Teste::igual(2, (int) Fx::um('SELECT COUNT(*) FROM tabelas_preco'), 'duas tabelas');
    Teste::igual('10.0000', Fx::um("SELECT ROUND(i.preco, 4) FROM tabela_preco_itens i JOIN tabelas_preco t ON t.id = i.tabela_preco_id WHERE t.competencia = '2026-03' AND i.coluna = '7'"), 'março preservado');
    Teste::igual('11.0000', Fx::um("SELECT ROUND(i.preco, 4) FROM tabela_preco_itens i JOIN tabelas_preco t ON t.id = i.tabela_preco_id WHERE t.competencia = '2026-04' AND i.coluna = '7'"), 'abril gravado');

    $arquivo = Fx::csv(Fx::CABECALHO_TABELA, $linhas, 'abril.csv');
    $analise = Neo\Core\ImportadorTabelaPrecos::analisar($arquivo, 'abril.csv', '2026-04');
    Teste::lanca(static fn () => Neo\Core\ImportadorTabelaPrecos::aplicar($analise, null, Fx::$gestor, '127.0.0.1'), 'já foi importado', 'mesmo arquivo, mesma competência');
    Teste::igual(2, (int) Fx::um('SELECT COUNT(*) FROM tabelas_preco'), 'continua com duas tabelas');
});

Teste::caso('preços: alíquota escolhe a coluna e o frete do cliente entra só no CIF', function (): void {
    tabelaMarco();
    Fx::cliente('900', 'GO', null, '5');
    Fx::importarVendas([
        // 7% -> coluna 7 (10,00); CIF + 5% = 10,50; praticado 11,00 -> +4,76%
        Fx::venda(['pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '11', 'total' => '1100', 'icms' => '77', 'frete' => 'CIF (PAGO)']),
        // 12% -> coluna 12 (11,00); FOB sem frete; praticado 9,90 -> -10,00%
        Fx::venda(['pedido' => '2', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '9.9', 'total' => '990', 'icms' => '118.8', 'frete' => 'FOB']),
        // 18% -> coluna 18 (12,00) + 5% = 12,60; praticado 12,60 -> 0%
        Fx::venda(['pedido' => '3', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '10', 'preco' => '12.6', 'total' => '126', 'icms' => '22.68']),
    ]);
    Fx::contarTudo();
    $itens = itensPreco('vendas');

    Teste::igual(['7', '10.0000', '10.5000', '4.76'], [$itens['1']['coluna'], $itens['1']['preco_tabela'], $itens['1']['preco_ref'], $itens['1']['pct']], 'pedido 1 (7%, CIF)');
    Teste::igual(['12', '11.0000', '11.0000', '-10.00'], [$itens['2']['coluna'], $itens['2']['preco_tabela'], $itens['2']['preco_ref'], $itens['2']['pct']], 'pedido 2 (12%, FOB)');
    Teste::igual(['18', '12.6000', '0.00'], [$itens['3']['coluna'], $itens['3']['preco_ref'], $itens['3']['pct']], 'pedido 3 (18%, CIF)');
});

Teste::caso('preços: cliente EX com ICMS 0% usa a coluna EXP; sem tabela da competência não compara', function (): void {
    tabelaMarco();
    Fx::cliente('950', 'EX', null, '0');
    Fx::cliente('900', 'GO', null, '0');
    Fx::importarVendas([
        Fx::venda(['pedido' => '1', 'cliente' => '950', 'uf' => 'EX', 'produto' => 'P1', 'qtd' => '100', 'preco' => '8', 'total' => '800', 'icms' => '0']),
        Fx::venda(['pedido' => '2', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '10', 'total' => '1000', 'icms' => '70', 'abertura' => '10/05/2026 09:00']),
        Fx::venda(['pedido' => '3', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '10', 'total' => '1000', 'icms' => '100']),
    ]);
    Fx::contarTudo();
    $itens = itensPreco('vendas');

    Teste::igual(['EXP', '8.0000', '0.00'], [$itens['1']['coluna'], $itens['1']['preco_ref'], $itens['1']['pct']], 'EX: coluna EXP');
    Teste::igual('sem_tabela', $itens['2']['motivo'], 'maio sem tabela importada');
    Teste::igual(null, $itens['2']['preco_ref'], 'sem referência inventada');
    Teste::igual('icms', $itens['3']['motivo'], 'ICMS não identificado não compara');
    Teste::igual(null, $itens['3']['coluna'], 'nenhuma coluna escolhida');
});

Teste::caso('preços: a última versão da competência é a usada', function (): void {
    tabelaMarco();
    Fx::importarTabela([Fx::precoTabela('P1', 'MT', ['7' => '10,20'])], '2026-03', 'marco-v2.csv');
    Fx::cliente('900', 'GO', null, '0');
    Fx::importarVendas([Fx::venda(['pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '10.2', 'total' => '1020', 'icms' => '71.4'])]);
    Fx::contarTudo();

    Teste::igual('10.2000', itensPreco('vendas')['1']['preco_ref'], 'versão 2 de março');
});

Teste::caso('preços: nota herda a alíquota do pedido e compara com o faturado', function (): void {
    tabelaMarco();
    Fx::cliente('900', 'GO', null, '5');
    Fx::importarVendas([Fx::venda(['pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '10.5', 'total' => '1050', 'icms' => '73.5'])]);
    Fx::importarNotas([Fx::nota(['nota' => '7001', 'pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '11', 'total' => '1100', 'tabela' => 'TAB CABOS 7'])]);
    Fx::contarTudo();
    $fat = itensPreco('faturamento');
    $vf = itensPreco('venda_faturamento');

    Teste::igual('7.00', Fx::um('SELECT aliquota_icms FROM nota_itens'), 'alíquota herdada do item do pedido');
    Teste::igual(['7', '10.5000', '4.76'], [$fat['7001']['coluna'], $fat['7001']['preco_ref'], $fat['7001']['pct']], 'tabela x faturamento');
    Teste::igual(['10.5000', '4.76'], [$vf['7001']['preco_ref'], $vf['7001']['pct']], 'venda x faturamento (pedido 10,50, nota 11,00)');
});

Teste::caso('preços: "Tabela de Preços" da nota diferente do ICMS do pedido vira pendência', function (): void {
    tabelaMarco();
    Fx::cliente('900', 'GO', null, '0');
    Fx::importarVendas([Fx::venda(['pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '10', 'total' => '1000', 'icms' => '70'])]);
    Fx::importarNotas([Fx::nota(['nota' => '7001', 'pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '10', 'total' => '1000', 'tabela' => 'TAB CABOS 12'])]);
    Fx::contarTudo();
    $fat = itensPreco('faturamento');

    Teste::verdade($fat['7001']['motivo'] !== null, 'não compara com coluna escolhida por aproximação');
    Teste::igual('tabela_divergente', Fx::um('SELECT aliquota_origem FROM nota_itens'), 'motivo: tabela da nota diverge do pedido');
    Teste::igual(1, (int) Fx::um("SELECT COUNT(*) FROM pendencias WHERE tipo = 'icms_nao_identificado' AND status = 'pendente' AND documento = 'Nota 7001'"), 'pendência aberta para a nota');
});

Teste::caso('preços: nota "S PCI"/"S PC" tira 9,25% de PIS/COFINS da tabela; "S IPI" não muda', function (): void {
    tabelaMarco();
    Fx::cliente('900', 'GO', null, '5');
    Fx::importarVendas([Fx::venda(['pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '10.5', 'total' => '1050', 'icms' => '73.5'])]);
    $nota = static fn (string $numero, string $nop): array => Fx::nota(['nota' => $numero, 'pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '9.5', 'total' => '950', 'tabela' => 'TAB CABOS 7', 'nop' => $nop]);
    Fx::importarNotas([$nota('7001', '6.101'), $nota('7002', '6.101 S PCI'), $nota('7003', '6.401 S PC'), $nota('7004', '6.101 S IPI')]);
    Fx::contarTudo();
    $fat = itensPreco('faturamento');
    $vf = itensPreco('venda_faturamento');

    // tabela 7% = 10,00; CIF +5% = 10,50; sem PIS/COFINS: 10,50 x 0,9075 = 9,52875
    Teste::igual(['10.5000', '-9.52'], [$fat['7001']['preco_ref'], $fat['7001']['pct']], 'NOP normal: tabela + frete');
    Teste::igual(['9.5288', '-0.30', 1], [$fat['7002']['preco_ref'], $fat['7002']['pct'], (int) $fat['7002']['sem_pis_cofins']], 'S PCI: referência sem 9,25%');
    Teste::igual(['9.5288', 1], [$fat['7003']['preco_ref'], (int) $fat['7003']['sem_pis_cofins']], 'S PC: mesma regra');
    Teste::igual(['10.5000', 0], [$fat['7004']['preco_ref'], (int) $fat['7004']['sem_pis_cofins']], 'S IPI: tabela já é sem IPI');
    Teste::igual('10.5000', $vf['7002']['preco_ref'], 'venda x faturamento não muda (pedido e nota já sem PIS/COFINS)');
    Teste::igual('950.00', AnalisePrecos::analisar('faturamento', ['q' => '7002'], 1, 10)['resumo']['valor'], 'totais usam a mesma referência');
});

Teste::caso('preços: pedido com PIS e COFINS zerados tira 9,25% da tabela; com valor ou vazio não', function (): void {
    tabelaMarco();
    Fx::cliente('900', 'GO', null, '5');
    $pedido = static fn (string $numero, string $pis, string $cofins): array => Fx::venda(['pedido' => $numero, 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '9.5', 'total' => '950', 'icms' => '66.5', 'pis' => $pis, 'cofins' => $cofins]);
    Fx::importarVendas([$pedido('1', '0,00', '0,00'), $pedido('2', '15,68', '72,20'), $pedido('3', '0,00', '72,20'), $pedido('4', '', '')]);
    Fx::contarTudo();
    $v = itensPreco('vendas');

    Teste::igual(['9.5288', '-0.30', 1], [$v['1']['preco_ref'], $v['1']['pct'], (int) $v['1']['sem_pis_cofins']], 'PIS e COFINS zerados: referência sem 9,25%');
    Teste::igual(['10.5000', 0], [$v['2']['preco_ref'], (int) $v['2']['sem_pis_cofins']], 'com PIS/COFINS: tabela cheia');
    Teste::igual(['10.5000', 0], [$v['3']['preco_ref'], (int) $v['3']['sem_pis_cofins']], 'só o PIS zerado: tabela cheia');
    Teste::igual(['10.5000', 0], [$v['4']['preco_ref'], (int) ($v['4']['sem_pis_cofins'] ?? 0)], 'não informado: tabela cheia');
});
