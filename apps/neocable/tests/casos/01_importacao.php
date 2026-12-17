<?php

declare(strict_types=1);

use Neo\Core\Database;
use Neo\Core\ImportadorNotas;
use Neo\Core\ImportadorVendas;

// Importacoes: estrutura, documentos com varios itens, reimportacao sem
// duplicidade, documentos recusados e trava de importacoes simultaneas.

/** Pedido 5001 com tres linhas: P1, P2 e de novo P1 identico (linha repetida). */
function pedidoTresItens(): array
{
    $base = ['pedido' => '5001', 'cliente' => '900', 'uf' => 'GO'];

    return [
        Fx::venda($base + ['produto' => 'P1', 'qtd' => '1000', 'preco' => '2.5', 'total' => '2500', 'icms' => '175']),
        Fx::venda($base + ['produto' => 'P2', 'qtd' => '200', 'preco' => '10', 'total' => '2000', 'icms' => '140']),
        Fx::venda($base + ['produto' => 'P1', 'qtd' => '1000', 'preco' => '2.5', 'total' => '2500', 'icms' => '175']),
    ];
}

Teste::caso('importação: coluna obrigatória ausente é recusada sem gravar nada', function (): void {
    $cabecalho = array_values(array_diff(Fx::CABECALHO_VENDAS, ['Valor ICMS']));
    $analise = ImportadorVendas::analisar(Fx::csv($cabecalho, [Fx::venda(['pedido' => '1', 'cliente' => '9', 'produto' => 'P', 'qtd' => '1', 'preco' => '1', 'total' => '1', 'icms' => '0'])]), 'v.csv');

    Teste::verdade(str_contains((string) $analise['erro_estrutura'], 'valor icms'), 'erro de estrutura cita a coluna: ' . $analise['erro_estrutura']);
    Teste::igual([], $analise['documentos'], 'nenhum documento lido');
    Teste::igual(0, (int) Fx::um('SELECT COUNT(*) FROM pedidos'), 'nada gravado');
});

Teste::caso('importação: relatório de notas enviado como vendas é recusado', function (): void {
    $arquivo = Fx::csv(Fx::CABECALHO_NOTAS, [Fx::nota(['nota' => '1', 'cliente' => '9', 'produto' => 'P', 'qtd' => '1', 'preco' => '1', 'total' => '1'])]);
    Teste::verdade(ImportadorVendas::analisar($arquivo, 'n.csv')['erro_estrutura'] !== null, 'notas como vendas: erro de estrutura');
    Teste::verdade(ImportadorNotas::analisar(Fx::csv(Fx::CABECALHO_VENDAS, pedidoTresItens()), 'v.csv')['erro_estrutura'] !== null, 'vendas como notas: erro de estrutura');
});

Teste::caso('importação: pedido com vários itens (inclusive linha repetida) vira um pedido só', function (): void {
    Fx::cliente('900', 'GO');
    [$analise, $t] = Fx::importarVendas(pedidoTresItens());

    Teste::igual(3, $analise['linhas_analisadas'], 'linhas analisadas');
    Teste::igual(1, $t['novos'], 'um pedido novo');
    Teste::igual(3, $t['itens'], 'três itens gravados');
    Teste::igual(1, (int) Fx::um('SELECT COUNT(*) FROM pedidos'), 'um pedido no banco');
    Teste::igual(3, (int) Fx::um('SELECT COUNT(*) FROM pedido_itens'), 'três itens no banco');
    Teste::igual(['1', '2'], array_map('strval', array_column(Fx::todos("SELECT ocorrencia FROM pedido_itens WHERE produto_codigo = 'P1' ORDER BY ocorrencia"), 'ocorrencia')), 'linha idêntica = ocorrência 2, não descartada');
    Teste::igual('7000.00', Fx::um('SELECT SUM(total_sem_ipi) FROM pedido_itens'), 'total do pedido');
});

Teste::caso('importação: reimportar o mesmo arquivo não duplica nada', function (): void {
    Fx::cliente('900', 'GO');
    Fx::importarVendas(pedidoTresItens());
    [, $t] = Fx::importarVendas(pedidoTresItens());

    Teste::igual(0, $t['novos'], 'nenhum novo');
    Teste::igual(1, $t['iguais'], 'pedido igual ignorado');
    Teste::igual(0, $t['itens'], 'nenhum item gravado');
    Teste::igual(0, $t['atualizados'], 'nada atualizado');
    Teste::igual(1, (int) Fx::um('SELECT COUNT(*) FROM pedidos'), 'continua um pedido');
    Teste::igual(3, (int) Fx::um('SELECT COUNT(*) FROM pedido_itens'), 'continua com três itens');
    Teste::igual(1, (int) Fx::um("SELECT duplicados_ignorados FROM importacoes WHERE tipo = 'vendas' ORDER BY id DESC LIMIT 1"), 'histórico registra o ignorado');
});

Teste::caso('importação: mesmas linhas em outra ordem continuam iguais', function (): void {
    Fx::cliente('900', 'GO');
    Fx::importarVendas(pedidoTresItens());
    [, $t] = Fx::importarVendas(array_reverse(pedidoTresItens()));

    Teste::igual([0, 1, 0], [$t['novos'], $t['iguais'], $t['itens']], 'novos, iguais, itens');
});

Teste::caso('importação: nota com vários itens, reimportação e ligação ao pedido', function (): void {
    Fx::cliente('900', 'GO');
    Fx::importarVendas(pedidoTresItens());
    $nota = [
        Fx::nota(['nota' => '70001', 'pedido' => '5001', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '1000', 'preco' => '2.5', 'total' => '2500']),
        Fx::nota(['nota' => '70001', 'pedido' => '5001', 'cliente' => '900', 'produto' => 'P2', 'qtd' => '200', 'preco' => '10', 'total' => '2000']),
    ];
    [, $t] = Fx::importarNotas($nota);
    [, $t2] = Fx::importarNotas($nota);

    Teste::igual([1, 2], [$t['novos'], $t['itens']], 'uma nota, dois itens');
    Teste::igual([0, 1, 0], [$t2['novos'], $t2['iguais'], $t2['itens']], 'reimportação ignorada');
    Teste::igual(1, (int) Fx::um('SELECT COUNT(*) FROM notas'), 'uma nota no banco');
    Teste::igual((int) Fx::um("SELECT id FROM pedidos WHERE codigo_uno = '5001'"), (int) Fx::um("SELECT pedido_id FROM notas WHERE numero = '70001'"), 'nota ligada ao pedido');
});

Teste::caso('importação: documento com cabeçalho diferente entre as linhas é recusado inteiro', function (): void {
    Fx::cliente('900', 'GO');
    $linhas = pedidoTresItens();
    $linhas[1]['UF Cliente'] = 'MG';
    $linhas[] = Fx::venda(['pedido' => '5002', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '1', 'preco' => '1', 'total' => '1', 'icms' => '0.07']);
    [$analise, $t] = Fx::importarVendas($linhas);

    Teste::igual(['5001'], array_column($analise['recusados'], 'documento'), 'pedido 5001 recusado');
    Teste::igual(1, $t['novos'], 'o outro pedido entra');
    Teste::igual(0, (int) Fx::um("SELECT COUNT(*) FROM pedidos WHERE codigo_uno = '5001'"), 'nenhuma linha do recusado gravada');
    Teste::igual(1, (int) Fx::um("SELECT COUNT(*) FROM pendencias WHERE tipo = 'erro_leitura'"), 'erro na central de pendências');
});

Teste::caso('importação: número inválido recusa o documento', function (): void {
    $linhas = pedidoTresItens();
    $linhas[0]['Qtd'] = '1.000,00x';
    [$analise, $t] = Fx::importarVendas($linhas);

    Teste::igual(1, count($analise['recusados']), 'um documento recusado');
    Teste::igual(0, $t['novos'], 'nada gravado');
});

Teste::caso('importação: banco rejeita item ou pedido duplicado mesmo fora da aplicação', function (): void {
    Fx::cliente('900', 'GO');
    Fx::importarVendas(pedidoTresItens());
    // copia exata de uma linha (menos o id): so a unicidade do banco impede
    $copiar = static function (string $tabela): void {
        $linha = Fx::todos("SELECT * FROM $tabela LIMIT 1")[0];
        unset($linha['id']);
        Database::connection()->prepare("INSERT INTO $tabela (" . implode(', ', array_keys($linha)) . ') VALUES (' . implode(', ', array_fill(0, count($linha), '?')) . ')')
            ->execute(array_values($linha));
    };

    Teste::lanca(static fn () => $copiar('pedido_itens'), 'Duplicate', 'unicidade do item no banco');
    Teste::lanca(static fn () => $copiar('pedidos'), 'Duplicate', 'unicidade do pedido no banco');
});

Teste::caso('importação: duas gravações ao mesmo tempo não acontecem', function (): void {
    // outra conexao segura a trava, como uma importacao em andamento
    $outra = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s', getenv('NEO_TESTE_HOST') ?: '127.0.0.1', getenv('NEO_TESTE_PORTA') ?: '3306', getenv('NEO_TESTE_DB')),
        (string) getenv('NEO_TESTE_USUARIO'), (string) getenv('NEO_TESTE_SENHA')
    );
    Teste::igual(1, (int) $outra->query("SELECT GET_LOCK('neo_importacao', 1)")->fetchColumn(), 'trava obtida pela outra conexão');
    Fx::cliente('900', 'GO');

    Teste::lanca(static fn () => Fx::importarVendas(pedidoTresItens()), 'Já existe uma importação', 'segunda gravação bloqueada');
    Teste::igual(0, (int) Fx::um('SELECT COUNT(*) FROM pedidos'), 'nada gravado');
    $outra->query("SELECT RELEASE_LOCK('neo_importacao')");
});
