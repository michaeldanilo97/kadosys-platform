<?php

use Alelupi\App;
use Alelupi\View;

$cartas = [];

foreach (App::conteudo('turma') as $t) {
    $cartas[] = ['img' => '/assets/img/turma/' . $t['img'] . '-alegre.webp', 'nome' => $t['nome']];
}

foreach (App::conteudo('videos') as $v) {
    $cartas[] = ['img' => '/assets/img/videos/' . $v['imagem'], 'nome' => $v['historia']];
}
?>
<section class="secao">
    <?= View::parcial('cantinho/_topo', ['perfil' => $perfil, 'voltar' => '/cantinho']) ?>
    <h1 class="titulo-secao centro"><?= App::arcoiris('Jogo da memória') ?></h1>
    <div class="memoria" data-memoria>
        <script type="application/json" data-memoria-cartas><?= json_encode($cartas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
        <div class="memoria-niveis" data-memoria-niveis>
            <p class="secao-sub centro">Ache os pares iguais!</p>
            <div class="botoes centro">
                <button type="button" class="botao botao-grande botao-verde" data-nivel="facil" data-pares="4">🐣 Fácil <small><?= str_repeat('⭐', (int) ($conquistas['memoria:facil'] ?? 0)) ?></small></button>
                <button type="button" class="botao botao-grande botao-vermelho" data-nivel="dificil" data-pares="8">🦁 Difícil <small><?= str_repeat('⭐', (int) ($conquistas['memoria:dificil'] ?? 0)) ?></small></button>
            </div>
        </div>
        <p class="memoria-placar" data-memoria-placar hidden></p>
        <div class="memoria-mesa" data-memoria-mesa></div>
        <div class="quiz-fim" data-memoria-fim hidden>
            <div class="confete" data-confete aria-hidden="true"></div>
            <h2 class="titulo-secao">Muito bem!</h2>
            <p class="estrelas-grandes" data-memoria-estrelas aria-live="polite"></p>
            <p class="secao-sub" data-memoria-texto></p>
            <div class="botoes centro">
                <button type="button" class="botao botao-grande botao-roxo" data-memoria-denovo>🔁 Jogar de novo</button>
                <a class="botao botao-grande botao-verde" href="/cantinho">🏠 Meu cantinho</a>
            </div>
        </div>
    </div>
</section>
