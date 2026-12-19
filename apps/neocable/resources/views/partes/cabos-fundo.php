<?php /* Cabos energizados com pulsos de corrente (fundo decorativo). */ ?>
<svg class="dash-cabos" viewBox="0 0 1200 220" preserveAspectRatio="none" aria-hidden="true">
        <?php foreach (['M-20,190 C260,190 380,60 640,90 S1000,200 1220,70', 'M-20,205 C300,200 420,110 700,130 S1020,40 1220,110', 'M-20,170 C220,150 460,40 760,60 S1060,170 1220,150'] as $ic => $dCabo): ?>
            <path class="cabo c<?= $ic + 1 ?>" d="<?= $dCabo ?>"/>
            <path class="cabo-pulso c<?= $ic + 1 ?>" d="<?= $dCabo ?>" pathLength="100" style="--d:<?= $ic * 1.7 ?>s"/>
        <?php endforeach; ?>
    </svg>
