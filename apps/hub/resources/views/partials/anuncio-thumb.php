<?php
/** @var \Hub\Models\Anuncio $anuncio */
?>
<?php if ($anuncio->thumbnail): ?>
    <img src="<?= htmlspecialchars($anuncio->thumbnail, ENT_QUOTES, 'UTF-8') ?>" alt="" class="anuncio-thumb" loading="lazy" referrerpolicy="no-referrer">
<?php else: ?>
    <span class="anuncio-thumb anuncio-thumb-vazio"><i class="bi bi-image"></i></span>
<?php endif; ?>
