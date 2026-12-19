<?php

declare(strict_types=1);

namespace Neo\Core;

use ZipArchive;

/** XML dos graficos nativos e da planilha embutida com os dados. */
final class PptxGrafico
{
    private static function coluna(int $i): string
    {
        return chr(66 + $i); // B, C, D...
    }

    private static function texto(float $tam, string $cor, bool $negrito = false): string
    {
        return '<c:txPr><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="' . (int) round($tam * 100) . '" b="' . ($negrito ? 1 : 0) . '"><a:solidFill>' . PptxSlide::cor($cor) . '</a:solidFill><a:latin typeface="Segoe UI"/></a:defRPr></a:pPr><a:endParaRPr lang="pt-BR"/></a:p></c:txPr>';
    }

    private static function cache(array $categorias): string
    {
        $pts = '';
        foreach (array_values($categorias) as $i => $c) {
            $pts .= '<c:pt idx="' . $i . '"><c:v>' . Pptx::x((string) $c) . '</c:v></c:pt>';
        }

        return '<c:ptCount val="' . count($categorias) . '"/>' . $pts;
    }

    private static function serie(array $g, int $i, array $s): string
    {
        [$nome, $valores, $cor] = $s + [2 => '0D9488'];
        $n = count($g['categorias']);
        $col = self::coluna($i);
        $tipo = $g['tipo'];
        $pts = '';

        foreach (array_values($valores) as $k => $v) {
            if ($v !== null && $v !== '') {
                $pts .= '<c:pt idx="' . $k . '"><c:v>' . Pptx::x((string) $v) . '</c:v></c:pt>';
            }
        }

        if ($tipo === 'linha') {
            $forma = '<c:spPr><a:ln w="' . Pptx::emu(3) . '" cap="rnd">' . '<a:solidFill>' . PptxSlide::cor($cor) . '</a:solidFill>' . (!empty($s[3]) ? '<a:prstDash val="dash"/>' : '') . '<a:round/></a:ln></c:spPr>'
                . '<c:marker><c:symbol val="circle"/><c:size val="6"/><c:spPr><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill><a:ln w="' . Pptx::emu(2) . '"><a:solidFill>' . PptxSlide::cor($cor) . '</a:solidFill></a:ln></c:spPr></c:marker>';
        } elseif ($tipo === 'rosca') {
            $forma = '';
            foreach (array_values($g['cores'] ?? []) as $k => $c) {
                $forma .= '<c:dPt><c:idx val="' . $k . '"/><c:bubble3D val="0"/><c:spPr><a:solidFill>' . PptxSlide::cor($c) . '</a:solidFill><a:ln w="' . Pptx::emu(2) . '"><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill></a:ln></c:spPr></c:dPt>';
            }
        } else {
            $forma = '<c:spPr>' . PptxSlide::preenchimento($cor) . '<a:ln><a:noFill/></a:ln></c:spPr><c:invertIfNegative val="0"/>';
        }

        $rotulos = '';
        if (!empty($g['rotulos'])) {
            $pos = match ($tipo) {
                'barra', 'coluna' => '<c:dLblPos val="outEnd"/>',
                'linha' => '<c:dLblPos val="t"/>',
                default => '',
            };
            $rotulos = '<c:dLbls><c:numFmt formatCode="' . Pptx::x($g['formato'] ?? 'General') . '" sourceLinked="0"/><c:spPr><a:noFill/><a:ln><a:noFill/></a:ln></c:spPr>'
                . self::texto((float) ($g['tamRotulo'] ?? 10), $g['corRotulo'] ?? '334155', true) . $pos
                . '<c:showLegendKey val="0"/><c:showVal val="' . ($tipo === 'rosca' ? '0' : '1') . '"/><c:showCatName val="0"/><c:showSerName val="0"/><c:showPercent val="' . ($tipo === 'rosca' ? '1' : '0') . '"/><c:showBubbleSize val="0"/></c:dLbls>';
        }

        return '<c:ser><c:idx val="' . $i . '"/><c:order val="' . $i . '"/>'
            . '<c:tx><c:strRef><c:f>Planilha1!$' . $col . '$1</c:f><c:strCache><c:ptCount val="1"/><c:pt idx="0"><c:v>' . Pptx::x((string) $nome) . '</c:v></c:pt></c:strCache></c:strRef></c:tx>'
            . $forma . $rotulos
            . '<c:cat><c:strRef><c:f>Planilha1!$A$2:$A$' . ($n + 1) . '</c:f><c:strCache>' . self::cache($g['categorias']) . '</c:strCache></c:strRef></c:cat>'
            . '<c:val><c:numRef><c:f>Planilha1!$' . $col . '$2:$' . $col . '$' . ($n + 1) . '</c:f><c:numCache><c:formatCode>General</c:formatCode><c:ptCount val="' . $n . '"/>' . $pts . '</c:numCache></c:numRef></c:val>'
            . ($tipo === 'linha' ? '<c:smooth val="0"/>' : '') . '</c:ser>';
    }

    public static function xml(array $g): string
    {
        $tipo = $g['tipo'];
        $series = '';
        foreach ($g['series'] as $i => $s) {
            $series .= self::serie($g, $i, $s);
        }

        $grade = '<c:majorGridlines><c:spPr><a:ln w="' . Pptx::emu(1) . '"><a:solidFill><a:srgbClr val="E2E8F0"/></a:solidFill><a:prstDash val="dash"/></a:ln></c:spPr></c:majorGridlines>';
        $semLinha = '<c:spPr><a:noFill/><a:ln><a:noFill/></a:ln></c:spPr>';
        $eixoCat = static fn (string $pos, bool $inverter) => '<c:catAx><c:axId val="500"/><c:scaling><c:orientation val="' . ($inverter ? 'maxMin' : 'minMax') . '"/></c:scaling><c:delete val="0"/><c:axPos val="' . $pos . '"/>'
            . '<c:numFmt formatCode="General" sourceLinked="0"/><c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/>'
            . '<c:spPr><a:ln w="' . Pptx::emu(1) . '"><a:solidFill><a:srgbClr val="CBD5E1"/></a:solidFill></a:ln></c:spPr>' . self::texto((float) ($g['tamEixo'] ?? 10), '475569')
            . '<c:crossAx val="600"/><c:crosses val="autoZero"/><c:auto val="1"/><c:lblAlgn val="ctr"/><c:lblOffset val="100"/><c:noMultiLvlLbl val="0"/></c:catAx>';
        $eixoVal = static fn (string $pos, bool $mostrar) => '<c:valAx><c:axId val="600"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:delete val="' . ($mostrar ? 0 : 1) . '"/><c:axPos val="' . $pos . '"/>'
            . ($mostrar ? $grade : '') . '<c:numFmt formatCode="' . Pptx::x($g['formatoEixo'] ?? '#,##0') . '" sourceLinked="0"/><c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/>'
            . $semLinha . self::texto(9, '94A3B8') . '<c:crossAx val="500"/><c:crosses val="autoZero"/><c:crossBetween val="between"/></c:valAx>';

        $plot = match ($tipo) {
            'barra', 'coluna' => '<c:barChart><c:barDir val="' . ($tipo === 'barra' ? 'bar' : 'col') . '"/><c:grouping val="clustered"/><c:varyColors val="0"/>' . $series
                . '<c:gapWidth val="' . (int) ($g['espaco'] ?? 55) . '"/>' . (count($g['series']) > 1 ? '<c:overlap val="-8"/>' : '') . '<c:axId val="500"/><c:axId val="600"/></c:barChart>'
                . $eixoCat($tipo === 'barra' ? 'l' : 'b', $tipo === 'barra') . $eixoVal($tipo === 'barra' ? 't' : 'l', $g['eixo'] ?? ($tipo === 'coluna')),
            'linha' => '<c:lineChart><c:grouping val="standard"/><c:varyColors val="0"/>' . $series . '<c:marker val="1"/><c:axId val="500"/><c:axId val="600"/></c:lineChart>'
                . $eixoCat('b', false) . $eixoVal('l', $g['eixo'] ?? true),
            default => '<c:doughnutChart><c:varyColors val="1"/>' . $series . '<c:firstSliceAng val="0"/><c:holeSize val="' . (int) ($g['furo'] ?? 64) . '"/></c:doughnutChart>',
        };

        $legenda = !empty($g['legenda'])
            ? '<c:legend><c:legendPos val="' . ($g['posLegenda'] ?? 't') . '"/><c:overlay val="0"/>' . self::texto(10, '475569') . '</c:legend>'
            : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<c:date1904 val="0"/><c:lang val="pt-BR"/><c:roundedCorners val="0"/>'
            . '<c:chart><c:autoTitleDeleted val="1"/><c:plotArea><c:layout/>' . $plot . $semLinha . '</c:plotArea>' . $legenda
            . '<c:plotVisOnly val="1"/><c:dispBlanksAs val="gap"/></c:chart>'
            . $semLinha . self::texto(10, '475569')
            . '<c:externalData r:id="rId1"><c:autoUpdate val="0"/></c:externalData></c:chartSpace>';
    }

    /** Planilha .xlsx minima com os dados do grafico (para "Editar dados" no PowerPoint). */
    public static function planilha(array $g): string
    {
        $linhas = '<row r="1"><c r="A1" t="inlineStr"><is><t></t></is></c>';
        foreach ($g['series'] as $i => $s) {
            $linhas .= '<c r="' . self::coluna($i) . '1" t="inlineStr"><is><t>' . Pptx::x((string) $s[0]) . '</t></is></c>';
        }
        $linhas .= '</row>';

        foreach (array_values($g['categorias']) as $k => $cat) {
            $r = $k + 2;
            $linhas .= '<row r="' . $r . '"><c r="A' . $r . '" t="inlineStr"><is><t>' . Pptx::x((string) $cat) . '</t></is></c>';

            foreach ($g['series'] as $i => $s) {
                $v = array_values($s[1])[$k] ?? null;

                if ($v !== null && $v !== '') {
                    $linhas .= '<c r="' . self::coluna($i) . $r . '"><v>' . Pptx::x((string) $v) . '</v></c>';
                }
            }

            $linhas .= '</row>';
        }

        $tmp = tempnam(sys_get_temp_dir(), 'neoxl');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Planilha1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $linhas . '</sheetData></worksheet>');
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }
}
