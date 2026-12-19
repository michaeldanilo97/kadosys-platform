<?php

declare(strict_types=1);

namespace Neo\Core;

/**
 * Graficos em SVG gerados no servidor (sem biblioteca externa). Os numeros
 * exibidos sao os exatos do banco; float so e usado para posicionar.
 * Cores pelos papeis do CSS (--serie-1, --serie-2, --serie-ant, --mapa-*),
 * com tema claro e escuro.
 */
final class Grafico
{
    private static int $seq = 0;

    private const MESES = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    /** "R$ 1,2 mi" para eixos e rotulos curtos. */
    public static function curto(float $v): string
    {
        $abs = abs($v);

        return match (true) {
            $abs >= 1e9 => number_format($v / 1e9, 1, ',', '.') . ' bi',
            $abs >= 1e6 => number_format($v / 1e6, 1, ',', '.') . ' mi',
            $abs >= 1e3 => number_format($v / 1e3, 0, ',', '.') . ' mil',
            default => number_format($v, 0, ',', '.'),
        };
    }

    public static function rotuloMes(string $ym): string
    {
        return self::MESES[(int) substr($ym, 5, 2)] . '/' . substr($ym, 2, 2);
    }

    /** Meses de $de a $ate ('YYYY-MM'). @return array<int, string> */
    public static function meses(string $de, string $ate): array
    {
        $saida = [];
        $d = new \DateTimeImmutable(substr($de, 0, 7) . '-01');
        $fim = substr($ate, 0, 7);

        while ($d->format('Y-m') <= $fim && count($saida) < 240) {
            $saida[] = $d->format('Y-m');
            $d = $d->modify('+1 month');
        }

        return $saida;
    }

    /**
     * Linhas mensais (uma escala so: R$). Cada serie: rotulo, classe CSS,
     * valores por mes ('YYYY-MM' => decimal) e se e tracejada.
     * @param array<int, string> $meses
     * @param array<int, array{rotulo:string, classe:string, valores:array<string, ?string>, tracejada?:bool}> $series
     */
    public static function linhas(array $meses, array $series, string $titulo): string
    {
        if ($meses === []) {
            return '<p class="vazio-texto">Sem dados no período.</p>';
        }

        $w = 880;
        $h = 260;
        [$ml, $mr, $mt, $mb] = [64, 16, 14, 30];
        $max = 0.0;

        foreach ($series as $s) {
            foreach ($s['valores'] as $v) {
                $max = max($max, (float) $v);
            }
        }

        $max = $max > 0 ? self::teto($max) : 1.0;
        $n = count($meses);
        $x = static fn (int $i): float => $ml + ($n === 1 ? ($w - $ml - $mr) / 2 : $i * ($w - $ml - $mr) / ($n - 1));
        $y = static fn (float $v): float => $mt + ($h - $mt - $mb) * (1 - $v / $max);
        $abertura = '<svg class="grafico" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . View::e($titulo) . '">';
        $svg = '';

        for ($g = 0; $g <= 4; $g++) {
            $v = $max * $g / 4;
            $yy = round($y($v), 1);
            $svg .= '<line class="grade" x1="' . $ml . '" x2="' . ($w - $mr) . '" y1="' . $yy . '" y2="' . $yy . '"/>'
                . '<text class="eixo" x="' . ($ml - 8) . '" y="' . ($yy + 4) . '" text-anchor="end">' . self::curto($v) . '</text>';
        }

        $passo = (int) max(1, ceil($n / 12));

        foreach ($meses as $i => $m) {
            if ($i % $passo === 0 || ($i === $n - 1 && ($n - 1) % $passo > intdiv($passo, 2))) {
                $svg .= '<text class="eixo" x="' . round($x($i), 1) . '" y="' . ($h - 8) . '" text-anchor="' . ($n > 1 && $i === $n - 1 ? 'end' : 'middle') . '">' . self::rotuloMes($m) . '</text>';
            }
        }

        $base = round($y(0.0), 1);
        $defs = '';
        $areas = '';
        $linhas = '';
        $marcas = '';
        $pulsos = '';
        $dicas = [];

        foreach ($series as $k => $s) {
            $pontos = [];
            $tracejada = !empty($s['tracejada']);

            foreach ($meses as $i => $m) {
                $v = $s['valores'][$m] ?? null;
                // mes sem movimento: zero (nao interpola)
                $v ??= '0';
                $px = round($x($i), 1);
                $py = round($y((float) $v), 1);
                $pontos[] = $px . ',' . $py;
                $marcas .= '<circle class="ponto ' . $s['classe'] . '" cx="' . $px . '" cy="' . $py . '" r="4" data-i="' . $i . '"><title>' . View::e($s['rotulo'] . ' · ' . self::rotuloMes($m) . ': R$ ' . Formato::valor($v)) . '</title></circle>';
                $dicas[$i]['s'][] = [$s['rotulo'], $s['classe'] . ($tracejada ? ' tracejada' : ''), isset($s['valores'][$m]) ? 'R$ ' . Formato::valor($s['valores'][$m]) : '—'];
            }

            if (!$tracejada) {
                // area suave sob a linha (mesma cor, quase transparente)
                $id = 'grad' . (++self::$seq);
                $defs .= '<linearGradient id="' . $id . '" class="grad ' . $s['classe'] . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0"/><stop offset="1"/></linearGradient>';
                $areas .= '<path class="area" fill="url(#' . $id . ')" d="M' . round($x(0), 1) . ',' . $base . ' L' . implode(' L', $pontos) . ' L' . round($x($n - 1), 1) . ',' . $base . ' Z"/>';
            }

            $linhas .= '<polyline class="linha ' . $s['classe'] . ($tracejada ? ' tracejada' : ' desenhar') . '" style="--ordem:' . $k . '"' . ($tracejada ? '' : ' pathLength="1"') . ' points="' . implode(' ', $pontos) . '"/>';

            if (!$tracejada) {
                // pulso de corrente percorrendo a linha (so desenho)
                $pulsos .= '<polyline class="pulso ' . $s['classe'] . '" style="--ordem:' . $k . '" pathLength="100" points="' . implode(' ', $pontos) . '" aria-hidden="true"/>';
            }
        }

        // faixas invisiveis por mes: cursor e dica ao passar o mouse
        $largura = $n === 1 ? ($w - $ml - $mr) : ($w - $ml - $mr) / ($n - 1);
        $alvos = '';

        foreach ($meses as $i => $m) {
            $dicas[$i]['m'] = self::rotuloMes($m);
            $alvos .= '<rect class="alvo" data-i="' . $i . '" x="' . round(max(0, $x($i) - $largura / 2), 1) . '" y="' . $mt . '" width="' . round($largura, 1) . '" height="' . ($h - $mt - $mb) . '"/>';
        }

        $svg = $abertura . ($defs !== '' ? '<defs>' . $defs . '</defs>' : '') . $svg . $areas
            . '<line class="cursor" x1="0" x2="0" y1="' . $mt . '" y2="' . ($h - $mb) . '"/>' . $linhas . $pulsos . $marcas . $alvos;

        $legenda = '';

        foreach ($series as $s) {
            $legenda .= '<span><i class="amostra ' . $s['classe'] . (!empty($s['tracejada']) ? ' tracejada' : '') . '"></i>' . View::e($s['rotulo']) . '</span>';
        }

        // tabela (acessibilidade e conferencia dos valores exatos)
        $tabela = '<details class="bloco tabela-grafico"><summary>Ver em tabela</summary><div class="tabela-wrap"><table class="tabela"><thead><tr><th>Mês</th>';

        foreach ($series as $s) {
            $tabela .= '<th class="num">' . View::e($s['rotulo']) . '</th>';
        }

        $tabela .= '</tr></thead><tbody>';

        foreach ($meses as $m) {
            $tabela .= '<tr><td>' . self::rotuloMes($m) . '</td>';

            foreach ($series as $s) {
                $tabela .= '<td class="num">' . (isset($s['valores'][$m]) ? 'R$ ' . Formato::valor($s['valores'][$m]) : '—') . '</td>';
            }

            $tabela .= '</tr>';
        }

        $dicasJson = json_encode(array_values($dicas), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        return '<div class="legenda">' . $legenda . '</div><div class="grafico-caixa" data-grafico data-dicas="' . View::e((string) $dicasJson) . '">' . $svg . '</svg><div class="dica" role="status" aria-live="polite" hidden></div></div>' . $tabela . '</tbody></table></div></details>';
    }

    /**
     * Minigrafico (tendencia) para os cartoes de indicador: so desenho, sem
     * numeros (os valores exatos estao no grafico mensal e na tabela).
     * @param array<int, float|string|null> $valores em ordem cronologica
     */
    public static function faisca(array $valores, string $classe): string
    {
        $valores = array_map(static fn ($v): float => (float) ($v ?? 0), array_values($valores));
        $n = count($valores);

        if ($n < 2 || max($valores) <= 0) {
            return '';
        }

        [$w, $h] = [120, 36];
        $max = max($valores);
        $pts = [];

        foreach ($valores as $i => $v) {
            $pts[] = round($i * $w / ($n - 1), 1) . ',' . round(2 + ($h - 4) * (1 - $v / $max), 1);
        }

        $id = 'fa' . (++self::$seq);

        return '<svg class="faisca" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" aria-hidden="true">'
            . '<defs><linearGradient id="' . $id . '" class="grad ' . $classe . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0"/><stop offset="1"/></linearGradient></defs>'
            . '<path class="area" fill="url(#' . $id . ')" d="M0,' . $h . ' L' . implode(' L', $pts) . ' L' . $w . ',' . $h . ' Z"/>'
            . '<polyline class="linha desenhar ' . $classe . '" pathLength="1" points="' . implode(' ', $pts) . '"/></svg>';
    }

    /**
     * Mapa do Brasil por UF, em 5 faixas de valor (cor sequencial). Clicar no
     * estado aplica o filtro da UF.
     * @param array<string, array> $porUf UF => ['valor' => ..., 'participacao' => ...]
     */
    public static function mapa(array $porUf, callable $link, string $rotuloValor): string
    {
        $mapa = require dirname(__DIR__, 2) . '/resources/mapa/brasil.php';
        $valores = array_filter(array_map(static fn ($r) => (float) $r['valor'], $porUf));
        $max = $valores === [] ? 0.0 : max($valores);
        $faixa = static fn (float $v): int => $max <= 0 || $v <= 0 ? -1 : min(4, (int) floor($v / $max * 5 - 1e-9));
        $svg = '<svg class="mapa" viewBox="' . $mapa['viewBox'] . '" role="img" aria-label="Mapa do Brasil: ' . View::e($rotuloValor) . ' por estado">';

        foreach ($mapa['estados'] as $uf => $e) {
            $r = $porUf[$uf] ?? null;
            $v = $r !== null ? (float) $r['valor'] : 0.0;
            $f = $faixa($v);
            $dica = $e['nome'] . ' (' . $uf . '): ' . ($r !== null ? 'R$ ' . Formato::valor($r['valor']) . ($r['participacao'] !== null ? ' · ' . Formato::valor($r['participacao']) . '% do total' : '') : 'sem movimento');
            $svg .= '<a href="' . View::e($link($uf)) . '"><path class="uf ' . ($f < 0 ? 'mapa-vazio' : 'mapa-' . $f) . '" d="' . $e['path'] . '"><title>' . View::e($dica) . '</title></path></a>';
        }

        $legenda = '<div class="legenda legenda-mapa"><span><i class="amostra mapa-vazio"></i>sem movimento</span>';

        for ($i = 0; $i < 5; $i++) {
            $legenda .= '<span><i class="amostra mapa-' . $i . '"></i>' . ($max > 0 ? 'até ' . self::curto($max * ($i + 1) / 5) : '') . '</span>';
        }

        return $svg . '</svg>' . $legenda . '</div><p class="credito">Mapa: SVG Maps (Victor Cazanave), <a href="https://creativecommons.org/licenses/by/4.0/" rel="noopener" target="_blank">CC BY 4.0</a>.</p>';
    }

    /** Arredonda o maximo do eixo para cima num numero "redondo". */
    private static function teto(float $v): float
    {
        $ordem = 10 ** floor(log10($v));

        foreach ([1, 1.25, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10] as $m) {
            if ($m * $ordem >= $v) {
                return $m * $ordem;
            }
        }

        return 10 * $ordem;
    }
}
