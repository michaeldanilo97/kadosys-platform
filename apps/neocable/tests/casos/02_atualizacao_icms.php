<?php

declare(strict_types=1);

use Neo\Core\ImportadorVendas;

// Atualizacao controlada de pedidos e identificacao do ICMS.

Teste::caso('atualização: pedido alterado não é sobrescrito sem confirmação', function (): void {
    Fx::cliente('900', 'GO');
    Fx::importarVendas(pedidoTresItens());
    $alterado = pedidoTresItens();
    foreach ($alterado as &$l) {
        $l['Situação'] = 'Cancelado';
    }
    unset($l);
    $alterado[1] = Fx::venda(['pedido' => '5001', 'cliente' => '900', 'produto' => 'P2', 'qtd' => '300', 'preco' => '10', 'total' => '3000', 'icms' => '210', 'situacao' => 'Cancelado']);

    [$analise, $t] = Fx::importarVendas($alterado);
    $cmp = ImportadorVendas::comparar($analise);

    Teste::igual(1, $t['nao_aplicados'], 'divergência não aplicada');
    Teste::igual('Faturado (NF)', Fx::um("SELECT situacao FROM pedidos WHERE codigo_uno = '5001'"), 'situação continua a gravada');
    Teste::igual('2000.00', Fx::um("SELECT total_sem_ipi FROM pedido_itens WHERE produto_codigo = 'P2'"), 'item continua o gravado');
    Teste::igual(1, (int) Fx::um("SELECT COUNT(*) FROM pendencias WHERE tipo = 'divergencia_reimportacao'"), 'pendência de divergência aberta');
    Teste::igual(['de' => 'Faturado (NF)', 'para' => 'Cancelado'], $cmp['divergentes']['5001']['cabecalho']['situacao'], 'campo alterado apresentado');
    Teste::igual([1, 1], [count($cmp['divergentes']['5001']['adicionados']), count($cmp['divergentes']['5001']['removidos'])], 'item trocado: 1 incluído, 1 removido');
});

Teste::caso('atualização: com confirmação atualiza o mesmo pedido e guarda o histórico', function (): void {
    Fx::cliente('900', 'GO');
    Fx::importarVendas(pedidoTresItens());
    $id = (int) Fx::um("SELECT id FROM pedidos WHERE codigo_uno = '5001'");
    $alterado = pedidoTresItens();
    foreach ($alterado as &$l) {
        $l['Situação'] = 'Cancelado';
    }
    unset($l);
    $alterado[1] = Fx::venda(['pedido' => '5001', 'cliente' => '900', 'produto' => 'P2', 'qtd' => '300', 'preco' => '10', 'total' => '3000', 'icms' => '210', 'situacao' => 'Cancelado']);

    [, $t] = Fx::importarVendas($alterado, true);

    Teste::igual(1, $t['atualizados'], 'um pedido atualizado');
    Teste::igual(0, $t['novos'], 'nenhum pedido novo');
    Teste::igual(1, (int) Fx::um('SELECT COUNT(*) FROM pedidos'), 'continua um pedido');
    Teste::igual($id, (int) Fx::um("SELECT id FROM pedidos WHERE codigo_uno = '5001'"), 'mesmo registro');
    Teste::igual('Cancelado', Fx::um('SELECT situacao FROM pedidos WHERE id = ?', [$id]), 'situação atualizada');
    Teste::igual(3, (int) Fx::um('SELECT COUNT(*) FROM pedido_itens WHERE pedido_id = ?', [$id]), 'três itens');
    Teste::igual('8000.00', Fx::um('SELECT SUM(total_sem_ipi) FROM pedido_itens WHERE pedido_id = ?', [$id]), 'itens atualizados');
    Teste::verdade((int) Fx::um("SELECT COUNT(*) FROM alteracoes WHERE entidade = 'pedido' AND entidade_id = ?", [$id]) >= 2, 'histórico do cabeçalho e dos itens');
    Teste::igual(['Faturado (NF)', 'Cancelado'], array_values(Fx::todos("SELECT valor_anterior, valor_novo FROM alteracoes WHERE entidade = 'pedido' AND entidade_id = ? AND campo = 'situacao'", [$id])[0] ?? []), 'histórico guarda de/para da situação');

    [, $t2] = Fx::importarVendas($alterado);
    Teste::igual([0, 1], [$t2['novos'], $t2['iguais']], 'nova reimportação: igual');
});

Teste::caso('ICMS: alíquota identificada pelos centavos, com arredondamento', function (): void {
    $casos = [
        ['1000.00', '180.00', 18], ['1000.00', '120.00', 12], ['1000.00', '70.00', 7], ['1000.00', '40.00', 4], ['1000.00', '0.00', 0],
        ['210389.86', '14727.29', 7],   // exemplo da especificacao (14.727,2902)
        ['33.33', '2.33', 7],           // 2,3331 arredondado
        ['33.35', '2.33', 7],           // 2,3345 arredondado para baixo
        ['33.36', '2.34', 7],           // 2,3352 arredondado para cima
        ['902000.00', '108240.00', 12],
    ];

    foreach ($casos as [$total, $icms, $esperada]) {
        [$aliquota, $status] = ImportadorVendas::aliquotaIcms($total, $icms);
        Teste::igual([$esperada, 'identificada'], [$aliquota, $status], "total $total, ICMS $icms");
    }
});

Teste::caso('ICMS: sem segurança não escolhe coluna', function (): void {
    foreach ([['210389.86', '14727.30'], ['1000.00', '100.00'], ['0.10', '0.01'], [null, '1.00'], ['100.00', null]] as [$total, $icms]) {
        [$aliquota, $status, $motivo] = ImportadorVendas::aliquotaIcms($total, $icms);
        Teste::igual([null, 'nao_identificada'], [$aliquota, $status], 'total ' . var_export($total, true) . ', ICMS ' . var_export($icms, true) . " ($motivo)");
    }

    Teste::verdade(str_contains(ImportadorVendas::aliquotaIcms('0.10', '0.01')[2], 'mais de uma'), 'ambígua explicada');
});

Teste::caso('ICMS: item não identificado vai para a central de pendências com os valores', function (): void {
    Fx::cliente('900', 'GO');
    Fx::importarVendas([Fx::venda(['pedido' => '6001', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '10', 'total' => '1000', 'icms' => '100'])]);

    Teste::igual('nao_identificada', Fx::um('SELECT aliquota_status FROM pedido_itens'), 'status no item');
    Teste::igual(null, Fx::um('SELECT aliquota_icms FROM pedido_itens'), 'sem alíquota');
    $p = Fx::todos("SELECT * FROM pendencias WHERE tipo = 'icms_nao_identificado'");
    Teste::igual(1, count($p), 'uma pendência');
    Teste::igual('6001', $p[0]['documento'], 'documento');
    Teste::igual('P1', $p[0]['produto_codigo'], 'produto');
    Teste::igual('1000.00', $p[0]['valor'], 'valor envolvido');
    Teste::verdade($p[0]['cliente_id'] !== null, 'cliente');
    Teste::verdade(str_contains($p[0]['descricao'], '1000') && str_contains($p[0]['descricao'], '100'), 'valores usados no cálculo na descrição');
});
