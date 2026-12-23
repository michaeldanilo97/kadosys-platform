<?php

use Alelupi\App;
use Alelupi\View;

$cores = ['#FF3B5C', '#FF8A00', '#FFD400', '#2ECC52', '#1FA8FF', '#A24BFF', '#FF5CC0', '#8B5A2B', '#7ED6FF', '#B8F28C', '#FFE7B3', '#5A1FA0', '#3B3B3B', '#FFFFFF'];
$video = $desenho['video'] ? (App::conteudo('videos')[$desenho['video']] ?? null) : null;
?>
<section class="secao">
    <?= View::parcial('cantinho/_topo', ['perfil' => $perfil, 'voltar' => '/cantinho/pintar']) ?>
    <h1 class="titulo-secao centro"><?= App::arcoiris($desenho['nome']) ?></h1>
    <?php if ($video): ?><p class="secao-sub centro">📖 <?= App::e($video['historia']) ?> · <?= App::e($video['biblia']) ?></p><?php endif; ?>
    <div class="pintura" data-pintura data-chave="<?= App::e($chave) ?>">
        <div class="pintura-tela" data-pintura-tela><?= $svg ?></div>
        <div class="pintura-lado">
            <div class="paleta" role="radiogroup" aria-label="Cores">
                <?php foreach ($cores as $i => $c): ?>
                    <button type="button" class="cor<?= $i === 0 ? ' escolhida' : '' ?>" style="--c:<?= $c ?>" data-cor="<?= $c ?>" role="radio" aria-checked="<?= $i === 0 ? 'true' : 'false' ?>" aria-label="Cor <?= $i + 1 ?><?= $c === '#FFFFFF' ? ' (borracha)' : '' ?>"><?= $c === '#FFFFFF' ? '🧽' : '' ?></button>
                <?php endforeach; ?>
            </div>
            <p class="pintura-progresso" data-pintura-progresso aria-live="polite"></p>
            <div class="botoes centro">
                <button type="button" class="botao botao-azul" data-pintura-desfazer>↩️ Desfazer</button>
                <button type="button" class="botao botao-branco" data-pintura-limpar>🧹 Limpar</button>
                <button type="button" class="botao botao-verde" data-pintura-salvar>💾 Salvar desenho</button>
            </div>
        </div>
        <div class="quiz-fim" data-pintura-fim hidden>
            <div class="confete" data-confete aria-hidden="true"></div>
            <h2 class="titulo-secao">Que lindo!</h2>
            <p class="estrelas-grandes" aria-hidden="true"><span>⭐</span><span>⭐</span><span>⭐</span></p>
            <p class="secao-sub">Você pintou o desenho todo!</p>
            <div class="botoes centro">
                <button type="button" class="botao botao-grande botao-verde" data-pintura-salvar>💾 Salvar desenho</button>
                <a class="botao botao-grande botao-roxo" href="/cantinho/pintar">🖍️ Outro desenho</a>
            </div>
        </div>
    </div>
</section>
