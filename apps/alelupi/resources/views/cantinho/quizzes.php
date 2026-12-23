<?php

use Alelupi\App;
use Alelupi\View;
?>
<section class="secao">
    <?= View::parcial('cantinho/_topo', ['perfil' => $perfil, 'voltar' => '/cantinho']) ?>
    <h1 class="titulo-secao centro"><?= App::arcoiris('Quiz da Bíblia') ?></h1>
    <p class="secao-sub centro">Escolha uma história. Assista o vídeo e depois responda!</p>
    <div class="grade-quizzes">
        <?php foreach (App::conteudo('quizzes') as $n => $q): $v = App::conteudo('videos')[$n]; $est = $conquistas['quiz:' . $n] ?? null; ?>
            <a class="cartao-quiz" href="/cantinho/quiz/<?= $n ?>">
                <img src="/assets/img/videos/<?= App::e($v['imagem']) ?>" alt="" loading="lazy" width="640" height="360">
                <span class="video-num" aria-hidden="true"><?= $n ?></span>
                <span class="cartao-quiz-info">
                    <b><?= App::e($v['historia']) ?></b>
                    <small><?= count($q['perguntas']) ?> perguntas · <?= App::e($v['biblia']) ?></small>
                    <span class="estrelas-quiz" aria-label="<?= (int) $est ?> de 3 estrelas"><?= str_repeat('⭐', (int) $est) . str_repeat('☆', 3 - (int) $est) ?></span>
                </span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
