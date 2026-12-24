<?php

use Alelupi\App;
?>
<section class="secao cabeca">
    <h1 class="titulo-secao"><?= App::arcoiris('Hora de brincar!') ?></h1>
    <p class="secao-sub">Escolha uma brincadeira. Não precisa entrar!</p>
</section>
<section class="secao">
    <a class="mapa-convite ami-chamada" href="/cantinho/amiguinho">
        <span class="mapa-convite-texto"><b>Meu amiguinho</b><span>Escolha um bichinho só seu: dê nome, roupa, comidinha e banho!</span><span class="botao botao-verde">🐾 Cuidar dele</span></span>
        <span class="mapa-convite-trilha ami-emojis" aria-hidden="true">🦁 🐶 🐱 🐰</span>
    </a>
</section>
<section class="secao">
    <div class="grade-jogos grade-brincar">
        <?php foreach (App::conteudo('brincadeiras') as $k => $b): ?>
            <a class="jogo" href="/brincar/<?= $k ?>" style="--cor:<?= $b['cor'] ?>">
                <span class="jogo-emoji" aria-hidden="true"><?= $b['emoji'] ?></span>
                <span class="jogo-nome"><?= App::e($b['nome']) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<section class="secao jogar-chamada">
    <img src="/assets/img/turma/luna-acenando.webp" alt="" width="180" loading="lazy" class="pula">
    <div>
        <h2 class="titulo-secao"><?= App::arcoiris('Tem mais!') ?></h2>
        <p>No seu cantinho tem <?= count(App::conteudo('quizzes')) ?> quizzes, jogo da memória, desenhos para pintar e quebra-cabeça. E as estrelas ficam guardadas!</p>
        <a class="botao botao-grande botao-verde" href="/entrar"><span aria-hidden="true">⭐</span> Meu cantinho</a>
    </div>
</section>
