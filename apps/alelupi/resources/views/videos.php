<?php

use Alelupi\App;
use Alelupi\View;
use Alelupi\Youtube;
?>
<section class="secao cabeca">
    <h1 class="titulo-secao"><?= App::arcoiris('Vídeos do Alelupi') ?></h1>
    <p class="secao-sub">Uma música e uma animação para cada história da Bíblia, na ordem.</p>
    <p><button type="button" class="botao botao-grande botao-laranja" data-sorteio><span aria-hidden="true">🎁</span> Sortear um vídeo!</button></p>
    <?php if ($yt['origem'] === 'local'): ?>
        <p class="aviso-leve">Toque num vídeo para assistir no YouTube.</p>
    <?php endif; ?>
</section>

<section class="secao secao-branca">
    <div class="busca" data-busca>
        <label class="sr" for="busca">Procurar vídeo</label>
        <input id="busca" type="search" placeholder="🔎 Procurar: Davi, baleia, vogais..." autocomplete="off" data-busca-texto>
        <div class="busca-fichas">
            <?php foreach (['Todos' => '', '🐳 Bichos' => 'peixao|ovelha|arca|noe', '💃 Dançar' => 'danca|estatua|gira|pula', '🔤 Aprender' => 'vogais|contar|instrumentos|obedecer|gentileza', '🌙 Dormir' => 'ninar|olhinho'] as $rot => $termos): ?>
                <button type="button" class="ficha<?= $termos === '' ? ' ligada' : '' ?>" data-ficha="<?= $termos ?>" aria-pressed="<?= $termos === '' ? 'true' : 'false' ?>"><?= $rot ?></button>
            <?php endforeach; ?>
        </div>
        <p class="busca-nada" data-busca-nada role="status" hidden>Não achei nenhum vídeo com isso. Tente outra palavra!</p>
    </div>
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
