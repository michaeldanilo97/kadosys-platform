<?php
/*
 * Neozin: robozinho em forma de cabo. O corpo e um trecho de cabo com a
 * capa da Neocable, o topo e o corte transversal (capa, isolacao e os fios
 * de cobre), a antena e um fio de cobre com faisca e os pes sao terminais.
 * Gradientes em partes/neozin-defs.php (uma vez por pagina).
 * $nzClasse: classes extras (tamanho, estado).
 */
$nzClasse = $nzClasse ?? '';
?>
<svg class="neozin-robo <?= $nzClasse ?>" viewBox="0 0 64 72" aria-hidden="true" focusable="false">
    <g class="nz-corpo-todo">
        <path class="nz-antena" d="M32 15c0-6 6-6.5 6-12" />
        <circle class="nz-faisca" cx="38" cy="3" r="2.8" />
        <g class="nz-braco nz-braco-e"><path d="M15 41c-8 0-9.5 7-6.5 11.5" /><circle cx="8.6" cy="53" r="2.1" /></g>
        <g class="nz-braco nz-braco-d"><path d="M49 41c8 0 9.5-7 6.5-11.5" /><circle cx="55.4" cy="29" r="2.1" /></g>
        <g class="nz-pes"><rect x="21" y="56" width="7.5" height="10.5" rx="2" /><rect x="35.5" y="56" width="7.5" height="10.5" rx="2" /><circle cx="24.75" cy="63" r="1.3" /><circle cx="39.25" cy="63" r="1.3" /></g>
        <rect class="nz-capa" x="14" y="17" width="36" height="43" rx="15" />
        <path class="nz-reflexo" d="M20 26v24" />
        <rect class="nz-faixa" x="14" y="49" width="36" height="5.2" />
        <text class="nz-marca" x="32" y="52.9">NEOCABLE</text>
        <ellipse class="nz-corte-capa" cx="32" cy="18.5" rx="17.5" ry="6" />
        <ellipse class="nz-corte-isolacao" cx="32" cy="18.5" rx="13.2" ry="4.5" />
        <ellipse class="nz-corte-cobre" cx="32" cy="18.5" rx="8.6" ry="2.9" />
        <g class="nz-fios"><circle cx="28.4" cy="18.5" r="1.05" /><circle cx="32" cy="18.5" r="1.05" /><circle cx="35.6" cy="18.5" r="1.05" /><circle cx="30.2" cy="17" r="1.05" /><circle cx="33.8" cy="17" r="1.05" /><circle cx="30.2" cy="20" r="1.05" /><circle cx="33.8" cy="20" r="1.05" /></g>
        <rect class="nz-visor" x="19" y="28" width="26" height="17.5" rx="8.5" />
        <g class="nz-olhos"><ellipse cx="26.8" cy="36" rx="2.6" ry="3.3" /><ellipse cx="37.2" cy="36" rx="2.6" ry="3.3" /></g>
        <path class="nz-boca" d="M28.2 41.2q3.8 2.8 7.6 0" />
    </g>
</svg>
