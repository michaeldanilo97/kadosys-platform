<?php
/** SVG completo de uma cena. Espera: $cenaId, $classes (string), $rotuloSvg (string). */
?>
<svg class="guia-svg <?= \Neo\Core\View::e($classes ?? '') ?>" viewBox="0 0 1200 600" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="<?= \Neo\Core\View::e($rotuloSvg ?? '') ?>" data-guia-svg="1">
    <?php (static function (string $arquivo): void { require __DIR__ . '/cenas/_defs.php'; require $arquivo; })(__DIR__ . '/cenas/' . basename($cenaId) . '.php'); ?>
</svg>
