<?php

declare(strict_types=1);

use Neo\Models\Meta;

// Metas de vendas e faturamento por grupo economico e por familia: valores exatos.

function metaCenario(): array
{
    $fa = Fx::familia('MULTIPLEXADO', 'FINO');
    $fb = Fx::familia('NU', 'CA');
    Fx::produto('P1', 'MT', $fa);
    Fx::produto('P2', 'KG', $fb);
    $g = Fx::grupo('Grupo Norte');
    Fx::cliente('900', 'GO', $g, '0');
    Fx::cliente('901', 'SP', null, '0');
    Fx::importarVendas([
        Fx::venda(['pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '1000', 'preco' => '9', 'total' => '9000', 'icms' => '630', 'abertura' => '10/03/2026 09:00']),
        Fx::venda(['pedido' => '2', 'cliente' => '901', 'uf' => 'SP', 'produto' => 'P2', 'qtd' => '100', 'preco' => '25', 'total' => '2500', 'icms' => '175', 'abertura' => '15/03/2026 09:00']),
        Fx::venda(['pedido' => '3', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '10.01', 'total' => '1001', 'icms' => '70.07', 'abertura' => '10/02/2026 09:00']),
    ]);
    Fx::contarTudo();

    return [$fa, $fb, $g];
}

Teste::caso('metas: meta x realizado exato por família, no mês e acumulado', function (): void {
    [$fa, $fb] = metaCenario();
    Meta::salvar('vendas', 'familia', '2026-03', [$fa => '10.000,00', $fb => '3.000,01'], Fx::$gestor);
    Meta::salvar('vendas', 'familia', '2026-02', [$fa => '1.000,00'], Fx::$gestor);

    $mes = Meta::acompanhamento('vendas', 'familia', '2026-03', false);
    $porId = array_column($mes['linhas'], null, 'id');
    Teste::igual('9000.00', $porId[$fa]['realizado'], 'realizado da família A em março');
    Teste::igual('90.00', $porId[$fa]['pct'], '9.000 de 10.000');
    Teste::igual('1000.00', $porId[$fa]['falta'], 'falta exata');
    Teste::igual('83.33', $porId[$fb]['pct'], '2.500 de 3.000,01 (arredondado em 2 casas)');
    Teste::igual('500.01', $porId[$fb]['falta'], 'falta exata da B');
    Teste::igual('13000.01', $mes['total']['meta'], 'soma das metas');
    Teste::igual('11500.00', $mes['total']['realizado'], 'soma do realizado');
    Teste::igual('2026-03-01', $mes['de'], 'período do mês');

    $ano = Meta::acompanhamento('vendas', 'familia', '2026-03', true);
    $porId = array_column($ano['linhas'], null, 'id');
    Teste::igual('11000.00', $porId[$fa]['meta'], 'acumulado: fevereiro + março');
    Teste::igual(2, $porId[$fa]['meses'], 'meses com meta');
    Teste::igual('10001.00', $porId[$fa]['realizado'], 'acumulado: 1.001 + 9.000');
    Teste::verdade($porId[$fa]['batida'] === false && $porId[$fa]['diferenca'] === '-999.00', 'diferença negativa exata');
});

Teste::caso('metas: por grupo econômico, separado da família, e o que vendeu sem meta', function (): void {
    [$fa, , $g] = metaCenario();
    Meta::salvar('vendas', 'grupo', '2026-03', [$g => '8000'], Fx::$gestor);
    $r = Meta::acompanhamento('vendas', 'grupo', '2026-03', false);
    Teste::igual(1, count($r['linhas']), 'só o grupo com meta');
    Teste::igual('9000.00', $r['linhas'][0]['realizado'], 'grupo realizado');
    Teste::verdade($r['linhas'][0]['batida'] && $r['linhas'][0]['diferenca'] === '1000.00', 'meta batida, superou 1.000');
    Teste::igual([], Meta::acompanhamento('vendas', 'familia', '2026-03', false)['linhas'], 'família continua sem meta');
    Teste::igual(1, count($r['sem_meta']), 'cliente sem grupo aparece como vendido sem meta');
    Teste::igual('2500.00', $r['sem_meta'][0]['valor'], 'valor sem meta exato');
    Teste::igual('11500.00', (string) $r['realizado_base'], 'total da base no mês');
    Teste::igual([], Meta::acompanhamento('faturamento', 'grupo', '2026-03', false)['linhas'], 'faturamento tem metas próprias');
});

Teste::caso('metas: salvar valida, apaga com vazio e copia sem sobrescrever', function (): void {
    [$fa, $fb] = metaCenario();
    Teste::lanca(static fn () => Meta::salvar('vendas', 'familia', '2026-03', [$fa => 'abc'], Fx::$gestor), 'FINO', 'valor inválido nomeia a família');
    $n = Meta::salvar('vendas', 'familia', '2026-03', [$fa => '1.234,56', $fb => '', 99999 => '5'], Fx::$gestor);
    Teste::igual(['gravadas' => 1, 'removidas' => 0], $n, 'alvo inexistente ignorado');
    Teste::igual('1234.56', Fx::um('SELECT valor FROM metas WHERE alvo_id = ?', [$fa]), 'gravado em DECIMAL');
    Meta::salvar('vendas', 'familia', '2026-04', [$fb => '50'], Fx::$gestor);
    Teste::igual(1, Meta::copiar('vendas', 'familia', '2026-03', '2026-04', Fx::$gestor), 'copia só o que falta');
    Teste::igual('50.00', Fx::um("SELECT valor FROM metas WHERE alvo_id = ? AND competencia = '2026-04'", [$fb]), 'não sobrescreve');
    $n = Meta::salvar('vendas', 'familia', '2026-03', [$fa => ''], Fx::$gestor);
    Teste::igual(1, $n['removidas'], 'vazio remove a meta');
    Teste::verdade(Meta::competenciaValida('2026-12') && !Meta::competenciaValida('2026-13'), 'competência validada');
});
