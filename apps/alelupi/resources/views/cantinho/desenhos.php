<?php

use Alelupi\App;
use Alelupi\View;
?>
<section class="secao">
    <?= View::parcial('cantinho/_topo', ['perfil' => $perfil, 'voltar' => '/cantinho']) ?>
    <h1 class="titulo-secao centro"><?= App::arcoiris('Pintar desenhos') ?></h1>
    <p class="secao-sub centro">Escolha um desenho e pinte com as cores que quiser!</p>
    <div class="grade-desenhos">
        <?php foreach (App::conteudo('desenhos') as $k => $d): $est = (int) ($conquistas['pintar:' . $k] ?? 0); ?>
            <a class="cartao-desenho" href="/cantinho/pintar/<?= $k ?>">
                <span class="cartao-desenho-img"><?= file_get_contents(App::raiz('resources/desenhos/' . $k . '.svg')) ?></span>
                <b><?= App::e($d['nome']) ?></b>
                <span class="estrelas-quiz" aria-label="<?= $est ?> de 3 estrelas"><?= str_repeat('⭐', $est) . str_repeat('☆', 3 - $est) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
