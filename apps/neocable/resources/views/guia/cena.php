<?php
use Neo\Core\GuiaCenas;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\MktMaterial;

$b = $config['base_path'] ?? '';
$ids = array_keys(GuiaCenas::CENAS);
$prox = $ids[(array_search($id, $ids, true) + 1) % count($ids)];
$dados = [
    'id' => $id,
    'passos' => $cena['passos'],
    'quiz' => $cena['quiz'],
    'proxima' => ['url' => $b . '/comercial/guia/' . $prox, 'titulo' => GuiaCenas::CENAS[$prox]['titulo']],
    'voltar' => $b . '/comercial/guia',
];
?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/guia-cena.css?v=<?= View::assetVersion('assets/css/guia-cena.css') ?>">
<link rel="stylesheet" href="<?= $b ?>/assets/css/guia.css?v=<?= View::assetVersion('assets/css/guia.css') ?>">

<div class="guia-jogo" style="--cena: <?= View::e($cena['cor']) ?>" data-guia="<?= View::e(json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
    <header class="guia-topo">
        <a class="botao-icone" href="<?= $b ?>/comercial/guia" title="Voltar ao guia" aria-label="Voltar ao guia">←</a>
        <div class="guia-topo-titulo">
            <span class="guia-emoji" aria-hidden="true"><?= $cena['icone'] ?></span>
            <div><h2><?= View::e($cena['titulo']) ?></h2><p><?= View::e($cena['subtitulo']) ?></p></div>
        </div>
        <ol class="guia-progresso" data-progresso aria-label="Progresso"></ol>
        <div class="guia-topo-acoes">
            <span class="guia-pontos" data-pontos title="Erros nesta partida">✦ 0</span>
            <button type="button" class="botao-icone" data-som title="Som" aria-pressed="true">🔊</button>
            <button type="button" class="botao-icone" data-tela-cheia title="Tela cheia"><?= Icone::svg('expandir') ?></button>
        </div>
    </header>

    <div class="guia-palco" data-palco>
        <div class="guia-tela"><?php $cenaId = $id; $classes = ''; $rotuloSvg = $cena['titulo'] . ': ' . $cena['resumo']; require __DIR__ . '/partes-svg.php'; ?></div>

        <section class="guia-hud" data-hud aria-live="polite">
            <div class="guia-hud-tipo" data-hud-tipo></div>
            <h3 data-hud-titulo></h3>
            <p data-hud-texto></p>
            <div class="guia-opcoes" data-hud-opcoes></div>
            <p class="guia-feedback" data-hud-feedback hidden></p>
            <div class="guia-hud-acoes">
                <button type="button" class="btn" data-voltar>← Voltar</button>
                <button type="button" class="btn guia-btn-dica" data-dica hidden>💡 Dica</button>
                <button type="button" class="btn btn-primario btn-energia" data-proximo>Próximo →</button>
            </div>
        </section>

        <section class="guia-final" data-final hidden>
            <div class="guia-final-card">
                <div class="guia-estrelas" data-estrelas aria-label="Estrelas"></div>
                <h3 data-final-titulo></h3>
                <p data-final-texto></p>
                <div class="guia-hud-acoes">
                    <button type="button" class="btn" data-jogar-de-novo>↻ Jogar de novo</button>
                    <a class="btn" href="<?= $b ?>/comercial/guia">Voltar ao guia</a>
                    <a class="btn btn-primario btn-energia" href="<?= View::e($dados['proxima']['url']) ?>">Próxima: <?= View::e($dados['proxima']['titulo']) ?> →</a>
                </div>
            </div>
            <div class="guia-confete" data-confete aria-hidden="true"></div>
        </section>
    </div>
</div>

<section class="guia-info">
    <article class="cartao">
        <h2>Famílias desta aplicação</h2>
        <?php if ($familias === []): ?>
            <p class="sub">Nenhuma família foi vinculada a esta aplicação ainda.</p>
        <?php else: ?>
            <ul class="guia-familias">
                <?php foreach ($familias as $f): ?>
                    <li class="<?= $destaque === $f['id'] ? 'destaque' : '' ?>">
                        <a href="<?= $b ?>/comercial/produtos?familia=<?= $f['id'] ?>"><strong><?= View::e($f['nome']) ?></strong> <small><?= (int) $f['produtos'] ?> produto(s)</small></a>
                        <?php if ($f['observacao'] !== null): ?><p><?= View::e($f['observacao']) ?></p><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p class="sub guia-aviso">Orientação geral para o atendimento. A especificação de cada produto vem da descrição cadastrada, e a escolha do cabo em obra segue o projeto e a norma da distribuidora.</p>
    </article>
    <?php if ($materiais !== []): ?>
        <article class="cartao">
            <h2>Materiais para enviar</h2>
            <ul class="guia-materiais">
                <?php foreach ($materiais as $m): [$tr, $ti] = MktMaterial::TIPOS[$m['tipo']] ?? MktMaterial::TIPOS['outro']; ?>
                    <li><a href="<?= $b ?>/comercial/vitrine/<?= (int) $m['id'] ?>"><span aria-hidden="true"><?= $ti ?></span> <?= View::e($m['titulo']) ?> <small><?= View::e($tr) ?></small></a></li>
                <?php endforeach; ?>
            </ul>
        </article>
    <?php endif; ?>
</section>
<script src="<?= $b ?>/assets/js/guia.js?v=<?= View::assetVersion('assets/js/guia.js') ?>" defer></script>
