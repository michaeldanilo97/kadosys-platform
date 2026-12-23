<?php

use Alelupi\App;
use Alelupi\View;

$dados = ['n' => $n, 'historia' => $video['historia'], 'perguntas' => array_map(static fn (array $p): array => [
    'p' => $p['p'], 'ref' => $p['ref'], 'certa' => $p['certa'], 'opcoes' => $p['opcoes']], $quiz['perguntas'])];
?>
<section class="secao">
    <?= View::parcial('cantinho/_topo', ['perfil' => $perfil, 'voltar' => '/cantinho/quiz']) ?>
    <div class="quiz" data-quiz>
        <script type="application/json" data-quiz-dados><?= json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
        <div class="quiz-capa" data-quiz-capa>
            <img src="/assets/img/videos/<?= App::e($video['imagem']) ?>" alt="" width="640" height="360">
            <h1 class="titulo-secao"><?= App::arcoiris($video['historia']) ?></h1>
            <p class="secao-sub">Música “<?= App::e($video['musica']) ?>” · 📖 <?= App::e($video['biblia']) ?></p>
            <button type="button" class="botao botao-grande botao-verde" data-quiz-comecar><span aria-hidden="true">▶</span> Começar o quiz</button>
        </div>
        <div class="quiz-jogo" data-quiz-jogo hidden>
            <div class="quiz-progresso" aria-hidden="true" data-quiz-bolinhas></div>
            <div class="quiz-pergunta">
                <button type="button" class="ouvir" data-quiz-ouvir aria-label="Ouvir a pergunta">🔊</button>
                <h2 data-quiz-texto aria-live="polite"></h2>
            </div>
            <div class="quiz-opcoes" data-quiz-opcoes></div>
            <p class="quiz-ref" data-quiz-ref></p>
            <button type="button" class="botao botao-grande botao-azul" data-quiz-proxima hidden>Próxima <span aria-hidden="true">➡</span></button>
        </div>
        <div class="quiz-fim" data-quiz-fim hidden>
            <div class="confete" data-confete aria-hidden="true"></div>
            <img class="pula" src="/assets/img/turma/alelupi-acenando.webp" alt="" width="240" height="160">
            <h2 class="titulo-secao" data-quiz-parabens></h2>
            <p class="estrelas-grandes" data-quiz-estrelas aria-live="polite"></p>
            <p class="secao-sub" data-quiz-placar></p>
            <div class="botoes centro">
                <button type="button" class="botao botao-grande botao-roxo" data-quiz-denovo><span aria-hidden="true">🔁</span> Jogar de novo</button>
                <a class="botao botao-grande botao-verde" href="/cantinho/quiz"><span aria-hidden="true">📚</span> Outras histórias</a>
            </div>
        </div>
    </div>
</section>
