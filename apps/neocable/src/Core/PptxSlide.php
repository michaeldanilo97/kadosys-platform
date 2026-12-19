<?php

declare(strict_types=1);

namespace Neo\Core;

/** Um slide: formas, textos, tabelas e graficos em ordem de desenho. */
final class PptxSlide
{
    /** @var array<int, string> */
    private array $formas = [];
    private int $id = 1;
    /** @var array<string, array> rId => definicao do grafico */
    public array $graficos = [];
    /** Gradiente do fundo: [cor1, cor2, angulo] */
    private ?array $gradiente = null;

    public function __construct(public readonly int $numero, private readonly string $fundo)
    {
    }

    public function fundoGradiente(string $de, string $ate, int $angulo = 90): self
    {
        $this->gradiente = [$de, $ate, $angulo];

        return $this;
    }

    private function proximoId(): int
    {
        return ++$this->id;
    }

    private static function xfrm(float $x, float $y, float $w, float $h, float $rot = 0): string
    {
        return '<a:xfrm' . ($rot != 0 ? ' rot="' . (int) round($rot * 60000) . '"' : '') . '><a:off x="' . Pptx::emu($x) . '" y="' . Pptx::emu($y) . '"/><a:ext cx="' . Pptx::emu(max(0, $w)) . '" cy="' . Pptx::emu(max(0, $h)) . '"/></a:xfrm>';
    }

    /** Cor: "RRGGBB" ou "RRGGBB@40" (40% de opacidade). */
    public static function cor(string $c): string
    {
        [$hex, $alfa] = array_pad(explode('@', $c), 2, null);

        return '<a:srgbClr val="' . strtoupper($hex) . '">' . ($alfa !== null ? '<a:alpha val="' . ((int) $alfa * 1000) . '"/>' : '') . '</a:srgbClr>';
    }

    public static function preenchimento(?string $cor, ?array $gradiente = null): string
    {
        if ($gradiente !== null) {
            [$de, $ate, $angulo] = $gradiente + [2 => 0];

            return '<a:gradFill rotWithShape="1"><a:gsLst><a:gs pos="0">' . self::cor($de) . '</a:gs><a:gs pos="100000">' . self::cor($ate) . '</a:gs></a:gsLst><a:lin ang="' . ((int) $angulo * 60000) . '" scaled="0"/></a:gradFill>';
        }

        return $cor === null ? '<a:noFill/>' : '<a:solidFill>' . self::cor($cor) . '</a:solidFill>';
    }

    private static function linha(?string $cor, float $largura = 1, bool $tracejada = false): string
    {
        if ($cor === null) {
            return '<a:ln><a:noFill/></a:ln>';
        }

        return '<a:ln w="' . Pptx::emu($largura) . '" cap="rnd"><a:solidFill>' . self::cor($cor) . '</a:solidFill>' . ($tracejada ? '<a:prstDash val="dash"/>' : '') . '<a:round/></a:ln>';
    }

    /**
     * Retangulo (ou outra forma pronta) com preenchimento, borda e sombra.
     * Opcoes: borda, bordaLargura, raio (0-50, % do menor lado), sombra (bool), gradiente [de, ate, ang], forma, rot.
     */
    public function forma(float $x, float $y, float $w, float $h, ?string $cor, array $o = []): self
    {
        $prst = $o['forma'] ?? (isset($o['raio']) ? 'roundRect' : 'rect');
        $av = $prst === 'roundRect' ? '<a:avLst><a:gd name="adj" fmla="val ' . (int) (($o['raio'] ?? 10) * 1000) . '"/></a:avLst>' : '<a:avLst/>';
        $sombra = !empty($o['sombra'])
            ? '<a:effectLst><a:outerShdw blurRad="' . Pptx::emu(18) . '" dist="' . Pptx::emu(4) . '" dir="5400000" algn="t" rotWithShape="0"><a:srgbClr val="0F172A"><a:alpha val="' . (int) ($o['sombraAlfa'] ?? 10) * 1000 . '"/></a:srgbClr></a:outerShdw></a:effectLst>'
            : '';
        $id = $this->proximoId();
        $this->formas[] = '<p:sp><p:nvSpPr><p:cNvPr id="' . $id . '" name="Forma ' . $id . '"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr><p:spPr>' . self::xfrm($x, $y, $w, $h, (float) ($o['rot'] ?? 0))
            . '<a:prstGeom prst="' . $prst . '">' . $av . '</a:prstGeom>' . self::preenchimento($cor, $o['gradiente'] ?? null)
            . self::linha($o['borda'] ?? null, (float) ($o['bordaLargura'] ?? 1), (bool) ($o['tracejada'] ?? false)) . $sombra . '</p:spPr></p:sp>';

        return $this;
    }

    /** Elipse. */
    public function elipse(float $x, float $y, float $w, float $h, ?string $cor, array $o = []): self
    {
        return $this->forma($x, $y, $w, $h, $cor, ['forma' => 'ellipse'] + $o);
    }

    /**
     * Curva (cabo) por pontos de Bezier cubica: [[x,y], [c1x,c1y,c2x,c2y,x,y], ...] em px da tela.
     */
    public function curva(array $pontos, string $cor, float $largura = 2): self
    {
        $todos = [];
        foreach ($pontos as $p) {
            for ($i = 0; $i < count($p); $i += 2) {
                $todos[] = [$p[$i], $p[$i + 1]];
            }
        }

        $minX = min(array_column($todos, 0));
        $minY = min(array_column($todos, 1));
        $maxX = max(array_column($todos, 0));
        $maxY = max(array_column($todos, 1));
        $w = max(1, $maxX - $minX);
        $h = max(1, $maxY - $minY);
        $pt = static fn (float $px, float $py): string => '<a:pt x="' . Pptx::emu($px - $minX) . '" y="' . Pptx::emu($py - $minY) . '"/>';
        $caminho = '';

        foreach ($pontos as $i => $p) {
            $caminho .= $i === 0
                ? '<a:moveTo>' . $pt($p[0], $p[1]) . '</a:moveTo>'
                : '<a:cubicBezTo>' . $pt($p[0], $p[1]) . $pt($p[2], $p[3]) . $pt($p[4], $p[5]) . '</a:cubicBezTo>';
        }

        $id = $this->proximoId();
        $this->formas[] = '<p:sp><p:nvSpPr><p:cNvPr id="' . $id . '" name="Cabo ' . $id . '"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr><p:spPr>' . self::xfrm($minX, $minY, $w, $h)
            . '<a:custGeom><a:avLst/><a:gdLst/><a:ahLst/><a:cxnLst/><a:rect l="0" t="0" r="r" b="b"/><a:pathLst><a:path w="' . Pptx::emu($w) . '" h="' . Pptx::emu($h) . '" fill="none">' . $caminho . '</a:path></a:pathLst></a:custGeom>'
            . '<a:noFill/>' . self::linha($cor, $largura) . '</p:spPr></p:sp>';

        return $this;
    }

    /** Linha reta. */
    public function reta(float $x1, float $y1, float $x2, float $y2, string $cor, float $largura = 1, bool $tracejada = false): self
    {
        $id = $this->proximoId();
        $flip = ($x2 < $x1 ? ' flipH="1"' : '') . ($y2 < $y1 ? ' flipV="1"' : '');
        $xfrm = self::xfrm(min($x1, $x2), min($y1, $y2), abs($x2 - $x1), abs($y2 - $y1));
        $xfrm = str_replace('<a:xfrm', '<a:xfrm' . $flip, $xfrm);
        $this->formas[] = '<p:cxnSp><p:nvCxnSpPr><p:cNvPr id="' . $id . '" name="Linha ' . $id . '"/><p:cNvCxnSpPr/><p:nvPr/></p:nvCxnSpPr><p:spPr>' . $xfrm
            . '<a:prstGeom prst="line"><a:avLst/></a:prstGeom>' . self::linha($cor, $largura, $tracejada) . '</p:spPr></p:cxnSp>';

        return $this;
    }

    /**
     * Caixa de texto. $texto: string (quebra de linha = novo paragrafo) ou lista de paragrafos;
     * cada paragrafo: string ou lista de trechos [texto, opcoes].
     * Opcoes: tam, cor, negrito, fonte, alinha (l|ctr|r), vertical (t|ctr|b), espaco (letras), italico,
     * fundo, borda, raio, margem, entrelinhas (%), marcador (bool), maiusculas.
     */
    public function texto(float $x, float $y, float $w, float $h, string|array $texto, array $o = []): self
    {
        $paragrafos = is_string($texto) ? explode("\n", $texto) : $texto;
        $corpo = '';

        foreach ($paragrafos as $par) {
            $trechos = is_string($par) ? [[$par, []]] : $par;
            $po = is_array($par) && isset($par['_p']) ? $par['_p'] : [];
            unset($trechos['_p']);
            $alinha = $po['alinha'] ?? $o['alinha'] ?? 'l';
            $marcador = $po['marcador'] ?? $o['marcador'] ?? false;
            $pPr = '<a:pPr algn="' . $alinha . '"' . ($marcador ? ' marL="' . Pptx::emu(18) . '" indent="-' . Pptx::emu(18) . '"' : '') . '>'
                . (isset($o['entrelinhas']) ? '<a:lnSpc><a:spcPct val="' . ((int) $o['entrelinhas'] * 1000) . '"/></a:lnSpc>' : '')
                . (isset($po['antes']) || isset($o['antes']) ? '<a:spcBef><a:spcPts val="' . ((int) ($po['antes'] ?? $o['antes']) * 100) . '"/></a:spcBef>' : '')
                . ($marcador ? '<a:buClr>' . self::cor($o['corMarcador'] ?? '0D9488') . '</a:buClr><a:buFont typeface="Arial"/><a:buChar char="•"/>' : '<a:buNone/>')
                . '</a:pPr>';
            $runs = '';

            foreach ($trechos as $t) {
                [$txt, $ro] = is_string($t) ? [$t, []] : [$t[0], $t[1] ?? []];
                $ro += $o;
                $runs .= '<a:r><a:rPr lang="pt-BR" sz="' . (int) round(($ro['tam'] ?? 14) * 100) . '"' . (!empty($ro['negrito']) ? ' b="1"' : ' b="0"') . (!empty($ro['italico']) ? ' i="1"' : '')
                    . (isset($ro['espaco']) ? ' spc="' . (int) ($ro['espaco'] * 100) . '"' : '') . (!empty($ro['maiusculas']) ? ' cap="all"' : '') . ' dirty="0">'
                    . '<a:solidFill>' . self::cor($ro['cor'] ?? '0F172A') . '</a:solidFill>'
                    . '<a:latin typeface="' . Pptx::x($ro['fonte'] ?? 'Segoe UI') . '"/><a:cs typeface="' . Pptx::x($ro['fonte'] ?? 'Segoe UI') . '"/></a:rPr><a:t>' . Pptx::x((string) $txt) . '</a:t></a:r>';
            }

            $corpo .= '<a:p>' . $pPr . $runs . '<a:endParaRPr lang="pt-BR" sz="' . (int) round(($o['tam'] ?? 14) * 100) . '" dirty="0"/></a:p>';
        }

        $m = Pptx::emu((float) ($o['margem'] ?? 0));
        $prst = isset($o['raio']) ? 'roundRect' : 'rect';
        $av = isset($o['raio']) ? '<a:avLst><a:gd name="adj" fmla="val ' . (int) ($o['raio'] * 1000) . '"/></a:avLst>' : '<a:avLst/>';
        $id = $this->proximoId();
        $this->formas[] = '<p:sp><p:nvSpPr><p:cNvPr id="' . $id . '" name="Texto ' . $id . '"/><p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr><p:spPr>' . self::xfrm($x, $y, $w, $h)
            . '<a:prstGeom prst="' . $prst . '">' . $av . '</a:prstGeom>' . self::preenchimento($o['fundo'] ?? null) . self::linha($o['borda'] ?? null) . '</p:spPr>'
            . '<p:txBody><a:bodyPr wrap="square" lIns="' . $m . '" tIns="' . $m . '" rIns="' . $m . '" bIns="' . $m . '" anchor="' . ($o['vertical'] ?? 't') . '" rtlCol="0">'
            . (!empty($o['encolher']) ? '<a:normAutofit/>' : '<a:noAutofit/>') . '</a:bodyPr><a:lstStyle/>' . $corpo . '</p:txBody></p:sp>';

        return $this;
    }

    /**
     * Tabela. $colunas: [[titulo, largura px, alinha]], $linhas: lista de celulas (string ou [texto, opcoes]).
     * Opcoes: tam, altura (linha), cabecalhoFundo, cabecalhoCor, zebra, borda, destaque (indice de linha).
     */
    public function tabela(float $x, float $y, array $colunas, array $linhas, array $o = []): self
    {
        $altura = (float) ($o['altura'] ?? 30);
        $tam = (float) ($o['tam'] ?? 11);
        $grade = '';
        $larguraTotal = 0;

        foreach ($colunas as $c) {
            $grade .= '<a:gridCol w="' . Pptx::emu($c[1]) . '"/>';
            $larguraTotal += $c[1];
        }

        $margem = Pptx::emu((float) ($o['margem'] ?? 8));
        $celula = static function (string $txt, array $co, array $col) use ($tam, $margem): string {
            $borda = '<a:lnL w="0"><a:noFill/></a:lnL><a:lnR w="0"><a:noFill/></a:lnR><a:lnT w="0"><a:noFill/></a:lnT>'
                . '<a:lnB w="' . Pptx::emu(1) . '"><a:solidFill>' . PptxSlide::cor($co['linha'] ?? 'E2E8F0') . '</a:solidFill></a:lnB>';

            return '<a:tc><a:txBody><a:bodyPr/><a:lstStyle/><a:p><a:pPr algn="' . ($co['alinha'] ?? $col[2] ?? 'l') . '"/><a:r><a:rPr lang="pt-BR" sz="' . (int) round(($co['tam'] ?? $tam) * 100) . '" b="' . (!empty($co['negrito']) ? '1' : '0') . '" dirty="0">'
                . '<a:solidFill>' . PptxSlide::cor($co['cor'] ?? '334155') . '</a:solidFill><a:latin typeface="' . Pptx::x($co['fonte'] ?? 'Segoe UI') . '"/></a:rPr><a:t>' . Pptx::x($txt) . '</a:t></a:r></a:p></a:txBody>'
                . '<a:tcPr marL="' . $margem . '" marR="' . $margem . '" marT="' . Pptx::emu(3) . '" marB="' . Pptx::emu(3) . '" anchor="ctr">' . $borda
                . PptxSlide::preenchimento($co['fundo'] ?? null) . '</a:tcPr></a:tc>';
        };

        $tr = '<a:tr h="' . Pptx::emu($altura) . '">';
        foreach ($colunas as $c) {
            $tr .= $celula((string) $c[0], ['negrito' => true, 'cor' => $o['cabecalhoCor'] ?? 'FFFFFF', 'fundo' => $o['cabecalhoFundo'] ?? '0B1F2A', 'tam' => $tam - 0.5, 'linha' => $o['cabecalhoFundo'] ?? '0B1F2A', 'fonte' => 'Segoe UI Semibold'], $c);
        }
        $tr .= '</a:tr>';

        foreach ($linhas as $i => $l) {
            $destaque = isset($o['destaque']) && $o['destaque'] === $i;
            $tr .= '<a:tr h="' . Pptx::emu($altura) . '">';

            foreach (array_values($l) as $j => $cel) {
                [$txt, $co] = is_array($cel) ? [$cel[0], $cel[1] ?? []] : [$cel, []];
                $co += ['fundo' => $destaque ? ($o['destaqueFundo'] ?? 'E6F6F4') : (!empty($o['zebra']) && $i % 2 === 1 ? 'F8FAFC' : 'FFFFFF')];

                if ($destaque) {
                    $co += ['negrito' => true, 'cor' => '0F172A'];
                }

                $tr .= $celula((string) $txt, $co, $colunas[$j] ?? ['', 0, 'l']);
            }

            $tr .= '</a:tr>';
        }

        $id = $this->proximoId();
        $this->formas[] = '<p:graphicFrame><p:nvGraphicFramePr><p:cNvPr id="' . $id . '" name="Tabela ' . $id . '"/><p:cNvGraphicFramePr><a:graphicFrameLocks noGrp="1"/></p:cNvGraphicFramePr><p:nvPr/></p:nvGraphicFramePr>'
            . '<p:xfrm><a:off x="' . Pptx::emu($x) . '" y="' . Pptx::emu($y) . '"/><a:ext cx="' . Pptx::emu($larguraTotal) . '" cy="' . Pptx::emu($altura * (count($linhas) + 1)) . '"/></p:xfrm>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/table"><a:tbl><a:tblPr firstRow="1" bandRow="1"/><a:tblGrid>' . $grade . '</a:tblGrid>' . $tr . '</a:tbl></a:graphicData></a:graphic></p:graphicFrame>';

        return $this;
    }

    /**
     * Grafico nativo. $g: tipo (barra|coluna|linha|rosca), categorias, series [[nome, valores, cor]],
     * formato (codigo de numero dos rotulos), rotulos (bool), legenda (bool), eixo (bool), cores (rosca), formatoEixo.
     */
    public function grafico(float $x, float $y, float $w, float $h, array $g): self
    {
        $rid = 'rId' . (count($this->graficos) + 2);
        $this->graficos[$rid] = $g;
        $id = $this->proximoId();
        $this->formas[] = '<p:graphicFrame><p:nvGraphicFramePr><p:cNvPr id="' . $id . '" name="Gráfico ' . $id . '"/><p:cNvGraphicFramePr/><p:nvPr/></p:nvGraphicFramePr>'
            . '<p:xfrm><a:off x="' . Pptx::emu($x) . '" y="' . Pptx::emu($y) . '"/><a:ext cx="' . Pptx::emu($w) . '" cy="' . Pptx::emu($h) . '"/></p:xfrm>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart"><c:chart xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" r:id="' . $rid . '"/></a:graphicData></a:graphic></p:graphicFrame>';

        return $this;
    }

    public function xml(): string
    {
        $fundo = '<p:bg><p:bgPr>' . self::preenchimento($this->fundo, $this->gradiente) . '<a:effectLst/></p:bgPr></p:bg>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<p:sld xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
            . '<p:cSld>' . $fundo . '<p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            . implode('', $this->formas) . '</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';
    }
}
