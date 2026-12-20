<?php
/**
 * Tela de carregamento do login: dois cabos se conectando.
 * $faseConexao = 'conectando' (tela de login: aparece ao enviar, os cabos se aproximam)
 *              | 'entrada'    (primeira tela apos o login: encaixe, faisca, luva e energia; some sozinha so com CSS)
 * $nomeConexao = primeiro nome do usuario (so na entrada).
 */
use Neo\Core\View;

$faseConexao = $faseConexao ?? 'conectando';
$nomeConexao = $nomeConexao ?? '';
$cabo = static function (string $lado): string {
    // desenhado para o lado esquerdo; o direito e espelhado no <g>
    $fios = '';
    foreach ([-9, -3, 3, 9] as $i => $y) {
        $fios .= '<path class="cx-fio" d="M262 ' . (100 + $y * 0.55) . ' C 274 ' . (100 + $y * 0.8) . ', 284 ' . (100 + $y * 0.7) . ', 296 ' . (100 + $y * 0.35) . '" style="--i:' . $i . '"/>';
    }

    return '<g class="cx-cabo cx-' . $lado . '"' . ($lado === 'dir' ? ' transform="translate(600 0) scale(-1 1)"' : '') . '><g class="cx-move">'
        . '<rect class="cx-capa" x="-40" y="80" width="268" height="40" rx="20"/>'
        . '<rect class="cx-capa-brilho" x="-40" y="84" width="268" height="7" rx="3.5"/>'
        . '<rect class="cx-isolacao" x="218" y="86.5" width="46" height="27" rx="8"/>'
        . '<rect class="cx-faixa" x="150" y="80" width="10" height="40"/>'
        . $fios
        . '</g></g>';
};
?>
<div class="conexao conexao-<?= $faseConexao ?>" data-conexao role="status" aria-live="polite"<?= $faseConexao === 'conectando' ? ' hidden' : '' ?>>
    <div class="conexao-centro">
        <svg class="conexao-svg" viewBox="0 0 600 200" aria-hidden="true">
            <defs>
                <linearGradient id="cx-cobre" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#FCD34D"/><stop offset="0.5" stop-color="#F59E0B"/><stop offset="1" stop-color="#B45309"/>
                </linearGradient>
                <linearGradient id="cx-luva" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#5EEAD4"/><stop offset="1" stop-color="#0E7490"/>
                </linearGradient>
                <radialGradient id="cx-clarao">
                    <stop offset="0" stop-color="#FFFFFF"/><stop offset="0.35" stop-color="#FDE68A"/><stop offset="1" stop-color="#F59E0B" stop-opacity="0"/>
                </radialGradient>
            </defs>
            <?= $cabo('esq') ?>
            <?= $cabo('dir') ?>
            <g class="cx-faisca">
                <circle class="cx-clarao" cx="300" cy="100" r="46" fill="url(#cx-clarao)"/>
                <?php foreach ([0, 45, 90, 135, 180, 225, 270, 315] as $a): ?>
                    <line class="cx-raio" x1="300" y1="100" x2="300" y2="72" transform="rotate(<?= $a ?> 300 100)"/>
                <?php endforeach; ?>
            </g>
            <rect class="cx-luva" x="262" y="82" width="76" height="36" rx="10"/>
            <line class="cx-energia" x1="0" y1="100" x2="600" y2="100"/>
        </svg>
        <p class="conexao-texto">
            <span class="cx-t-conectando">Conectando<span class="cx-pontos"><i>.</i><i>.</i><i>.</i></span></span>
            <span class="cx-t-conectado">Conectado<?= $nomeConexao !== '' ? ', <strong>' . View::e($nomeConexao) . '</strong>' : '' ?></span>
        </p>
        <small class="conexao-sub">NeoCable Intelligence</small>
    </div>
</div>
