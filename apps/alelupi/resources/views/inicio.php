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
            <a class="botao botao-grande botao-azul" href="/brincar"><span aria-hidden="true">🎈</span> Brincar</a>
            <button type="button" class="botao botao-grande botao-laranja" data-sorteio><span aria-hidden="true">🎁</span> Surpresa!</button>
        </div>
    </div>
    <div class="hero-turma">
        <img class="hero-alelupi" src="/assets/img/turma/alelupi-acenando.webp" alt="Alelupi, o livrinho falante, acenando" width="718" height="480">
        <span class="nota n1" aria-hidden="true">🎵</span><span class="nota n2" aria-hidden="true">🎶</span><span class="nota n3" aria-hidden="true">⭐</span>
    </div>
</section>

<section class="secao cartoes-dia">
    <article class="cartao-dia frase-dia">
        <h2><span aria-hidden="true">💌</span> Recadinho de hoje</h2>
        <p class="frase-texto" data-frase><?= App::e($frase[0]) ?></p>
        <p class="selo-biblia">📖 <?= App::e($frase[1]) ?></p>
        <div class="botoes">
            <button type="button" class="botao botao-azul" data-falar="<?= App::e($frase[0]) ?>"><span aria-hidden="true">🔊</span> Ouvir</button>
            <button type="button" class="botao botao-rosa" data-compartilhar="<?= App::e($frase[0] . ' (' . $frase[1] . ')') ?>"><span aria-hidden="true">💜</span> Mandar para alguém</button>
        </div>
    </article>
    <article class="cartao-dia conta-dia<?= $proxima['dias'] === 0 ? ' e-hoje' : '' ?>">
        <span class="conta-emoji" aria-hidden="true"><?= $proxima['emoji'] ?></span>
        <?php if ($proxima['dias'] === 0): ?>
            <p class="conta-num">É hoje!</p>
            <p>Hoje é <b><?= App::e($proxima['nome']) ?></b>! <span aria-hidden="true">🎉</span></p>
        <?php else: ?>
            <p class="conta-num" data-conta="<?= $proxima['dias'] ?>"><?= $proxima['dias'] ?></p>
            <p><?= $proxima['dias'] === 1 ? 'dia' : 'dias' ?> para <b><?= App::e($proxima['nome']) ?></b></p>
        <?php endif; ?>
    </article>
</section>

<section class="secao">
    <a class="mapa-convite" href="/mapa">
        <span class="mapa-convite-texto"><b>O caminho das histórias</b><span>Siga a trilha: são <?= count(App::conteudo('videos')) ?> paradas, da Criação ao Superpoder!</span><span class="botao botao-verde">🗺️ Abrir o mapa</span></span>
        <span class="mapa-convite-trilha" aria-hidden="true"><?php foreach ([1, 4, 9, 14, 15] as $n): ?><img src="/assets/img/videos/video-<?= $n ?>.webp" alt="" loading="lazy" width="120" height="120"><?php endforeach; ?></span>
    </a>
</section>

<section class="secao">
    <div class="secao-topo">
        <h2 class="titulo-secao"><?= App::arcoiris('Brinque agora!') ?></h2>
        <a class="botao botao-verde" href="/brincar">Ver todas</a>
    </div>
    <div class="grade-jogos trilho">
        <?php foreach (App::conteudo('brincadeiras') as $k => $b): ?>
            <a class="jogo" href="/brincar/<?= $k ?>" style="--cor:<?= $b['cor'] ?>">
                <span class="jogo-emoji" aria-hidden="true"><?= $b['emoji'] ?></span>
                <span class="jogo-nome"><?= App::e($b['nome']) ?></span>
            </a>
        <?php endforeach; ?>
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
        <p>Um vídeo novo para cada história da Bíblia. Toque no botão e venha cantar com a turma!</p>
    </div>
    <a class="botao botao-grande botao-yt" href="<?= App::e(Youtube::urlInscrever()) ?>" target="_blank" rel="noopener"><span aria-hidden="true">▶</span> Inscrever-se</a>
</section>
