<?php

declare(strict_types=1);

use Neo\Models\Proposta;
use Neo\Models\TabelaPreco;
use Neo\Models\Usuario;

// Propostas: tabela vigente, calculo exato (desconto e frete compostos), validacoes e acesso.

/** Linha da proposta como vem do formulario. */
function linhaProposta(string $codigo, string $qtd, string $desc = '', string $frete = '', string $target = ''): array
{
    return ['codigo' => $codigo, 'quantidade' => $qtd, 'desconto' => $desc, 'frete' => $frete, 'target' => $target];
}

function cabProposta(string $cliente = 'Cliente Avulso', string $coluna = '18'): array
{
    return ['cliente' => $cliente, 'coluna' => $coluna, 'validade' => '', 'condicao' => '', 'observacoes' => ''];
}

/** P1: 18% 12,00 em 03/2026 e 18% 9,38130221746855670000 (20 casas) em 04/2026; P2 sem preco na coluna 4. */
function tabelasProposta(): void
{
    Fx::produto('P1', 'MT', Fx::familia('MULTIPLEXADO', 'FINO'));
    Fx::produto('P2', 'KG', null);
    Fx::importarTabela([Fx::precoTabela('P1', 'MT', ['18' => '12,00', '12' => '11,00'])], '2026-03', 'marco.csv');
    Fx::importarTabela([
        Fx::precoTabela('P1', 'MT', ['18' => '9,38130221746855670000', '12' => '8,66653633423285720000']),
        Fx::precoTabela('P2', 'KG', ['18' => '20,00', '12' => '18,50']),
    ], '2026-04', 'abril.csv');
}

Teste::caso('propostas: tabela vigente é a última competência já iniciada; consulta traz os 5 preços exatos', function (): void {
    tabelasProposta();
    $v = TabelaPreco::vigente('2026-12-17');
    Teste::igual('2026-04', $v['competencia'], 'vigente em dezembro');
    Teste::igual('2026-03', TabelaPreco::vigente('2026-03-31')['competencia'], 'vigente em março');
    Teste::igual(null, TabelaPreco::vigente('2026-02-01'), 'antes da primeira tabela: nenhuma');

    $itens = TabelaPreco::consultar($v['id'], 'P1');
    Teste::igual('P1', $itens[0]['codigo'], 'código exato primeiro');
    Teste::igual('9.3813022174685567', $itens[0]['precos']['18'], 'preço com todas as casas');
    Teste::igual('MT', $itens[0]['unidade'], 'unidade');
});

Teste::caso('propostas: preço final = tabela × (1 − desc%) × (1 + frete%) com 4 casas; total com 2 casas', function (): void {
    tabelasProposta();
    Fx::cliente('4761', 'PR', null, '5');
    $id = Proposta::salvar(null, cabProposta('4761 · Cliente 4761'), [
        linhaProposta('p1', '1500', '10', '5', '8,5'),
        linhaProposta('P2', '320,5', '3,25', '5'),
        linhaProposta('', ''),
    ], Fx::$gestor);
    $p = Proposta::find($id);
    $itens = Proposta::itens($id);

    Teste::igual(2, count($itens), 'linha vazia ignorada');
    // 9,38130221746855670000 × 0,9 × 1,05 = 8,86533059550778... -> 8,8653; × 1500 = 13.297,95
    Teste::igual(['P1', '8.8653', '13297.95', '4.30'], [$itens[0]['produto_codigo'], $itens[0]['preco_final'], $itens[0]['total'], $itens[0]['dif_target']], 'linha 1');
    // 20 × 0,9675 × 1,05 = 20,3175 ; × 320,5 = 6.511,75875 -> 6.511,76
    Teste::igual(['20.3175', '6511.76', null], [$itens[1]['preco_final'], $itens[1]['total'], $itens[1]['dif_target']], 'linha 2');
    Teste::igual('19809.71', $p['total'], 'total da proposta');
    Teste::verdade($p['cliente_id'] !== null && $p['cliente_codigo'] === '4761', 'ligada ao cadastro do cliente');
    Teste::igual('2026-04', $p['tabela_competencia'], 'tabela gravada');
});

Teste::caso('propostas: edição mantém a tabela da proposta; validações não gravam nada', function (): void {
    tabelasProposta();
    $id = Proposta::salvar(null, cabProposta(), [linhaProposta('P1', '10')], Fx::$gestor);
    $p = Proposta::find($id);

    // nova tabela de maio nao muda a proposta ja montada
    Fx::importarTabela([Fx::precoTabela('P1', 'MT', ['18' => '50,00', '12' => '40,00'])], '2026-05', 'maio.csv');
    Proposta::salvar($p, cabProposta('Cliente Avulso', '12'), [linhaProposta('P1', '10')], Fx::$gestor);
    Teste::igual(['12', '8.6665', '86.67'], [Proposta::find($id)['coluna_icms'], Proposta::itens($id)[0]['preco_final'], Proposta::find($id)['total']], 'coluna 12 da tabela de abril');

    $antes = (int) Fx::um('SELECT COUNT(*) FROM proposta_itens');
    Teste::lanca(static fn () => Proposta::salvar(null, cabProposta('', '18'), [linhaProposta('P1', '1')], Fx::$gestor), 'Informe o cliente', 'sem cliente');
    Teste::lanca(static fn () => Proposta::salvar(null, cabProposta('X', ''), [linhaProposta('P1', '1')], Fx::$gestor), 'coluna de ICMS', 'sem coluna');
    Teste::lanca(static fn () => Proposta::salvar(null, cabProposta('X', '4'), [linhaProposta('P2', '1')], Fx::$gestor), 'sem preço na coluna 4%', 'coluna sem preço');
    Teste::lanca(static fn () => Proposta::salvar(null, cabProposta(), [linhaProposta('NAOEXISTE', '1')], Fx::$gestor), 'NAOEXISTE: sem preço', 'código fora da tabela');
    Teste::lanca(static fn () => Proposta::salvar(null, cabProposta(), [linhaProposta('P1', '')], Fx::$gestor), 'informe a quantidade', 'sem quantidade');
    Teste::lanca(static fn () => Proposta::salvar(null, cabProposta(), [linhaProposta('P1', '1.000')], Fx::$gestor), 'ambíguo', '"1.000" sem vírgula');
    Teste::lanca(static fn () => Proposta::salvar(null, cabProposta(), [linhaProposta('P1', '1', '101')], Fx::$gestor), 'acima de 100%', 'desconto > 100');
    Teste::lanca(static fn () => Proposta::salvar(null, cabProposta(), [linhaProposta('P1', '1', 'abc')], Fx::$gestor), 'número inválido', 'texto no desconto');
    Teste::lanca(static fn () => Proposta::salvar(null, cabProposta(), [], Fx::$gestor), 'pelo menos uma linha', 'sem linhas');
    Teste::igual($antes, (int) Fx::um('SELECT COUNT(*) FROM proposta_itens'), 'nada gravado');
    Teste::igual('Cliente Avulso', Proposta::find($id)['cliente_nome'], 'cliente fora do cadastro fica só com o nome');
});

Teste::caso('propostas: usuário vê só as suas; gestor vê todas', function (): void {
    tabelasProposta();
    $a = Usuario::find(Fx::usuario('vend.a', ['comercial.propostas']));
    $b = Usuario::find(Fx::usuario('vend.b', ['comercial.propostas']));
    $id = Proposta::salvar(null, cabProposta(), [linhaProposta('P1', '1')], $a->id);
    $p = Proposta::find($id);

    Teste::verdade(Proposta::podeAcessar($p, $a), 'autor acessa');
    Teste::verdade(!Proposta::podeAcessar($p, $b), 'outro usuário não acessa');
    Teste::verdade(Proposta::podeAcessar($p, Usuario::find(Fx::$gestor)), 'gestor acessa');
    Teste::igual(1, Proposta::listar($a->id, '', 1)['total'], 'lista do autor');
    Teste::igual(0, Proposta::listar($b->id, '', 1)['total'], 'lista do outro');
    Teste::igual(1, Proposta::listar(null, 'P1', 1)['total'], 'gestor pesquisa pelo código do produto');

    Proposta::excluir($id);
    Teste::igual(0, (int) Fx::um('SELECT COUNT(*) FROM proposta_itens'), 'excluir remove as linhas');
});
