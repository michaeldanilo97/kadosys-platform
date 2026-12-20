<?php
/** Gradientes e helpers comuns das cenas. $fios(cx, cy, aneis, raio, corCentro, corAneis[]) desenha o corte de um cabo encordoado. */
$fios = static function (float $cx, float $cy, int $aneis, float $s, array $cores): string {
    $out = '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $s . '" fill="' . $cores[0] . '" stroke="#475569" stroke-width="0.8"/>';
    for ($k = 1; $k <= $aneis; $k++) {
        $n = 6 * $k;
        $r = 2 * $s * $k;
        $cor = $cores[min($k, count($cores) - 1)];
        for ($i = 0; $i < $n; $i++) {
            $a = 2 * M_PI * $i / $n;
            $out .= '<circle cx="' . round($cx + $r * cos($a), 2) . '" cy="' . round($cy + $r * sin($a), 2) . '" r="' . $s . '" fill="' . $cor . '" stroke="#475569" stroke-width="0.8"/>';
        }
    }
    return $out;
};
/** Ponto na curva quadratica P0-C-P2 em t. */
$bez = static fn (array $p0, array $c, array $p2, float $t): array => [
    (1 - $t) ** 2 * $p0[0] + 2 * (1 - $t) * $t * $c[0] + $t ** 2 * $p2[0],
    (1 - $t) ** 2 * $p0[1] + 2 * (1 - $t) * $t * $c[1] + $t ** 2 * $p2[1],
];
?>
<defs>
    <linearGradient id="gCeu" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#38BDF8"/><stop offset="1" stop-color="#E0F2FE"/></linearGradient>
    <linearGradient id="gChao" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#84CC16"/><stop offset="1" stop-color="#4D7C0F"/></linearGradient>
    <linearGradient id="gPoste" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#9CA3AF"/><stop offset=".45" stop-color="#E5E7EB"/><stop offset="1" stop-color="#6B7280"/></linearGradient>
    <linearGradient id="gMadeira" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#A16207"/><stop offset="1" stop-color="#713F12"/></linearGradient>
    <linearGradient id="gParede" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#CBD5E1"/><stop offset="1" stop-color="#94A3B8"/></linearGradient>
    <linearGradient id="gPainel" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#1E3A8A"/><stop offset=".5" stop-color="#2563EB"/><stop offset="1" stop-color="#1E40AF"/></linearGradient>
    <radialGradient id="gLuz"><stop offset="0" stop-color="#FEF08A" stop-opacity=".9"/><stop offset="1" stop-color="#FEF08A" stop-opacity="0"/></radialGradient>
    <filter id="fSombra" x="-20%" y="-20%" width="140%" height="140%"><feDropShadow dx="0" dy="6" stdDeviation="8" flood-color="#0F172A" flood-opacity=".25"/></filter>
</defs>
