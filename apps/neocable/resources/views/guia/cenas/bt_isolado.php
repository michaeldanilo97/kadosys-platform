<?php
$reto = 'M170 200 V150 H560';
$curva = 'M560 150 C620 150 600 230 650 240 S690 300 690 330';
$motor = ['M760 440 H900 V470 H990', 'M760 450 H896 V480 H990', 'M760 460 H892 V490 H990', 'M760 470 H888 V500 H990'];
?>
<g id="fundo">
    <rect width="1200" height="600" fill="url(#gParede)"/>
    <g stroke="#94A3B8" stroke-width="2" opacity=".5"><?php for ($x = 0; $x <= 1200; $x += 100): ?><path d="M<?= $x ?> 0 V520"/><?php endfor; ?></g>
    <rect y="520" width="1200" height="80" fill="#475569"/>
    <path d="M0 520 H1200" stroke="#FACC15" stroke-width="6" stroke-dasharray="24 16"/>
</g>
<g id="trafo">
    <rect x="70" y="250" width="200" height="270" rx="12" fill="#15803D"/>
    <g stroke="#166534" stroke-width="6"><?php for ($y = 280; $y <= 490; $y += 26): ?><path d="M84 <?= $y ?> H256"/><?php endfor; ?></g>
    <rect x="120" y="196" width="100" height="56" rx="8" fill="#166534"/>
    <g fill="#F8FAFC" stroke="#64748B"><rect x="132" y="180" width="14" height="22" rx="3"/><rect x="163" y="180" width="14" height="22" rx="3"/><rect x="194" y="180" width="14" height="22" rx="3"/></g>
    <text x="170" y="548" class="g-rotulo g-rotulo-claro" text-anchor="middle">Transformador</text>
</g>
<g id="eletrocalha">
    <path d="M150 132 H580 M150 168 H570" stroke="#64748B" stroke-width="5"/>
    <g stroke="#94A3B8" stroke-width="3"><?php for ($x = 170; $x <= 560; $x += 30): ?><path d="M<?= $x ?> 132 V168"/><?php endfor; ?></g>
    <text x="360" y="118" class="g-rotulo" text-anchor="middle">Eletrocalha</text>
</g>
<g id="alimentador" fill="none" stroke-linecap="round">
    <g data-alvo="reto"><path d="<?= $reto ?>" stroke="transparent" stroke-width="30"/><path d="<?= $reto ?>" stroke="#1D4ED8" stroke-width="12"/><path d="<?= $reto ?>" stroke="#60A5FA" stroke-width="3" transform="translate(0 -3)"/></g>
    <g data-alvo="curva" class="g-curva"><path d="<?= $curva ?>" stroke="transparent" stroke-width="34"/><path d="<?= $curva ?>" stroke="#1D4ED8" stroke-width="12"/><path d="<?= $curva ?>" stroke="#60A5FA" stroke-width="3" transform="translate(-2 -2)"/></g>
    <g class="g-energia"><?php foreach (['0s', '0.9s'] as $b): ?><circle r="5" fill="#FDE047" stroke="#B45309"><animateMotion dur="2.6s" begin="<?= $b ?>" repeatCount="indefinite" path="<?= $reto ?> L560 150 C620 150 600 230 650 240 S690 300 690 330"/></circle><?php endforeach; ?></g>
    <g class="g-selo-flex" transform="translate(400 210)"><rect x="-70" y="-16" width="140" height="32" rx="16" fill="#1D4ED8"/><text y="6" text-anchor="middle" class="g-selo-txt">Cabo flexível</text></g>
</g>
<g id="quadro_geral">
    <rect x="620" y="330" width="150" height="190" rx="8" fill="#E2E8F0" stroke="#475569" stroke-width="3"/>
    <g fill="#334155"><?php for ($i = 0; $i < 4; $i++): ?><rect x="<?= 640 + $i * 30 ?>" y="360" width="20" height="40" rx="3"/><?php endfor; ?></g>
    <rect x="640" y="420" width="110" height="10" rx="3" fill="#94A3B8"/>
    <text x="695" y="548" class="g-rotulo g-rotulo-claro" text-anchor="middle">Quadro</text>
</g>
<g id="singelos" fill="none" stroke-width="5" stroke-linejoin="round">
    <path d="M770 446 H900 V475 H990" stroke="#94A3B8" stroke-width="30" opacity=".35"/>
    <path d="<?= $motor[0] ?>" stroke="#111827"/><path d="<?= $motor[1] ?>" stroke="#DC2626"/><path d="<?= $motor[2] ?>" stroke="#F8FAFC"/><path d="<?= $motor[3] ?>" stroke="#2563EB"/>
    <g class="g-selo-sing" transform="translate(880 410)"><rect x="-90" y="-16" width="180" height="32" rx="16" fill="#0F172A"/><text y="6" text-anchor="middle" class="g-selo-txt">Singelos: 1 cabo por fase</text></g>
</g>
<g id="motor">
    <rect x="990" y="420" width="150" height="100" rx="18" fill="#2563EB"/>
    <g stroke="#1E40AF" stroke-width="4"><?php for ($x = 1006; $x < 1130; $x += 16): ?><path d="M<?= $x ?> 430 V510"/><?php endfor; ?></g>
    <rect x="1140" y="456" width="30" height="20" rx="4" fill="#64748B"/>
    <text x="1065" y="548" class="g-rotulo g-rotulo-claro" text-anchor="middle">Equipamento</text>
</g>
<g id="corte" class="g-painel" transform="translate(780 40)">
    <rect width="380" height="220" rx="18" fill="#fff" filter="url(#fSombra)"/>
    <text x="190" y="30" class="g-titulo-painel" text-anchor="middle">Toque em cada corte</text>
    <g class="g-tile" data-alvo="corte_flex">
        <rect x="18" y="44" width="164" height="164" rx="14" fill="#F8FAFC" stroke="#E2E8F0" stroke-width="2"/>
        <circle cx="100" cy="110" r="52" fill="#1D4ED8"/><?= $fios(100, 110, 4, 4.6, ['#E2E8F0', '#E2E8F0']) ?>
        <text x="100" y="190" class="g-tile-nome" text-anchor="middle">Flexível</text>
        <g class="g-visto"><circle cx="164" cy="60" r="11" fill="#16A34A"/><path d="M159 60 l4 4 l7 -8" stroke="#fff" stroke-width="3" fill="none"/></g>
    </g>
    <g class="g-tile" data-alvo="corte_rigido">
        <rect x="198" y="44" width="164" height="164" rx="14" fill="#F8FAFC" stroke="#E2E8F0" stroke-width="2"/>
        <circle cx="280" cy="110" r="52" fill="#1D4ED8"/><?= $fios(280, 110, 1, 13, ['#E2E8F0', '#E2E8F0']) ?>
        <text x="280" y="190" class="g-tile-nome" text-anchor="middle">Menos fios</text>
        <g class="g-visto"><circle cx="344" cy="60" r="11" fill="#16A34A"/><path d="M339 60 l4 4 l7 -8" stroke="#fff" stroke-width="3" fill="none"/></g>
    </g>
</g>
