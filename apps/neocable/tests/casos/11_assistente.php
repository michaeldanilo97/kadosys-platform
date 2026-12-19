<?php

declare(strict_types=1);

use Neo\Core\Linguagem;
use Neo\Models\AnalisePrecos;
use Neo\Models\Assistente;
use Neo\Models\Usuario;

// Assistente Neozin: leitura de periodos, intencoes, numeros exatos, permissoes e as duas leituras de desconto.

/** Texto de todos os blocos de uma resposta, numa string so. */
function nzTexto(array $r): string
{
    $partes = [];
    foreach ($r['blocos'] as $b) {
        $partes[] = $b['texto'] ?? '';
        foreach ($b['itens'] ?? [] as $i) {
            $partes[] = ($i['rotulo'] ?? '') . ' ' . ($i['valor'] ?? '') . ' ' . ($i['extra'] ?? '') . ' ' . ($i['variacao'] ?? '');
        }
        foreach ($b['linhas'] ?? [] as $l) {
            $partes[] = implode(' | ', $l);
        }
        $partes[] = $b['rotulo'] ?? '';
    }

    return str_replace('**', '', implode("\n", $partes));
}

function nzCenario(): void
{
    Fx::produto('P1', 'MT', Fx::familia('MULTIPLEXADO', 'FINO'));
    Fx::produto('P2', 'KG', Fx::familia('NU', 'CA'));
    Fx::importarTabela([
        Fx::precoTabela('P1', 'MT', ['18' => '12,00', '12' => '11,00', '7' => '10,00', '4' => '9,00', 'EXP' => '8,00']),
        Fx::precoTabela('P2', 'KG', ['18' => '30,00', '12' => '28,00', '7' => '25,00', '4' => '24,00', 'EXP' => '22,00']),
    ], '2026-03');
    Fx::cliente('900', 'GO', null, '0');
    Fx::cliente('901', 'SP', null, '0');
    Fx::importarVendas([
        // 7% -> coluna 7 (10,00); vendido 9,00 -> -10,00%
        Fx::venda(['pedido' => '1', 'cliente' => '900', 'nome' => 'ALFA ENERGIA', 'produto' => 'P1', 'qtd' => '1000', 'preco' => '9', 'total' => '9000', 'icms' => '630', 'pct_desconto' => '5,00']),
        // 7% -> coluna 7 (25,00); vendido 25,00 -> 0%
        Fx::venda(['pedido' => '2', 'cliente' => '901', 'uf' => 'SP', 'nome' => 'BETA DISTRIBUIDORA', 'produto' => 'P2', 'qtd' => '100', 'preco' => '25', 'total' => '2500', 'icms' => '175']),
        Fx::venda(['pedido' => '3', 'cliente' => '900', 'nome' => 'ALFA ENERGIA', 'produto' => 'P1', 'qtd' => '200', 'preco' => '10', 'total' => '2000', 'icms' => '140', 'abertura' => '10/03/2025 09:00']),
    ]);
    Fx::contarTudo();
    AnalisePrecos::sincronizar(null, Fx::$gestor);
}

Teste::caso('neozin: períodos em português, com erros de digitação', function (): void {
    $hoje = new DateTimeImmutable('2026-03-20');
    $p = static fn (string $t) => Linguagem::periodo(Linguagem::normalizar($t), $hoje);

    Teste::igual(['2026-03-01', '2026-03-20'], [$p('este mês')['de'], $p('este mês')['ate']], 'este mês até hoje');
    Teste::igual(['2026-02-01', '2026-02-28'], [$p('mês passado')['de'], $p('mês passado')['ate']], 'mês passado');
    Teste::igual(['2025-01-01', '2025-12-31'], [$p('ano passado')['de'], $p('ano passado')['ate']], 'ano passado');
    Teste::igual(['2025-11-01', '2025-11-30'], [$p('novembro de 2025')['de'], $p('novembro de 2025')['ate']], 'mês com ano');
    Teste::igual(['2025-10-01', '2025-12-31'], [$p('4º trimestre de 2025')['de'], $p('4º trimestre de 2025')['ate']], 'trimestre');
    Teste::igual(null, $p('os dez maiores clientes'), '"dez" sem ano não é dezembro');
    Teste::igual('maior cliente', Linguagem::corrigir(Linguagem::normalizar('maoir cliete')), 'digitação corrigida');
});

Teste::caso('neozin: maior cliente, cabo mais vendido e totais com números exatos', function (): void {
    nzCenario();
    $nz = new Assistente(Usuario::find(Fx::$gestor), '2026-03-20');

    $r = $nz->responder('qual o maior cliente do mês?', []);
    $t = nzTexto($r);
    Teste::verdade(str_contains($t, 'Cliente Teste 900') && str_contains($t, 'R$ 9.000,00'), 'maior cliente do mês, valor exato: ' . $t);

    $r2 = $nz->responder('e no ano passado?', $r['contexto']);
    Teste::verdade(str_contains(nzTexto($r2), 'R$ 2.000,00'), 'pergunta seguinte usa o contexto');

    $t = nzTexto($nz->responder('qual cabo mais vendido em metros este ano', []));
    Teste::verdade(str_contains($t, 'P1') && str_contains($t, '1.000'), 'cabo mais vendido em metros');

    $t = nzTexto($nz->responder('quanto vendemos em sp esse mês', []));
    Teste::verdade(str_contains($t, 'R$ 2.500,00') && !str_contains($t, 'R$ 11.500,00'), 'filtro por estado');
});

Teste::caso('neozin: maior desconto nas duas leituras (% do pedido e venda x tabela vigente)', function (): void {
    nzCenario();
    $nz = new Assistente(Usuario::find(Fx::$gestor), '2026-03-20');
    $t = nzTexto($nz->responder('qual o maior desconto?', []));

    Teste::verdade(str_contains($t, '5,00%'), '% de desconto lançado no pedido: ' . $t);
    Teste::verdade(str_contains($t, '-10,00%') && str_contains($t, 'R$ 10,0000'), 'venda x tabela vigente no mês do pedido');
});

Teste::caso('neozin: respeita as permissões do usuário', function (): void {
    nzCenario();
    $u = Usuario::find(Fx::usuario('so.propostas', ['comercial.propostas']));
    $nz = new Assistente($u, '2026-03-20');

    $t = nzTexto($nz->responder('qual o maior cliente do mês?', []));
    Teste::verdade(!str_contains($t, 'Cliente Teste 900') && !str_contains($t, '9.000'), 'sem permissão não vê vendas');
    $t = nzTexto($nz->responder('qual o maior desconto?', []));
    Teste::verdade(!str_contains($t, '-10,00%'), 'sem permissão não vê preços');
});

Teste::caso('neozin: tutorial, ajuda e pergunta fora do assunto', function (): void {
    $nz = new Assistente(Usuario::find(Fx::$gestor), '2026-03-20');
    Teste::igual('tutorial', $nz->responder('me mostra o tutorial', [])['acao'] ?? null, 'pedido de tutorial');
    Teste::verdade(count($nz->responder('o que você sabe fazer?', [])['sugestoes']) > 0, 'capacidades com sugestões');
    Teste::verdade(str_contains(nzTexto($nz->responder('qual a capital da frança?', [])), 'não peguei'), 'não inventa resposta');
});

Teste::caso('neozin: sem pedidos importados responde pelo faturamento; dólar e notícias não dependem das vendas', function (): void {
    Fx::produto('P1', 'MT', Fx::familia('MULTIPLEXADO', 'FINO'));
    Fx::cliente('900', 'GO', null, '0');
    Fx::importarNotas([Fx::nota(['nota' => '10', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '500', 'preco' => '10', 'total' => '5000', 'faturamento' => '15/03/2026'])]);
    Fx::contarTudo();
    $nz = new Assistente(Usuario::find(Fx::$gestor), '2026-03-20');

    $t = nzTexto($nz->responder('qual cabo mais vendido neste mês?', []));
    Teste::verdade(str_contains($t, 'faturamento (notas)') && str_contains($t, 'P1') && str_contains($t, 'R$ 5.000,00'), 'ranking pelo faturamento, com aviso: ' . $t);

    $t = nzTexto($nz->responder('quanto está o dolar', []));
    Teste::verdade(str_contains($t, 'ólar') && !str_contains($t, 'pedidos importados'), 'dólar: ' . $t);
    Teste::verdade(str_contains(nzTexto($nz->responder('preço do alumínio hoje', [])), 'LME'), 'alumínio: fonte ainda pendente, sem inventar');
    Teste::verdade(!str_contains(nzTexto($nz->responder('noticias do setor eletrico', [])), 'pedidos importados'), 'notícias');
});
