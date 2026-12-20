<?php
use Neo\Core\GuiaCenas;
use Neo\Core\View;

$b = $config['base_path'] ?? '';
$mapa = [];
foreach (GuiaCenas::CENAS as $cid => $c) {
    $mapa[$cid] = ['titulo' => $c['titulo'], 'icone' => $c['icone'], 'cor' => $c['cor']];
}
$dados = ['perguntas' => $perguntas, 'cenas' => $mapa, 'base' => $b . '/comercial/guia'];
?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/guia.css?v=<?= View::assetVersion('assets/css/guia.css') ?>">
<div class="guia-desafio" data-desafio="<?= View::e(json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
    <section data-tela="inicio" class="guia-d-card guia-d-inicio">
        <span class="guia-trofeu grande" aria-hidden="true">🏆</span>
        <h2>Desafio do vendedor</h2>
        <p><?= min(10, count($perguntas)) ?> perguntas sobre todas as aplicações. Você tem 15 segundos por pergunta: quanto mais rápido, mais pontos, e acertos seguidos dão bônus.</p>
        <p class="sub">Use as teclas 1 a 4 para responder e Enter para seguir.</p>
        <p data-guia-recorde class="guia-recorde"></p>
        <div class="guia-hud-acoes" style="justify-content:center">
            <a class="btn" href="<?= $b ?>/comercial/guia">Voltar ao guia</a>
            <button type="button" class="btn btn-primario btn-energia" data-d-comecar>Começar ▶</button>
            <button type="button" class="botao-icone" data-som title="Som">🔊</button>
        </div>
    </section>
    <section data-tela="jogo" class="guia-d-card" hidden>
        <header class="guia-d-topo"><span data-d-num></span><span data-d-cena class="guia-d-cena"></span><span class="guia-d-placar"><b data-placar>0 pts</b> <small data-seq></small></span></header>
        <div class="guia-d-tempo"><span data-d-tempo></span></div>
        <h2 data-d-pergunta></h2>
        <div class="guia-opcoes" data-d-opcoes></div>
        <p class="guia-feedback" data-d-feedback hidden></p>
        <div class="guia-hud-acoes"><button type="button" class="btn btn-primario btn-energia" data-d-proxima hidden>Próxima →</button></div>
    </section>
    <section data-tela="fim" class="guia-d-card guia-d-inicio" hidden>
        <span class="guia-trofeu grande" aria-hidden="true">🎉</span>
        <h2 data-d-total></h2>
        <p data-d-recorde class="guia-recorde"></p>
        <div data-d-rever class="guia-d-rever"></div>
        <div class="guia-hud-acoes" style="justify-content:center">
            <a class="btn" href="<?= $b ?>/comercial/guia">Voltar ao guia</a>
            <button type="button" class="btn btn-primario btn-energia" data-d-de-novo>↻ Jogar de novo</button>
        </div>
        <div class="guia-confete" data-confete aria-hidden="true"></div>
    </section>
</div>
<script src="<?= $b ?>/assets/js/guia.js?v=<?= View::assetVersion('assets/js/guia.js') ?>" defer></script>
