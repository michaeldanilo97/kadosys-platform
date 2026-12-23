<?php

use Alelupi\App;
use Alelupi\Youtube;

$turma = App::conteudo('turma');
$videos = array_slice($yt['videos'], 0, 6);
$shorts = array_slice($yt['shorts'], 0, 4);
?>
<section class="hero">
    <div class="hero-texto">
        <p class="hero-chamada"><span aria-hidden="true">🎵</span> <?= App::e(App::config('frase')) ?></p>
        <h1><?= App::arcoiris('Vamos cantar a Bíblia!') ?></h1>
        <p class="hero-slogan"><?= App::e(App::config('slogan')) ?></p>
        <p>As histórias da Bíblia, na ordem, com uma música e uma animação para cada uma. Cante, dance e imite os gestos com a Turma do Alelupi!</p>
        <div class="botoes">
            <a class="botao botao-grande botao-vermelho" href="/videos"><span aria-hidden="true">▶</span> Assistir</a>
            <a class="botao botao-grande botao-azul" href="/entrar"><span aria-hidden="true">🎮</span> Jogar</a>
        </div>
    </div>
    <div class="hero-turma">
        <img class="hero-alelupi" src="/assets/img/turma/alelupi-acenando.webp" alt="Alelupi, o livrinho falante, acenando" width="718" height="480">
        <span class="nota n1" aria-hidden="true">🎵</span><span class="nota n2" aria-hidden="true">🎶</span><span class="nota n3" aria-hidden="true">⭐</span>
    </div>
</section>

<section class="secao">
    <h2 class="titulo-secao"><?= App::arcoiris('Turma do Alelupi') ?></h2>
    <p class="secao-sub">Toque em um amigo para dar oi!</p>
    <div class="turma-fila">
        <?php foreach ($turma as $k => $t): ?>
            <button type="button" class="amigo" style="--cor:<?= $t['cor'] ?>" data-amigo="<?= App::e($t['nome']) ?>" data-fala="<?= App::e($t['fala']) ?>">
                <span class="amigo-balao" aria-hidden="true"></span>
                <img src="/assets/img/turma/<?= $t['img'] ?>-alegre.webp" data-acenando="/assets/img/turma/<?= $t['img'] ?>-acenando.webp" alt="" loading="lazy">
                <span class="amigo-nome"><?= App::e($t['nome']) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
</section>

<section class="secao secao-branca">
    <div class="secao-topo">
        <h2 class="titulo-secao"><?= App::arcoiris('Vídeos novos') ?></h2>
        <a class="botao botao-roxo" href="/videos">Ver todos</a>
    </div>
    <div class="grade-videos">
        <?php foreach ($videos as $v): ?><?= \Alelupi\View::parcial('_video', ['v' => $v]) ?><?php endforeach; ?>
    </div>
    <?php if ($shorts): ?>
        <h3 class="sub-secao">Shorts <span aria-hidden="true">📱</span></h3>
        <div class="grade-shorts">
            <?php foreach ($shorts as $v): ?><?= \Alelupi\View::parcial('_video', ['v' => $v]) ?><?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="secao jogar-chamada">
    <img src="/assets/img/turma/ari-acenando.webp" alt="" width="200" loading="lazy" class="pula">
    <div>
        <h2 class="titulo-secao"><?= App::arcoiris('Hora de brincar!') ?></h2>
        <p>Responda o quiz de cada história, jogue a memória com a turma e junte estrelas!</p>
        <a class="botao botao-grande botao-verde" href="/entrar"><span aria-hidden="true">⭐</span> Entrar no meu cantinho</a>
    </div>
    <img src="/assets/img/turma/pipo-acenando.webp" alt="" width="160" loading="lazy" class="pula atraso">
</section>

<section class="secao inscreva">
    <img src="/assets/img/logo/icone-192.png" alt="" width="120" height="120" loading="lazy">
    <div>
        <h2>Inscreva-se no canal!</h2>
        <p>Um vídeo novo para cada história da Bíblia. Ative o sininho 🔔</p>
    </div>
    <a class="botao botao-grande botao-yt" href="<?= App::e(Youtube::urlInscrever()) ?>" target="_blank" rel="noopener"><span aria-hidden="true">▶</span> Inscrever-se</a>
</section>
