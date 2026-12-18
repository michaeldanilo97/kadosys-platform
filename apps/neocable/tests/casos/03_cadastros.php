<?php

declare(strict_types=1);

use Neo\Models\Cliente;
use Neo\Models\Indicadores;
use Neo\Models\Produto;

// Clientes sem cadastro ou sem grupo, produtos ausentes e grupo economico
// vigente na data do documento.

Teste::caso('clientes: cliente fora do cadastro vira provisório com pendência', function (): void {
    [, $t] = Fx::importarVendas(pedidoTresItens());

    $c = Fx::todos("SELECT * FROM clientes WHERE codigo_uno = '900'");
    Teste::igual(1, count($c), 'cliente criado');
    Teste::igual('provisorio', $c[0]['cadastro_status'], 'provisório');
    Teste::igual(null, $c[0]['grupo_economico_id'], 'sem grupo');
    Teste::igual((int) $c[0]['id'], (int) Fx::um('SELECT cliente_id FROM pedidos'), 'pedido ligado ao cliente');
    Teste::igual(1, (int) Fx::um("SELECT COUNT(*) FROM pendencias WHERE tipo = 'cliente_nao_cadastrado'"), 'pendência aberta');

    Fx::importarVendas(pedidoTresItens(), false, 'outro.csv');
    Teste::igual(1, (int) Fx::um("SELECT COUNT(*) FROM clientes WHERE codigo_uno = '900'"), 'não cria de novo');
    Teste::igual(1, (int) Fx::um("SELECT COUNT(*) FROM pendencias WHERE tipo = 'cliente_nao_cadastrado'"), 'não duplica a pendência');
});

Teste::caso('clientes: sem grupo econômico aparecem como "Sem grupo" no BI', function (): void {
    $g = Fx::grupo('Grupo A');
    Fx::cliente('900', 'GO', $g);
    Fx::cliente('901', 'MG');
    Fx::importarVendas([
        Fx::venda(['pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '10', 'preco' => '10', 'total' => '100', 'icms' => '7']),
        Fx::venda(['pedido' => '2', 'cliente' => '901', 'uf' => 'MG', 'produto' => 'P1', 'qtd' => '20', 'preco' => '10', 'total' => '200', 'icms' => '14']),
    ]);
    Fx::contarTudo();

    $grupos = array_column(Indicadores::ranking('vendas', 'grupo', ['de' => '2026-01-01', 'ate' => '2026-12-31']), 'valor', 'nome');
    Teste::igual(['Sem grupo econômico' => '200.00', 'Grupo A' => '100.00'], $grupos, 'ranking por grupo');
    Teste::igual('200.00', Indicadores::totais('vendas', ['grupo' => 'sem'])['valor'], 'filtro "sem grupo"');
});

Teste::caso('produtos: item de produto ausente é gravado, gera uma pendência e é ligado depois', function (): void {
    Fx::cliente('900', 'GO');
    [, $t] = Fx::importarVendas(pedidoTresItens());

    Teste::igual(3, $t['itens'], 'itens gravados mesmo sem cadastro');
    Teste::igual(3, (int) Fx::um('SELECT COUNT(*) FROM pedido_itens WHERE produto_id IS NULL'), 'sem produto ligado');
    Teste::igual(['P1', 'P2'], array_column(Fx::todos("SELECT produto_codigo FROM pendencias WHERE tipo = 'produto_nao_localizado' ORDER BY produto_codigo"), 'produto_codigo'), 'uma pendência por produto');

    $fam = Fx::familia('MULTIPLEXADO', 'FINO');
    $id = Produto::criar(['codigo_uno' => 'P1', 'descricao_tecnica' => 'Cabo', 'descricao_comercial' => null, 'unidade' => 'MT', 'tabela_preco_grupo' => null,
        'secao' => 'AL', 'familia_id' => $fam, 'ativo' => 1], 'manual', Fx::$gestor);

    Teste::igual(2, (int) Fx::um('SELECT COUNT(*) FROM pedido_itens WHERE produto_id = ?', [$id]), 'itens de P1 ligados ao cadastrar');
    Teste::igual('resolvido', Fx::um("SELECT status FROM pendencias WHERE tipo = 'produto_nao_localizado' AND produto_codigo = 'P1'"), 'pendência de P1 resolvida');
    Teste::igual('pendente', Fx::um("SELECT status FROM pendencias WHERE tipo = 'produto_nao_localizado' AND produto_codigo = 'P2'"), 'P2 continua pendente');
});

Teste::caso('produtos: item sem cadastro entra no valor, mas não no volume', function (): void {
    Fx::cliente('900', 'GO');
    Fx::produto('P1', 'MT', null);
    Fx::importarVendas(pedidoTresItens());
    Fx::contarTudo();
    $t = Indicadores::totais('vendas', []);

    Teste::igual('7000.00', $t['valor'], 'valor de todos os itens');
    Teste::igual('2000.000', $t['mt'], 'metros só do produto cadastrado (2 x 1.000)');
    Teste::igual(null, $t['kg'], 'nenhum quilo');
    Teste::igual(1, $t['sem_unidade'], 'um item sem unidade');
});

Teste::caso('grupo econômico: vale o grupo vigente na data; troca não muda o passado', function (): void {
    $a = Fx::grupo('Grupo A');
    $b = Fx::grupo('Grupo B');
    $cli = Fx::cliente('900', 'GO', $a);
    Fx::importarVendas([Fx::venda(['pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '10', 'preco' => '10', 'total' => '100', 'icms' => '7', 'abertura' => '10/03/2026 09:00'])]);

    Teste::igual($a, (int) Fx::um("SELECT grupo_economico_id FROM pedidos WHERE codigo_uno = '1'"), 'pedido no grupo A');

    $atual = Cliente::find($cli);
    Cliente::atualizar($atual, ['grupo_economico_id' => $b] + $atual, Fx::$gestor);

    Teste::igual($b, (int) Fx::um('SELECT grupo_economico_id FROM clientes WHERE id = ?', [$cli]), 'cliente agora no grupo B');
    Teste::igual($a, (int) Fx::um("SELECT grupo_economico_id FROM pedidos WHERE codigo_uno = '1'"), 'pedido antigo continua no grupo A');
    Teste::igual(2, (int) Fx::um('SELECT COUNT(*) FROM cliente_grupo_historico WHERE cliente_id = ?', [$cli]), 'histórico com os dois períodos');
});

Teste::caso('grupo econômico: cliente associado depois leva os documentos anteriores (primeiro grupo)', function (): void {
    $a = Fx::grupo('Grupo A');
    $cli = Fx::cliente('900', 'GO');
    Fx::importarVendas([Fx::venda(['pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '10', 'preco' => '10', 'total' => '100', 'icms' => '7', 'abertura' => '10/03/2024 09:00'])]);
    Teste::igual(null, Fx::um("SELECT grupo_economico_id FROM pedidos WHERE codigo_uno = '1'"), 'sem grupo antes');

    $atual = Cliente::find($cli);
    Cliente::atualizar($atual, ['grupo_economico_id' => $a] + $atual, Fx::$gestor);

    Teste::igual($a, (int) Fx::um("SELECT grupo_economico_id FROM pedidos WHERE codigo_uno = '1'"), 'pedido de 2024 no grupo A');
});

Teste::caso('clientes: ICMS sugerido pelo estado (saída de SP) e endereço no histórico', function (): void {
    Teste::igual(['18', '12', '12', '12', '12', '12', '7', '7', '7', '0', null],
        array_map([\Neo\Models\Cliente::class, 'icmsPorUf'], ['SP', 'RJ', 'MG', 'PR', 'SC', 'RS', 'ES', 'BA', 'GO', 'EX', '']), 'regra por UF');

    $id = Fx::cliente('901', 'SP');
    $atual = \Neo\Models\Cliente::find($id);
    \Neo\Models\Cliente::atualizar($atual, ['cep' => '01310100', 'logradouro' => 'AVENIDA TESTE', 'numero' => '100', 'bairro' => 'CENTRO'] + $atual, Fx::$gestor);
    Teste::igual(['01310100', 'AVENIDA TESTE', '100', null, 'CENTRO'], array_values(Fx::todos('SELECT cep, logradouro, numero, complemento, bairro FROM clientes WHERE id = ?', [$id])[0]), 'endereço gravado');
    Teste::verdade((int) Fx::um("SELECT COUNT(*) FROM alteracoes WHERE entidade = 'cliente' AND entidade_id = ? AND campo = 'logradouro'", [$id]) === 1, 'alteração do endereço no histórico');
});
