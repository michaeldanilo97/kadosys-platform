<?php

/** Botao flutuante do Alelupi: fundo, ponteiro do mouse, som e festa. As escolhas ficam no aparelho. */
$temas = ['auto' => ['🪄', 'Automático'], 'sol' => ['☀️', 'Dia'], 'noite' => ['🌙', 'Noite'], 'natal' => ['🎄', 'Natal'], 'mar' => ['🐠', 'Mar'], 'doces' => ['🍭', 'Doces'], 'arco' => ['🌈', 'Arco-íris']];
$ponteiros = ['varinha' => 'Varinha', 'estrela' => 'Estrela', 'ari' => 'Ari', 'lele' => 'Lelê', 'luna' => 'Luna', 'pipo' => 'Pipo', 'dourada' => 'Varinha dourada', 'normal' => 'Normal'];
?>
<div class="magia" data-magia data-total="<?= (int) $total ?>">
    <p class="magia-dica" data-magia-dica role="status" hidden></p>
    <button type="button" class="magia-botao" data-magia-abrir aria-expanded="false" aria-controls="magia-painel">
        <img src="/assets/img/turma/alelupi-alegre.webp" alt="" width="90" height="70">
        <span class="sr">Caixa mágica do Alelupi</span>
        <span class="magia-brilho" aria-hidden="true">✨</span>
    </button>
    <div class="magia-painel" id="magia-painel" role="dialog" aria-label="Caixa mágica" hidden>
        <div class="magia-cabeca">
            <h2>Caixa mágica <span aria-hidden="true">✨</span></h2>
            <button type="button" class="magia-fechar" data-magia-fechar aria-label="Fechar">✕</button>
        </div>
        <h3>Mudar o fundo</h3>
        <div class="magia-grade" role="group" aria-label="Fundo">
            <?php foreach ($temas as $k => [$e, $n]): ?>
                <button type="button" class="magia-op" data-tema-op="<?= $k ?>" aria-pressed="false"<?= $k === 'arco' ? ' data-premio' : '' ?>><span aria-hidden="true"><?= $e ?></span> <?= $n ?></button>
            <?php endforeach; ?>
        </div>
        <div class="magia-mouse">
            <h3>Ponteiro do mouse</h3>
            <div class="magia-grade" role="group" aria-label="Ponteiro do mouse">
                <?php foreach ($ponteiros as $k => $n): ?>
                    <button type="button" class="magia-op magia-pont" data-ponteiro-op="<?= $k ?>" aria-pressed="false" aria-label="<?= $n ?>" title="<?= $n ?>"<?= $k === 'dourada' ? ' data-premio' : '' ?>><?php if ($k === 'normal'): ?><span aria-hidden="true">↖</span><?php else: ?><img src="/assets/img/cursor/<?= $k ?>.png" alt="" width="40" height="40" loading="lazy"><?php endif; ?></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="magia-chaves">
            <button type="button" class="magia-op" data-som aria-pressed="true"><span aria-hidden="true">🔊</span> Som</button>
            <button type="button" class="magia-op" data-efeitos aria-pressed="true"><span aria-hidden="true">✨</span> Efeitos</button>
        </div>
        <p class="magia-tesouro"><span aria-hidden="true">⭐</span> Estrelas escondidas: <b data-tesouro-conta>0</b> de <?= (int) $total ?><small data-tesouro-dica>Tem uma em cada página. Ache todas e ganhe a varinha dourada e o fundo arco-íris!</small></p>
        <button type="button" class="botao botao-largo botao-azul magia-instalar" data-instalar hidden><span aria-hidden="true">📲</span> Colocar o Alelupi na tela</button>
        <button type="button" class="botao botao-largo botao-rosa" data-festa><span aria-hidden="true">🎉</span> Fazer uma festa!</button>
    </div>
</div>
