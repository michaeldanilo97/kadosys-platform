<?php

use Alelupi\App;
use Alelupi\View;

$amigos = [];

foreach (App::conteudo('turma') as $k => $t) {
    $amigos[] = ['k' => $k, 'nome' => $t['nome'], 'cor' => $t['cor'], 'alegre' => '/assets/img/turma/' . $t['img'] . '-alegre.webp', 'acenando' => '/assets/img/turma/' . $t['img'] . '-acenando.webp'];
}
?>
<section class="secao">
    <?php if (!empty($perfilAtual)): ?>
        <?= View::parcial('cantinho/_topo', ['perfil' => $perfilAtual, 'voltar' => '/brincar']) ?>
    <?php else: ?>
        <p><a class="botao botao-branco" href="/brincar"><span aria-hidden="true">⬅</span> Brincadeiras</a></p>
    <?php endif; ?>
    <h1 class="titulo-secao centro"><?= App::arcoiris($b['nome']) ?></h1>
    <p class="secao-sub centro"><?= App::e($b['dica']) ?></p>
    <div class="br br-<?= App::e($chave) ?>" data-brincar="<?= App::e($chave) ?>" data-amigos="<?= App::e(json_encode($amigos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
        <div data-palco></div>
        <div class="quiz-fim" data-fim hidden>
            <div class="confete" data-confete aria-hidden="true"></div>
            <h2 class="titulo-secao" data-fim-titulo>Muito bem!</h2>
            <p class="estrelas-grandes" data-fim-estrelas></p>
            <p class="secao-sub" data-fim-texto aria-live="polite"></p>
            <div class="botoes centro">
                <button type="button" class="botao botao-grande botao-roxo" data-denovo>🔁 De novo!</button>
                <a class="botao botao-grande botao-verde" href="/brincar">🎈 Outra brincadeira</a>
            </div>
            <?php if (empty($perfilAtual)): ?><p class="fim-entrar"><a href="/entrar">Entre no seu cantinho</a> para guardar as estrelas!</p><?php endif; ?>
        </div>
        <noscript><p class="aviso-leve">Para brincar, ative o JavaScript do navegador.</p></noscript>
    </div>
</section>
