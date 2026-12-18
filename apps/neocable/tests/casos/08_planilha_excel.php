<?php

declare(strict_types=1);

use Neo\Core\ImportadorNotas;
use Neo\Core\ImportadorVendas;
use Neo\Core\LeitorRelatorio;

// Planilha em Excel com as abas FATURAMENTO e RELATORIO DE VENDAS, numeros
// e datas gravados como numero (nao como texto do relatorio do UNO).

/** Monta um .xlsx minimo: abas => linhas; celula numerica = ['n', '123.4'], texto = string. */
function xlsxTeste(array $abas): string
{
    $caminho = tempnam(sys_get_temp_dir(), 'neo') . '.xlsx';
    $zip = new ZipArchive();
    $zip->open($caminho, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
    $sheets = '';
    $rels = '';
    $i = 0;

    foreach ($abas as $nome => $linhas) {
        $i++;
        $sheets .= '<sheet name="' . htmlspecialchars($nome) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
        $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        $xml = '';

        foreach ($linhas as $n => $celulas) {
            $xml .= '<row r="' . ($n + 1) . '">';

            foreach (array_values($celulas) as $c => $v) {
                $ref = ($c >= 26 ? chr(64 + intdiv($c, 26)) : '') . chr(65 + $c % 26) . ($n + 1);

                if ($v === null || $v === '') {
                    continue;
                }

                $xml .= is_array($v)
                    ? '<c r="' . $ref . '"><v>' . $v[1] . '</v></c>'
                    : '<c r="' . $ref . '" t="inlineStr"><is><t>' . htmlspecialchars($v) . '</t></is></c>';
            }

            $xml .= '</row>';
        }

        $zip->addFromString('xl/worksheets/sheet' . $i . '.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $xml . '</sheetData></worksheet>');
    }

    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $sheets . '</sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');
    $zip->close();
    register_shutdown_function(static fn () => @unlink($caminho));

    return $caminho;
}

function planilhaDuasAbas(string $totalVenda = '2000.0000000000002'): string
{
    $n = static fn (string $v): array => ['n', $v];

    return xlsxTeste([
        'FATURAMENTO ' => [
            ['NOTA FISCAL', 'COD PEDIDO', 'NOP', 'COD CLIENTE', 'NOME DO CLIENTE.', 'COD PRODUTO', 'QTD', 'PREÇO VENDA', 'PREÇO SEM IPI', 'VL TOTAL DA NF', 'ESTADO', 'DT ABERTURA ', 'DT FATURAMENTO'],
            [$n('7001'), $n('5001'), $n('6101'), $n('900'), 'Cliente Teste', 'P1', $n('100'), $n('9.0199999999999996'), $n('902'), $n('902'), 'GO', $n('45658'), $n('45660')],
            [$n('7002'), $n('5001'), '6.101 S IPI', $n('900'), 'Cliente Teste', 'P1', $n('10'), $n('9.02'), $n('90.2'), $n('90.2'), 'GO', $n('45658'), $n('45661')],
        ],
        'RELATÓRIO DE VENDAS' => [
            ['Cod Pedido', 'Cod Cliente', 'Nome do Cliente.', 'UF Cliente', 'Cod Produto', 'Qtd', 'Preço Sem IPI', 'Total sem IPI', 'Valor ICMS', 'Situação', 'Dt Abertura ', 'Dt Entrega Solicitada'],
            [$n('5001'), $n('900'), 'Cliente Teste', 'GO', 'P1', $n('200'), $n('10'), $n($totalVenda), $n('140'), 'Faturado (NF)', $n('45658.600694444442'), $n('45700')],
        ],
    ]);
}

Teste::caso('excel: número e data gravados como número viram o valor exato', function (): void {
    Teste::igual('9,02', LeitorRelatorio::numeroExcel('9.0199999999999996'), 'menor decimal que volta ao mesmo número');
    Teste::igual('64510', LeitorRelatorio::numeroExcel('64510'), 'inteiro');
    Teste::igual('2000,0000000000002', LeitorRelatorio::numeroExcel('2000.0000000000002'), 'resíduo real de conta é mantido (e recusado depois)');
    Teste::igual('01/01/2025', LeitorRelatorio::dataExcel('45658', false), 'data sem hora');
    Teste::igual('01/01/2025 14:25:00', LeitorRelatorio::dataExcel('45658.600694444442', false), 'data com hora');
    Teste::igual('02/01/2029', LeitorRelatorio::dataExcel('45658', true), 'sistema de datas 1904');
    Teste::lanca(static fn () => LeitorRelatorio::dataExcel('abc', false), 'data inválida', 'texto não vira data');
});

Teste::caso('excel: cada importador acha a sua aba e lê os cabeçalhos da planilha', function (): void {
    $arquivo = planilhaDuasAbas('2000');

    $v = ImportadorVendas::analisar($arquivo, 'importar.xlsx');
    Teste::igual(null, $v['erro_estrutura'], 'vendas sem erro de estrutura');
    Teste::igual('RELATÓRIO DE VENDAS', $v['aba'], 'vendas usa a aba de vendas');
    $p = $v['documentos']['5001'];
    Teste::igual('2025-01-01 14:25:00', $p['cabecalho']['data_abertura'], 'abertura com hora');
    Teste::igual(['200', '10', '2000', '140', 7, '2025-02-12'], [$p['itens'][0]['quantidade'], $p['itens'][0]['preco_sem_ipi'], $p['itens'][0]['total_sem_ipi'], $p['itens'][0]['valor_icms'], $p['itens'][0]['aliquota_icms'], $p['itens'][0]['data_entrega_solicitada']], 'item de venda');
    Teste::igual('Cliente Teste', $p['cliente']['nome'], '"Nome do Cliente." reconhecido');

    $n = ImportadorNotas::analisar($arquivo, 'importar.xlsx');
    Teste::igual(null, $n['erro_estrutura'], 'notas sem erro de estrutura');
    Teste::igual('FATURAMENTO ', $n['aba'], 'notas usa a aba de faturamento');
    Teste::igual([], $n['recusados'], 'nenhuma nota recusada');
    Teste::igual(['6101', '2025-01-03'], [$n['documentos']['7001']['cabecalho']['nop'], $n['documentos']['7001']['cabecalho']['data_faturamento']], 'NOP numérica e data');
    Teste::igual('6.101 S IPI', $n['documentos']['7002']['cabecalho']['nop'], 'NOP em texto guardada como veio');
    Teste::igual(['9.02', '902'], [$n['documentos']['7001']['itens'][0]['preco_unitario'], $n['documentos']['7001']['itens'][0]['total_sem_ipi']], '"PREÇO SEM IPI" é o total do item');
});

Teste::caso('excel: valor com mais casas do que o campo aceita é recusado, sem arredondar', function (): void {
    $v = ImportadorVendas::analisar(planilhaDuasAbas('2000.0000000000002'), 'importar.xlsx');
    Teste::igual(['5001'], array_column($v['recusados'], 'documento'), 'pedido recusado');
    Teste::verdade(str_contains(implode(' ', $v['recusados'][0]['motivos']), 'mais de 2 casas'), 'motivo: casas decimais');
});

Teste::caso('excel: importação grava vendas e notas (NOP em texto inteira)', function (): void {
    Fx::cliente('900', 'GO');
    $arquivo = planilhaDuasAbas('2000');

    foreach ([ImportadorVendas::class, ImportadorNotas::class] as $importador) {
        $analise = $importador::analisar($arquivo, 'importar.xlsx');
        $importador::aplicar($analise, false, Fx::$gestor, '127.0.0.1');
    }

    Teste::igual(['2025-01-01 14:25:00', '2000.00'], [Fx::um("SELECT data_abertura FROM pedidos WHERE codigo_uno = '5001'"), Fx::um('SELECT total_sem_ipi FROM pedido_itens')], 'pedido gravado');
    Teste::igual(['6.101 S IPI', '6101'], array_column(Fx::todos('SELECT nop FROM notas ORDER BY numero DESC'), 'nop'), 'NOPs gravadas como vieram');
});
