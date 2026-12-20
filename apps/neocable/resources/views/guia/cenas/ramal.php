<?php
$P = 'M262 300 Q550 430 838 286';
?>
<mask id="mRamal" maskUnits="userSpaceOnUse" x="0" y="0" width="1200" height="600"><path class="g-revela" d="<?= $P ?>" pathLength="1" stroke="#fff" stroke-width="60" fill="none"/></mask>
<g id="fundo">
    <rect width="1200" height="600" fill="url(#gCeu)"/>
    <g class="g-sol"><circle cx="1090" cy="80" r="70" fill="url(#gLuz)"/><circle cx="1090" cy="80" r="36" fill="#FDE047"/></g>
    <g class="g-nuvens" fill="#fff" opacity=".85"><ellipse cx="420" cy="90" rx="70" ry="22"/><ellipse cx="460" cy="74" rx="44" ry="22"/><ellipse cx="700" cy="140" rx="60" ry="18"/><ellipse cx="735" cy="126" rx="36" ry="18"/></g>
    <path d="M0 470 Q300 430 600 465 T1200 450 V600 H0Z" fill="#A3E635" opacity=".55"/>
    <rect y="500" width="1200" height="100" fill="url(#gChao)"/>
    <rect y="512" width="1200" height="26" fill="#475569" opacity=".8"/>
    <path d="M0 525 H1200" stroke="#F8FAFC" stroke-width="3" stroke-dasharray="30 26" opacity=".8"/>
</g>
<!-- rede primaria (decorativa) -->
<g opacity=".7">
    <path d="M0 74 Q110 96 226 72" stroke="#94A3B8" stroke-width="3" fill="none"/>
    <path d="M0 74 Q110 96 196 72" stroke="#94A3B8" stroke-width="3" fill="none" transform="translate(0 0)"/>
</g>
<g id="poste">
    <path d="M206 512 L215 60 L235 60 L244 512 Z" fill="url(#gPoste)"/>
    <rect x="160" y="78" width="110" height="10" rx="2" fill="url(#gMadeira)"/>
    <g fill="#F8FAFC" stroke="#94A3B8"><rect x="171" y="62" width="10" height="16" rx="3"/><rect x="221" y="62" width="10" height="16" rx="3"/><rect x="251" y="62" width="10" height="16" rx="3"/></g>
</g>
<g id="trafo">
    <rect x="244" y="118" width="62" height="78" rx="10" fill="#64748B"/>
    <g stroke="#475569" stroke-width="3"><path d="M254 128 V188M266 128 V188M278 128 V188M290 128 V188"/></g>
    <rect x="250" y="108" width="50" height="12" rx="4" fill="#475569"/>
    <text x="275" y="214" class="g-rotulo" text-anchor="middle">Transformador</text>
</g>
<g id="rede_bt">
    <rect x="242" y="255" width="8" height="96" rx="2" fill="#475569"/>
    <g stroke="#1F2937" stroke-width="4" fill="none">
        <path d="M0 274 Q130 292 254 266"/><path d="M0 296 Q130 314 254 289"/><path d="M0 318 Q130 336 254 312"/><path d="M0 340 Q130 358 254 335"/>
    </g>
    <g fill="#F8FAFC" stroke="#64748B" stroke-width="2"><circle cx="256" cy="266" r="7"/><circle cx="256" cy="289" r="7"/><circle cx="256" cy="312" r="7"/><circle cx="256" cy="335" r="7"/></g>
    <text x="40" y="258" class="g-rotulo">Rede secundária (baixa tensão)</text>
</g>
<g id="casa">
    <rect x="880" y="300" width="250" height="212" fill="#FEF3C7" stroke="#D6A35C" stroke-width="3"/>
    <path d="M862 306 L1005 196 L1148 306 Z" fill="#B45309"/>
    <rect x="1030" y="404" width="52" height="108" rx="3" fill="#92400E"/>
    <circle cx="1072" cy="460" r="4" fill="#FDE68A"/>
    <rect class="g-janela" x="920" y="350" width="76" height="62" rx="4" fill="#BAE6FD" stroke="#D6A35C" stroke-width="4"/>
    <circle class="g-brilho" cx="958" cy="381" r="70" fill="url(#gLuz)"/>
    <path d="M958 350 V412 M920 381 H996" stroke="#D6A35C" stroke-width="3"/>
</g>
<g id="ancoragem_casa">
    <rect x="842" y="268" width="12" height="244" rx="2" fill="#9CA3AF"/>
    <rect x="826" y="280" width="30" height="10" rx="3" fill="#475569"/>
    <circle cx="838" cy="290" r="5" fill="none" stroke="#475569" stroke-width="3"/>
    <text x="800" y="262" class="g-rotulo" text-anchor="middle">Ancoragem</text>
</g>
<g id="medidor">
    <rect x="822" y="384" width="52" height="66" rx="6" fill="#E2E8F0" stroke="#475569" stroke-width="2"/>
    <rect x="832" y="394" width="32" height="22" rx="3" fill="#F8FAFC" stroke="#94A3B8"/>
    <path d="M840 410 L856 400" stroke="#0F172A" stroke-width="2"/>
    <path d="M874 420 H880" stroke="#334155" stroke-width="5"/>
    <text x="848" y="470" class="g-rotulo" text-anchor="middle">Medidor</text>
</g>
<g id="ramal">
    <g mask="url(#mRamal)">
        <path d="<?= $P ?>" stroke="transparent" stroke-width="18" fill="none" data-alvo="neutro" pointer-events="stroke"/>
        <path d="<?= $P ?>" stroke="#CBD5E1" stroke-width="6" fill="none" data-alvo="neutro"/>
        <path d="<?= $P ?>" stroke="#64748B" stroke-width="1.5" stroke-dasharray="3 3" fill="none" pointer-events="none"/>
        <path class="f1" d="<?= $P ?>" stroke="#0F172A" stroke-width="10" stroke-dasharray="10 26" stroke-linecap="round" fill="none" data-alvo="fase"/>
        <path class="f2" d="<?= $P ?>" stroke="#1E293B" stroke-width="10" stroke-dasharray="10 26" stroke-dashoffset="-12" stroke-linecap="round" fill="none" data-alvo="fase"/>
        <path class="f3" d="<?= $P ?>" stroke="#111827" stroke-width="10" stroke-dasharray="10 26" stroke-dashoffset="-24" stroke-linecap="round" fill="none" data-alvo="fase"/>
    </g>
    <g class="g-energia">
        <?php foreach (['0s', '0.8s', '1.6s'] as $b): ?><circle r="5" fill="#FDE047" stroke="#F59E0B"><animateMotion dur="2.4s" begin="<?= $b ?>" repeatCount="indefinite" path="<?= $P ?>"/></circle><?php endforeach; ?>
    </g>
    <text x="550" y="400" class="g-rotulo g-so-cabo" text-anchor="middle">Ramal de ligação · cabo multiplexado</text>
</g>
<g id="corte" class="g-painel" transform="translate(470 30)">
    <rect width="300" height="210" rx="18" fill="#fff" filter="url(#fSombra)"/>
    <text x="150" y="30" class="g-titulo-painel" text-anchor="middle">Corte do cabo</text>
    <g transform="translate(150 118)">
        <?= $fios(0, 0, 1, 7, ['#E2E8F0', '#CBD5E1']) ?>
        <g class="f1"><circle cx="-58" cy="0" r="26" fill="#0F172A"/><?= $fios(-58, 0, 1, 5, ['#E2E8F0', '#E2E8F0']) ?></g>
        <g class="f2"><circle cx="58" cy="0" r="26" fill="#0F172A"/><?= $fios(58, 0, 1, 5, ['#E2E8F0', '#E2E8F0']) ?></g>
        <g class="f3"><circle cx="0" cy="-52" r="26" fill="#0F172A"/><?= $fios(0, -52, 1, 5, ['#E2E8F0', '#E2E8F0']) ?></g>
    </g>
    <text x="150" y="190" class="g-rotulo" text-anchor="middle">Neutro no centro · fases com isolação preta</text>
</g>
