<?php

use Alelupi\App;
use Alelupi\View;

$imagens = [];

foreach (App::conteudo('videos') as $n => $v) {
    $imagens[] = ['img' => '/assets/img/videos/' . $v['imagem'], 'nome' => $v['historia']];
}
?>
<section class="secao">
    <?= View::parcial('cantinho/_topo', ['perfil' => $perfil, 'voltar' => '/cantinho']) ?>
    <h1 class="titulo-secao centro"><?= App::arcoiris('Quebra-cabeça') ?></h1>
    <div class="quebra" data-quebra>
        <script type="application/json" data-quebra-imagens><?= json_encode($imagens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
        <div data-quebra-escolha>
            <p class="secao-sub centro">1. Escolha a figura</p>
            <div class="quebra-figuras">
                <?php foreach ($imagens as $i => $im): ?>
                    <label class="quebra-figura"><input type="radio" name="figura" value="<?= $i ?>"<?= $i === 0 ? ' checked' : '' ?>><img src="<?= App::e($im['img']) ?>" alt="<?= App::e($im['nome']) ?>" loading="lazy" width="640" height="360"></label>
                <?php endforeach; ?>
            </div>
            <p class="secao-sub centro">2. Escolha o nível</p>
            <div class="botoes centro">
                <button type="button" class="botao botao-grande botao-verde" data-quebra-nivel="facil" data-col="3" data-lin="2">🐣 Fácil <small><?= str_repeat('⭐', (int) ($conquistas['quebra:facil'] ?? 0)) ?></small></button>
                <button type="button" class="botao botao-grande botao-vermelho" data-quebra-nivel="dificil" data-col="4" data-lin="3">🦁 Difícil <small><?= str_repeat('⭐', (int) ($conquistas['quebra:dificil'] ?? 0)) ?></small></button>
            </div>
        </div>
        <div data-quebra-jogo hidden>
            <p class="memoria-placar" data-quebra-placar aria-live="polite"></p>
            <p class="centro quebra-dica">Toque em duas peças para trocar de lugar.</p>
            <div class="quebra-area">
                <div class="quebra-mesa" data-quebra-mesa></div>
                <figure class="quebra-modelo"><img data-quebra-modelo alt="Figura completa"><figcaption>Modelo</figcaption></figure>
            </div>
        </div>
        <div class="quiz-fim" data-quebra-fim hidden>
            <div class="confete" data-confete aria-hidden="true"></div>
            <h2 class="titulo-secao">Montou!</h2>
            <p class="estrelas-grandes" data-quebra-estrelas aria-live="polite"></p>
            <p class="secao-sub" data-quebra-texto></p>
            <div class="botoes centro">
                <button type="button" class="botao botao-grande botao-roxo" data-quebra-denovo>🔁 Jogar de novo</button>
                <a class="botao botao-grande botao-verde" href="/cantinho">🏠 Meu cantinho</a>
            </div>
        </div>
    </div>
</section>
