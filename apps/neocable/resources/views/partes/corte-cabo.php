<?php
/*
 * Corte (secao transversal) dos tipos de cabo, alternando na tela de acesso.
 * Camadas conforme informado pela NeoCable:
 *   Multiplexado: isolado em XLPE.
 *   Protegido: simples = XLPE; dupla = semicondutora + XLPE;
 *              tripla = semicondutora + XLPE + HDPE.
 *   Flexivel: HEPR + PVC.
 *   Nus: CA, CAA e CAL.
 * Cada material tem sempre a mesma cor (desenho e legenda).
 */

// cor de cada material (anel) e preenchimento dos fios
$materiais = [
    'semi' => ['Semicondutora', '#5B6B82'],
    'xlpe' => ['XLPE', '#2DD4BF'],
    'hdpe' => ['HDPE', '#0EA5E9'],
    'hepr' => ['HEPR', '#A78BFA'],
    'pvc' => ['PVC', '#94A3B8'],
];

/** Posicoes de fios encordoados (1 + 6 + 12 + 18...) ate $camadas coroas. */
$encordoar = static function (int $camadas, float $passo): array {
    $fios = [[0.0, 0.0, 0]];

    for ($c = 1; $c <= $camadas; $c++) {
        $n = 6 * $c;

        for ($i = 0; $i < $n; $i++) {
            $a = 2 * M_PI * $i / $n + ($c % 2 === 0 ? M_PI / $n : 0);
            $fios[] = [$c * $passo * cos($a), $c * $passo * sin($a), $c];
        }
    }

    return $fios;
};

/** Fios desenhados em (cx, cy); $metal(coroa) devolve o gradiente do fio. */
$fiosSvg = static function (float $cx, float $cy, int $camadas, float $passo, callable $metal) use ($encordoar): string {
    $s = '';

    foreach ($encordoar($camadas, $passo) as $k => [$x, $y, $coroa]) {
        $s .= '<circle cx="' . round($cx + $x, 2) . '" cy="' . round($cy + $y, 2) . '" r="' . round($passo / 2 - 0.4, 2) . '" fill="url(#corte-' . $metal($coroa) . ')" style="--i:' . $k . '"/>';
    }

    return $s;
};

$anel = static fn (float $r, string $cor, float $cx = 110, float $cy = 110): string =>
    '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="' . $cor . '"/>';
$aluminio = static fn (): string => 'aluminio';

$tipos = [];

// Multiplexado: tres condutores isolados em XLPE
$nucleos = '';
foreach ([-90, 30, 150] as $grau) {
    $a = deg2rad($grau);
    [$cx, $cy] = [110 + 46 * cos($a), 110 + 46 * sin($a)];
    $nucleos .= $anel(37, $materiais['xlpe'][1], $cx, $cy) . $anel(27, '#0B1424', $cx, $cy) . $fiosSvg($cx, $cy, 1, 17, $aluminio);
}
$tipos[] = ['Multiplexado', 'condutores isolados', $nucleos, [['Isolação', 'xlpe']], false];

// Protegido: camada simples, dupla e tripla
$tipos[] = ['Protegido', 'camada simples',
    $anel(84, $materiais['xlpe'][1]) . $anel(50, '#0B1424'),
    [['Camada', 'xlpe']], true];
$tipos[] = ['Protegido', 'camada dupla',
    $anel(86, $materiais['xlpe'][1]) . $anel(58, $materiais['semi'][1]) . $anel(50, '#0B1424'),
    [['1ª camada', 'semi'], ['2ª camada', 'xlpe']], true];
$tipos[] = ['Protegido', 'camada tripla',
    $anel(88, $materiais['hdpe'][1]) . $anel(74, $materiais['xlpe'][1]) . $anel(56, $materiais['semi'][1]) . $anel(50, '#0B1424'),
    [['1ª camada', 'semi'], ['2ª camada', 'xlpe'], ['3ª camada', 'hdpe']], true];

// Flexivel: muitos fios finos, HEPR e PVC
$tipos[] = ['Cabo flexível', 'fios finos',
    $anel(88, $materiais['pvc'][1]) . $anel(70, $materiais['hepr'][1]) . $anel(54, '#0B1424') . '<g class="corte-fios">' . $fiosSvg(110, 110, 4, 12.2, static fn (): string => 'cobre') . '</g>',
    [['Isolação', 'hepr'], ['Cobertura', 'pvc']], null];

// Nus
$tipos[] = ['Cabo nu', 'CA', '', [['Condutor', 'CA · alumínio']], 'aluminio'];
$tipos[] = ['Cabo nu', 'CAA', '', [['Alma', 'aço'], ['Coroas', 'alumínio']], 'caa'];
$tipos[] = ['Cabo nu', 'CAL', '', [['Condutor', 'CAL · liga de alumínio']], 'liga'];
?>
<div class="corte" data-corte aria-hidden="true">
    <svg viewBox="0 0 220 220">
        <defs>
            <radialGradient id="corte-cobre" cx="40%" cy="35%" r="70%"><stop offset="0" stop-color="#FDE68A"/><stop offset=".45" stop-color="#F59E0B"/><stop offset="1" stop-color="#B45309"/></radialGradient>
            <radialGradient id="corte-aluminio" cx="40%" cy="35%" r="70%"><stop offset="0" stop-color="#F8FAFC"/><stop offset=".55" stop-color="#CBD5E1"/><stop offset="1" stop-color="#64748B"/></radialGradient>
            <radialGradient id="corte-liga" cx="40%" cy="35%" r="70%"><stop offset="0" stop-color="#F0F9FF"/><stop offset=".55" stop-color="#BAE6FD"/><stop offset="1" stop-color="#5B7A95"/></radialGradient>
            <radialGradient id="corte-aco" cx="40%" cy="35%" r="70%"><stop offset="0" stop-color="#CBD5E1"/><stop offset=".5" stop-color="#64748B"/><stop offset="1" stop-color="#1E293B"/></radialGradient>
            <linearGradient id="corte-capa" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#0EA5E9"/><stop offset="1" stop-color="#0D9488"/></linearGradient>
        </defs>
        <circle class="corte-energia" cx="110" cy="110" r="104"/>
        <?php foreach ($tipos as $t => [$nome, $variante, $camadas, $legenda, $condutor]): ?>
            <g class="corte-tipo<?= $t === 0 ? ' ativo' : '' ?>" data-corte-tipo>
                <?= $camadas ?>
                <?php if ($condutor === true): ?>
                    <g class="corte-fios"><?= $fiosSvg(110, 110, 2, 18.6, $aluminio) ?></g>
                <?php elseif (is_string($condutor)): ?>
                    <g class="corte-fios"><?= $fiosSvg(110, 110, 3, 24.4, static fn (int $c): string => $condutor === 'caa' ? ($c <= 1 ? 'aco' : 'aluminio') : $condutor) ?></g>
                <?php endif; ?>
            </g>
        <?php endforeach; ?>
    </svg>
    <div class="corte-info">
        <?php foreach ($tipos as $t => [$nome, $variante, $camadas, $legenda]): ?>
            <div class="corte-ficha<?= $t === 0 ? ' ativo' : '' ?>" data-corte-ficha>
                <strong><?= $nome ?> <span><?= $variante ?></span></strong>
                <ul class="corte-legenda">
                    <?php foreach ($legenda as [$rotulo, $material]): ?>
                        <?php $cor = $materiais[$material][1] ?? match ($material) { 'aço' => '#64748B', default => '#CBD5E1' }; ?>
                        <li style="--cor:<?= $cor ?>"><b><?= $rotulo ?></b> <?= $materiais[$material][0] ?? $material ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </div>
</div>
