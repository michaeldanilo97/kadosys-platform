<?php
$postes = [170, 600, 1060];
$offs = [-95, -35, 95];
$topo = 82;
$vao = static function (float $x1, float $x2, float $y, float $flecha): string {
    return 'M' . $x1 . ' ' . $y . ' Q' . (($x1 + $x2) / 2) . ' ' . ($y + 2 * $flecha) . ' ' . $x2 . ' ' . $y;
};
$isolador = '<g class="g-isolador" data-alvo="isolador"><rect x="-5" y="-20" width="10" height="20" rx="2" fill="#F8FAFC" stroke="#94A3B8"/><ellipse cx="0" cy="-8" rx="12" ry="4" fill="#F8FAFC" stroke="#94A3B8"/><ellipse cx="0" cy="-16" rx="9" ry="3.5" fill="#F8FAFC" stroke="#94A3B8"/></g>';
?>
<g id="fundo">
    <rect width="1200" height="600" fill="url(#gCeu)"/>
    <g class="g-nuvens" fill="#fff" opacity=".85"><ellipse cx="320" cy="210" rx="70" ry="20"/><ellipse cx="350" cy="196" rx="40" ry="20"/><ellipse cx="880" cy="230" rx="60" ry="18"/></g>
    <path d="M0 430 Q200 360 420 420 T820 400 T1200 410 V600 H0Z" fill="#65A30D" opacity=".5"/>
    <rect y="480" width="1200" height="120" fill="url(#gChao)"/>
    <path id="rio" d="M700 480 C760 520 720 560 800 600 H1010 C960 560 1000 520 950 480 Z" fill="#38BDF8" stroke="#0EA5E9" stroke-width="3"/>
    <path d="M760 520 q20 -6 40 0 M840 560 q20 -6 40 0 M880 505 q16 -5 32 0" stroke="#E0F2FE" stroke-width="3" fill="none"/>
</g>
<g id="arvore">
    <rect x="54" y="300" width="22" height="190" rx="6" fill="#78350F"/>
    <circle cx="65" cy="250" r="70" fill="#15803D"/><circle cx="20" cy="290" r="48" fill="#16A34A"/><circle cx="110" cy="200" r="46" fill="#22C55E"/>
</g>
<g id="cruzetas">
    <?php foreach ($postes as $x): ?>
        <g data-alvo="poste"><path d="M<?= $x - 12 ?> 500 L<?= $x - 8 ?> 70 L<?= $x + 8 ?> 70 L<?= $x + 12 ?> 500 Z" fill="url(#gPoste)"/></g>
        <rect x="<?= $x - 120 ?>" y="<?= $topo + 18 ?>" width="240" height="12" rx="2" fill="url(#gMadeira)" data-alvo="cruzeta"/>
        <?php foreach ($offs as $o): ?><g transform="translate(<?= $x + $o ?> <?= $topo + 18 ?>)"><?= $isolador ?></g><?php endforeach; ?>
    <?php endforeach; ?>
</g>
<g id="condutores" fill="none">
    <?php foreach ($offs as $o):
        $ys = $topo - 2; ?>
        <path d="<?= $vao(-20, $postes[0] + $o, $ys, 26) ?>" stroke="#CBD5E1" stroke-width="5" data-alvo="cabo"/>
        <path d="<?= $vao($postes[0] + $o, $postes[1] + $o, $ys, 34) ?>" stroke="#CBD5E1" stroke-width="5" data-alvo="cabo"/>
        <path class="g-vao-rio" d="<?= $vao($postes[1] + $o, $postes[2] + $o, $ys, 40) ?>" stroke="#CBD5E1" stroke-width="5" data-alvo="cabo"/>
        <path d="<?= $vao($postes[2] + $o, 1220, $ys, 20) ?>" stroke="#CBD5E1" stroke-width="5" data-alvo="cabo"/>
    <?php endforeach; ?>
</g>
<g id="vao_rio">
    <path d="<?= $vao($postes[1], $postes[2], $topo + 16, 40) ?>" stroke="transparent" stroke-width="2" fill="none"/>
    <g class="g-selo-vao" transform="translate(830 210)"><rect x="-70" y="-20" width="140" height="40" rx="20" fill="#16A34A"/><text y="6" text-anchor="middle" class="g-selo-txt">CAA ✓</text></g>
    <text x="830" y="470" class="g-rotulo" text-anchor="middle">Vão longo sobre o rio</text>
</g>
<g class="g-nomes" transform="translate(385 205)"><rect x="-120" y="-20" width="240" height="40" rx="20" fill="#0F172A" opacity=".85"/><text y="6" text-anchor="middle" class="g-selo-txt">ex.: COCHIN · 211,3 MCM · CAA</text></g>
<g id="corte" class="g-painel" transform="translate(290 300)">
    <rect width="620" height="230" rx="18" fill="#fff" filter="url(#fSombra)"/>
    <text x="310" y="30" class="g-titulo-painel" text-anchor="middle">Toque em cada corte</text>
    <?php
    $tipos = [
        'tipo_ca' => ['CA', 'Alumínio', ['#E2E8F0', '#E2E8F0', '#E2E8F0']],
        'tipo_caa' => ['CAA', 'Alumínio + alma de aço', ['#475569', '#475569', '#E2E8F0']],
        'tipo_cal' => ['CAL', 'Liga de alumínio', ['#C7D2FE', '#C7D2FE', '#C7D2FE']],
        'tipo_acar' => ['ACAR', 'Alumínio + liga', ['#C7D2FE', '#C7D2FE', '#E2E8F0']],
    ];
    $i = 0;
    foreach ($tipos as $alvo => [$nome, $desc, $cores]): $x = 82 + $i * 152; $i++; ?>
        <g class="g-tile" data-alvo="<?= $alvo ?>">
            <rect x="<?= $x - 68 ?>" y="46" width="136" height="168" rx="14" fill="#F8FAFC" stroke="#E2E8F0" stroke-width="2"/>
            <?= $fios($x, 112, 2, 9.5, $cores) ?>
            <text x="<?= $x ?>" y="180" class="g-tile-nome" text-anchor="middle"><?= $nome ?></text>
            <text x="<?= $x ?>" y="200" class="g-rotulo" text-anchor="middle"><?= $desc ?></text>
            <g class="g-visto"><circle cx="<?= $x + 52 ?>" cy="62" r="11" fill="#16A34A"/><path d="M<?= $x + 47 ?> 62 l4 4 l7 -8" stroke="#fff" stroke-width="3" fill="none"/></g>
        </g>
    <?php endforeach; ?>
</g>
