<?php
$postes = [130, 640, 1150];
$ya = 150;
$vaos = [];
foreach ([[-40, $postes[0]], [$postes[0], $postes[1]], [$postes[1], $postes[2]], [$postes[2], 1260]] as [$a, $b]) {
    $vaos[] = [[$a + 60, $ya], [($a + $b) / 2 + 60, $ya + 60], [$b + 60, $ya]];
}
$q = static fn (array $v, float $dy): string => 'M' . $v[0][0] . ' ' . ($v[0][1] + $dy) . ' Q' . $v[1][0] . ' ' . ($v[1][1] + $dy) . ' ' . $v[2][0] . ' ' . ($v[2][1] + $dy);
?>
<g id="fundo">
    <rect width="1200" height="600" fill="url(#gCeu)"/>
    <g class="g-nuvens" fill="#fff" opacity=".85"><ellipse cx="300" cy="70" rx="70" ry="20"/><ellipse cx="330" cy="56" rx="40" ry="20"/><ellipse cx="900" cy="60" rx="60" ry="18"/></g>
    <g fill="#CBD5E1" opacity=".8"><rect x="230" y="330" width="120" height="170"/><rect x="380" y="290" width="90" height="210"/><rect x="980" y="340" width="140" height="160"/></g>
    <g fill="#E2E8F0"><rect x="250" y="350" width="22" height="22"/><rect x="300" y="350" width="22" height="22"/><rect x="250" y="400" width="22" height="22"/><rect x="400" y="320" width="18" height="22"/><rect x="430" y="320" width="18" height="22"/><rect x="1000" y="360" width="26" height="22"/><rect x="1060" y="360" width="26" height="22"/></g>
    <rect y="500" width="1200" height="100" fill="#475569"/>
    <path d="M0 548 H1200" stroke="#F8FAFC" stroke-width="4" stroke-dasharray="40 30"/>
    <rect y="494" width="1200" height="10" fill="#94A3B8"/>
</g>
<g id="arvore1">
    <rect x="512" y="300" width="20" height="200" rx="6" fill="#78350F"/>
    <circle cx="522" cy="270" r="62" fill="#15803D"/><circle cx="480" cy="300" r="40" fill="#16A34A"/><circle cx="566" cy="296" r="38" fill="#22C55E"/>
</g>
<g id="arvore2">
    <rect x="880" y="290" width="24" height="210" rx="6" fill="#78350F"/>
    <circle cx="892" cy="265" r="66" fill="#15803D"/><circle cx="846" cy="300" r="42" fill="#16A34A"/><circle cx="940" cy="300" r="40" fill="#22C55E"/>
    <g class="g-galho"><path d="M900 260 Q930 230 960 214" stroke="#78350F" stroke-width="9" stroke-linecap="round" fill="none"/><circle cx="962" cy="212" r="22" fill="#22C55E"/><circle cx="944" cy="226" r="16" fill="#16A34A"/></g>
    <g class="g-escudo" transform="translate(1040 160)"><rect x="-118" y="-18" width="236" height="36" rx="18" fill="#16A34A"/><text y="6" text-anchor="middle" class="g-selo-txt">Toque eventual: rede segue ✓</text></g>
</g>
<?php foreach ($postes as $x): ?>
    <g>
        <path d="M<?= $x - 12 ?> 500 L<?= $x - 8 ?> 110 L<?= $x + 8 ?> 110 L<?= $x + 12 ?> 500 Z" fill="url(#gPoste)"/>
        <path d="M<?= $x + 6 ?> 140 H<?= $x + 62 ?> V150" stroke="#475569" stroke-width="7" fill="none" stroke-linecap="round"/>
    </g>
<?php endforeach; ?>
<g id="placa_tensao" class="g-placa" transform="translate(640 330)"><rect x="-44" y="-26" width="88" height="52" rx="6" fill="#FACC15" stroke="#0F172A" stroke-width="3"/><text y="-4" text-anchor="middle" class="g-placa-txt">⚡ 13,8 kV</text><text y="16" text-anchor="middle" class="g-rotulo">rede</text></g>
<g id="mensageiro_g">
    <?php foreach ($vaos as $v): ?>
        <path d="<?= $q($v, 0) ?>" stroke="transparent" stroke-width="14" fill="none" data-alvo="mensageiro"/>
        <path d="<?= $q($v, 0) ?>" stroke="#1F2937" stroke-width="3" fill="none" data-alvo="mensageiro"/>
    <?php endforeach; ?>
</g>
<g id="fases_cobertas">
    <?php foreach ($vaos as $v): foreach ([24, 38, 52] as $dy): ?>
        <path d="<?= $q($v, $dy) ?>" stroke="#6B7280" stroke-width="7" fill="none" data-alvo="fase"/>
        <path d="<?= $q($v, $dy) ?>" stroke="#9CA3AF" stroke-width="2" fill="none" pointer-events="none" transform="translate(0 -2)"/>
    <?php endforeach; endforeach; ?>
    <g class="g-classe">
        <?php [$cx, $cy] = $bez($vaos[1][0], $vaos[1][1], $vaos[1][2], 0.62); ?>
        <g transform="translate(<?= round($cx) ?> <?= round($cy + 82) ?>)"><rect x="-74" y="-18" width="148" height="36" rx="18" fill="#0D9488"/><text y="6" text-anchor="middle" class="g-selo-txt">Coberto 15 kV ✓</text></g>
    </g>
</g>
<g id="espacadores">
    <?php foreach ($vaos as $v): foreach ([0.2, 0.4, 0.6, 0.8] as $t):
        [$ex, $ey] = $bez($v[0], $v[1], $v[2], $t); $ex = round($ex, 1); $ey = round($ey, 1); ?>
        <g data-alvo="espacador" class="g-espacador">
            <path d="M<?= $ex ?> <?= $ey ?> L<?= $ex - 10 ?> <?= $ey + 30 ?> L<?= $ex ?> <?= $ey + 60 ?> L<?= $ex + 10 ?> <?= $ey + 30 ?> Z" fill="#E5E7EB" fill-opacity=".35" stroke="#334155" stroke-width="2.5"/>
            <path d="M<?= $ex ?> <?= $ey - 4 ?> L<?= $ex - 14 ?> <?= $ey + 30 ?> L<?= $ex ?> <?= $ey + 64 ?> L<?= $ex + 14 ?> <?= $ey + 30 ?> Z" fill="transparent" stroke="transparent"/>
        </g>
    <?php endforeach; endforeach; ?>
    <?php [$lx, $ly] = $bez($vaos[1][0], $vaos[1][1], $vaos[1][2], 0.4); ?>
    <text x="<?= round($lx) ?>" y="<?= round($ly - 14) ?>" class="g-rotulo" text-anchor="middle">Espaçador</text>
</g>
