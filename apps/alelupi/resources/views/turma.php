<?php

use Alelupi\App;
?>
<section class="secao cabeca">
    <h1 class="titulo-secao"><?= App::arcoiris('A Turma do Alelupi') ?></h1>
    <p class="secao-sub">Os amigos que cantam com você em todas as histórias!</p>
    <img class="turma-foto" src="/assets/img/turma/turma.webp" alt="Alelupi, Ari, Lelê, Luna e Pipo juntos" width="1400" height="413">
</section>
<section class="secao">
    <div class="cartoes-turma">
        <?php foreach (App::conteudo('turma') as $k => $t): ?>
            <article class="cartao-amigo" style="--cor:<?= $t['cor'] ?>">
                <button type="button" class="amigo amigo-grande" data-amigo="<?= App::e($t['nome']) ?>" data-fala="<?= App::e($t['fala']) ?>">
                    <span class="amigo-balao" aria-hidden="true"></span>
                    <img src="/assets/img/turma/<?= $t['img'] ?>-acenando.webp" data-acenando="/assets/img/turma/<?= $t['img'] ?>-alegre.webp" alt="" loading="lazy">
                    <span class="sr">Ouvir <?= App::e($t['nome']) ?></span>
                </button>
                <h2><?= App::arcoiris($t['nome']) ?></h2>
                <p class="cartao-quem"><?= App::e($t['quem']) ?></p>
                <p><?= App::e($t['aparencia']) ?></p>
                <?php if ($t['letra']): ?><p class="letra-peito" title="Letra no peito"><span><?= App::e($t['letra']) ?></span></p><?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
    <p class="secao-sub centro">Junte as letras do peito: <b>A · Le · Lu · Pi</b> = <b>Alelupi</b>! <span aria-hidden="true">🎉</span></p>
</section>
