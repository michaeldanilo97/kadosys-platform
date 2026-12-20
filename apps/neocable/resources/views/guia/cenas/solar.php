<?php
$cc1 = 'M962 262 V292 H806 V330';
$cc2 = 'M948 262 V302 H794 V330';
$ca = 'M730 400 H592';
?>
<mask id="mSolar" maskUnits="userSpaceOnUse" x="0" y="0" width="1200" height="600"><path class="g-revela" d="M955 255 V297 H800 V335" pathLength="1" stroke="#fff" stroke-width="40" fill="none"/></mask>
<g id="fundo">
    <rect width="1200" height="600" fill="url(#gCeu)"/>
    <g class="g-sol" transform="translate(170 110)">
        <g class="g-raios" stroke="#FACC15" stroke-width="6" stroke-linecap="round"><?php for ($i = 0; $i < 12; $i++): $a = $i * M_PI / 6; ?><path d="M<?= round(62 * cos($a), 1) ?> <?= round(62 * sin($a), 1) ?> L<?= round(84 * cos($a), 1) ?> <?= round(84 * sin($a), 1) ?>"/><?php endfor; ?></g>
        <circle r="90" fill="url(#gLuz)"/><circle r="48" fill="#FDE047"/>
    </g>
    <g class="g-feixes" stroke="#FDE047" stroke-width="3" stroke-dasharray="8 10" opacity=".8"><path d="M240 160 L600 200"/><path d="M230 190 L700 230"/><path d="M220 220 L820 210"/></g>
    <rect y="500" width="1200" height="100" fill="url(#gChao)"/>
</g>
<g id="casa">
    <rect x="430" y="262" width="640" height="240" fill="#FEF3C7" stroke="#D6A35C" stroke-width="3"/>
    <path d="M396 272 L520 134 L1000 134 L1104 272 Z" fill="#9A3412"/>
    <rect class="g-janela" x="870" y="330" width="80" height="64" rx="4" fill="#BAE6FD" stroke="#D6A35C" stroke-width="4"/>
    <circle class="g-brilho" cx="910" cy="362" r="70" fill="url(#gLuz)"/>
    <rect x="980" y="380" width="54" height="122" rx="3" fill="#92400E"/>
</g>
<g id="paineis">
    <?php for ($r = 0; $r < 2; $r++): for ($c = 0; $c < 5; $c++): $x = 562 + $c * 80; $y = 152 + $r * 54; ?>
        <g data-alvo="painel" class="g-modulo">
            <rect x="<?= $x ?>" y="<?= $y ?>" width="74" height="48" rx="3" fill="url(#gPainel)" stroke="#E2E8F0" stroke-width="2"/>
            <path d="M<?= $x + 25 ?> <?= $y ?> V<?= $y + 48 ?> M<?= $x + 49 ?> <?= $y ?> V<?= $y + 48 ?> M<?= $x ?> <?= $y + 24 ?> H<?= $x + 74 ?>" stroke="#93C5FD" stroke-width="1" opacity=".7"/>
        </g>
    <?php endfor; endfor; ?>
    <text x="760" y="128" class="g-rotulo" text-anchor="middle">Módulos fotovoltaicos</text>
</g>
<g id="cabos_cc">
    <g mask="url(#mSolar)" fill="none" stroke-linejoin="round">
        <path d="<?= $cc1 ?>" stroke="#DC2626" stroke-width="6"/>
        <path d="<?= $cc2 ?>" stroke="#111827" stroke-width="6"/>
    </g>
    <g class="g-energia g-cc"><?php foreach (['0s', '0.7s', '1.4s'] as $b): ?><circle r="5" fill="#FDE047" stroke="#B45309"><animateMotion dur="2.1s" begin="<?= $b ?>" repeatCount="indefinite" path="<?= $cc1 ?>"/></circle><?php endforeach; ?></g>
    <g class="g-selo-cc" transform="translate(880 318)"><rect x="-58" y="-16" width="116" height="32" rx="16" fill="#DC2626"/><text y="6" text-anchor="middle" class="g-selo-txt">Cabo solar · CC</text></g>
</g>
<g id="inversor" data-alvo="inversor">
    <rect x="730" y="330" width="80" height="100" rx="10" fill="#E2E8F0" stroke="#475569" stroke-width="3"/>
    <rect x="744" y="346" width="52" height="26" rx="4" fill="#0F172A"/>
    <path class="g-onda" d="M750 360 q6 -10 12 0 t12 0 t12 0" stroke="#22D3EE" stroke-width="2.5" fill="none"/>
    <text x="770" y="450" class="g-rotulo" text-anchor="middle">Inversor</text>
</g>
<g id="quadro" data-alvo="quadro">
    <path d="<?= $ca ?>" stroke="#334155" stroke-width="7" fill="none"/>
    <rect x="532" y="360" width="60" height="84" rx="6" fill="#CBD5E1" stroke="#475569" stroke-width="3"/>
    <rect x="542" y="372" width="40" height="22" rx="3" fill="#F8FAFC" stroke="#94A3B8"/>
    <text x="562" y="462" class="g-rotulo" text-anchor="middle">Quadro</text>
    <g class="g-energia g-ca"><?php foreach (['0s', '0.6s'] as $b): ?><circle r="5" fill="#22D3EE" stroke="#0E7490"><animateMotion dur="1.4s" begin="<?= $b ?>" repeatCount="indefinite" path="<?= $ca ?>"/></circle><?php endforeach; ?></g>
    <g class="g-selo-ca" transform="translate(660 380)"><rect x="-26" y="-14" width="52" height="28" rx="14" fill="#0891B2"/><text y="5" text-anchor="middle" class="g-selo-txt">CA</text></g>
</g>
