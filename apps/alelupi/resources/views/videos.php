<?php

use Alelupi\App;
use Alelupi\View;
use Alelupi\Youtube;
?>
<section class="secao cabeca">
    <h1 class="titulo-secao"><?= App::arcoiris('Vídeos do Alelupi') ?></h1>
    <p class="secao-sub">Uma música e uma animação para cada história da Bíblia, na ordem.</p>
    <?php if ($yt['origem'] === 'local'): ?>
        <p class="aviso-leve">Toque num vídeo para assistir no YouTube.</p>
    <?php endif; ?>
</section>

<section class="secao secao-branca">
    <div class="grade-videos">
        <?php foreach ($yt['videos'] as $v): ?><?= View::parcial('_video', ['v' => $v]) ?><?php endforeach; ?>
    </div>
    <?php if ($yt['shorts']): ?>
        <h2 class="sub-secao">Shorts <span aria-hidden="true">📱</span></h2>
        <div class="grade-shorts">
            <?php foreach ($yt['shorts'] as $v): ?><?= View::parcial('_video', ['v' => $v]) ?><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <p class="centro"><a class="botao botao-grande botao-yt" href="<?= App::e(Youtube::urlCanal()) ?>" target="_blank" rel="noopener"><span aria-hidden="true">▶</span> Ver o canal no YouTube</a></p>
</section>
