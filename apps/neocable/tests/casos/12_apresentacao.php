<?php

declare(strict_types=1);

use Neo\Models\AnalisePrecos;
use Neo\Models\Apresentacao;
use Neo\Models\Usuario;

// Gerar apresentacao (PowerPoint): arquivo valido, numeros exatos, periodo, permissoes.

/** Texto de todos os slides (a:t) e quantidade de slides de um .pptx. */
function pptxTexto(string $arquivo): array
{
    $zip = new ZipArchive();
    Teste::verdade($zip->open($arquivo) === true, 'abre como zip');
    $slides = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nome = $zip->getNameIndex($i);

        if (str_ends_with($nome, '.xml') || str_ends_with($nome, '.rels')) {
            $dom = new DOMDocument();
            Teste::verdade(@$dom->loadXML((string) $zip->getFromIndex($i)) === true, 'XML válido: ' . $nome);
        }

        if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', $nome, $m)) {
            preg_match_all('#<a:t>([^<]*)</a:t>#', (string) $zip->getFromIndex($i), $t);
            $slides[(int) $m[1]] = html_entity_decode(implode(' ', $t[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
        }
    }

    ksort($slides);
    $graficos = count(array_filter(range(0, $zip->numFiles - 1), static fn ($i) => str_starts_with((string) $zip->getNameIndex($i), 'ppt/charts/chart')));
    $zip->close();

    return [$slides, $graficos];
}

function apCenario(): void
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
        Fx::venda(['pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '1000', 'preco' => '9', 'total' => '9000', 'icms' => '630']),
        Fx::venda(['pedido' => '2', 'cliente' => '901', 'uf' => 'SP', 'produto' => 'P2', 'qtd' => '100', 'preco' => '25', 'total' => '2500', 'icms' => '175', 'abertura' => '15/03/2026 09:00']),
        Fx::venda(['pedido' => '3', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '200', 'preco' => '10', 'total' => '2000', 'icms' => '140', 'abertura' => '10/03/2025 09:00']),
    ]);
    Fx::importarNotas([Fx::nota(['nota' => '10', 'pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '1000', 'preco' => '9', 'total' => '9000', 'abertura' => '10/03/2026', 'faturamento' => '20/03/2026'])]);
    Fx::contarTudo();
    AnalisePrecos::sincronizar(null, Fx::$gestor);
}

Teste::caso('apresentação: PowerPoint válido, com capa, pauta, assuntos e encerramento', function (): void {
    apCenario();
    $arquivo = tempnam(sys_get_temp_dir(), 'neoteste');
    $ap = new Apresentacao(Usuario::find(Fx::$gestor), ['de' => '2026-03-01', 'ate' => '2026-03-31', 'base' => 'vendas', 'top' => 10, 'titulo' => 'Resultados de março', 'publico' => 'Diretoria',
        'secoes' => array_keys(Apresentacao::SECOES)]);
    $n = $ap->gerar($arquivo);
    [$slides, $graficos] = pptxTexto($arquivo);
    @unlink($arquivo);

    // grupos sai sozinho: nao ha grupo economico cadastrado
    Teste::igual(count(Apresentacao::SECOES) - 1 + 3, $n, 'capa + pauta + 10 assuntos + encerramento');
    Teste::igual($n, count($slides), 'slides no arquivo');
    Teste::verdade($graficos >= 3, 'gráficos nativos (evolução, famílias, regiões, carteira)');
    Teste::verdade(str_contains($slides[1], 'Resultados de março') && str_contains($slides[1], 'Março de 2026'), 'capa com título e período');
    Teste::verdade(str_contains($slides[3], 'R$ 11.500,00') && str_contains($slides[3], 'R$ 9.000,00'), 'resumo: vendas e faturamento exatos');
    Teste::verdade(str_contains($slides[3], '+475,00%'), 'resumo: variação sobre março/2025 (11.500 x 2.000)');
    $todos = implode("\n", $slides);
    Teste::verdade(str_contains($todos, '-10,00%'), 'preço x tabela: 9,00 contra 10,00 da tabela');
    Teste::verdade(str_contains($todos, '78,26%'), 'participação exata do maior cliente (9.000 de 11.500)');
    Teste::verdade(str_contains($ap->nomeArquivo(), '2026-03-01 a 2026-03-31'), 'nome do arquivo com o período');
});

Teste::caso('apresentação: só entra o que o usuário pode ver', function (): void {
    apCenario();
    $u = Usuario::find(Fx::usuario('so.vendas', ['comercial.vendas', 'comercial.apresentacao']));
    $secoes = Apresentacao::secoesDoUsuario($u);
    Teste::verdade(!isset($secoes['precos']) && !isset($secoes['carteira']) && !isset($secoes['comparativo']), 'sem preços, carteira e inteligência');

    $arquivo = tempnam(sys_get_temp_dir(), 'neoteste');
    (new Apresentacao($u, ['de' => '2026-03-01', 'ate' => '2026-03-31', 'base' => 'vendas', 'top' => 5, 'secoes' => array_keys(Apresentacao::SECOES)]))->gerar($arquivo);
    [$slides] = pptxTexto($arquivo);
    @unlink($arquivo);
    $todos = implode("\n", $slides);
    Teste::verdade(!str_contains($todos, 'Preço praticado') && !str_contains($todos, 'Faturamento (notas)'), 'nem preços nem faturamento no arquivo');

    $outro = Usuario::find(Fx::usuario('so.notas', ['comercial.faturamento', 'comercial.apresentacao']));
    Teste::lanca(static fn () => (new Apresentacao($outro, ['de' => '2026-03-01', 'ate' => '2026-03-31', 'base' => 'vendas', 'top' => 5, 'secoes' => ['resumo']]))->gerar(tempnam(sys_get_temp_dir(), 'x')), 'não tem acesso', 'base sem permissão é recusada');
});

Teste::caso('apresentação: nomes de período', function (): void {
    Teste::igual('Ano de 2025', Apresentacao::periodoTexto('2025-01-01', '2025-12-31'), 'ano');
    Teste::igual('3º trimestre de 2026', Apresentacao::periodoTexto('2026-07-01', '2026-09-30'), 'trimestre');
    Teste::igual('1º semestre de 2026', Apresentacao::periodoTexto('2026-01-01', '2026-06-30'), 'semestre');
    Teste::igual('01/01/2026 a 19/12/2026', Apresentacao::periodoTexto('2026-01-01', '2026-12-19'), 'até hoje');
});
