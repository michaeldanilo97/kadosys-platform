<?php
use Neo\Core\CatalogoNeo;
use Neo\Core\GuiaCenas;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\MktMaterial;

$b = $config['base_path'] ?? '';
if ($cena !== null) {
    $cenaId = $categoria['cena'];
    $ids = array_keys(GuiaCenas::CENAS);
    $prox = $ids[(array_search($cenaId, $ids, true) + 1) % count($ids)];
    $dados = [
        'id' => $cenaId,
        'passos' => $cena['passos'],
        'quiz' => $cena['quiz'],
        'proxima' => ['url' => $b . '/comercial/guia/' . $prox, 'titulo' => GuiaCenas::CENAS[$prox]['titulo']],
        'voltar' => $b . '/comercial/guia',
    ];
}
?>
<?php if ($cena !== null): ?><link rel="stylesheet" href="<?= $b ?>/assets/css/guia-cena.css?v=<?= View::assetVersion('assets/css/guia-cena.css') ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/guia.css?v=<?= View::assetVersion('assets/css/guia.css') ?>">

<div class="guia-secao-topo" style="margin-top:0"><a class="btn" href="<?= $b ?>/comercial/guia">← Voltar ao guia</a></div>

<section class="cartao guia-cat" style="--cena: <?= View::e($categoria['cor']) ?>">
    <span class="guia-rotulo">Categoria de aplicação</span>
    <h2><span aria-hidden="true"><?= $categoria['icone'] ?></span> <?= View::e($categoria['titulo']) ?></h2>
    <p class="guia-cat-resumo"><?= View::e($categoria['resumo']) ?></p>
    <ul class="guia-cat-texto"><?php foreach ($categoria['texto'] as $t): ?><li><?= View::e($t) ?></li><?php endforeach; ?></ul>
    <h3 class="guia-rotulo">Linhas Neocable para esta aplicação</h3>
    <div class="guia-linhas-cat">
        <?php foreach ($categoria['linhas'] as $slug): $l = CatalogoNeo::linha($slug); if ($l === null) { continue; } $r = CatalogoNeo::resumo($l); ?>
            <a href="<?= $b ?>/comercial/guia/linha/<?= $slug ?>"><strong><?= View::e($l['nome']) ?></strong><small><?= View::e(trim($r['tensao'] . ($r['secoes'] !== '' ? ' · ' . $r['secoes'] : ''), ' ·')) ?></small></a>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($cena !== null): ?>
<details class="guia-anim"<?= '' ?>>
    <summary>▶ Ver a instalação passo a passo (animação)</summary>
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
        <div class="guia-tela"><?php $classes = ''; $rotuloSvg = $cena['titulo'] . ': ' . $cena['resumo']; require __DIR__ . '/partes-svg.php'; ?></div>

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

</details>
<?php endif; ?>

<section class="guia-info">
    <article class="cartao">
        <h2>Famílias desta categoria</h2>
        <?php if ($familias === []): ?>
            <p class="sub">Nenhuma família foi ligada a esta categoria ainda.</p>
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
        <p class="sub guia-aviso">A escolha do cabo em obra segue o projeto e o padrão da distribuidora.</p>
    </article>
    <article class="cartao">
        <h2>Padrões das concessionárias</h2>
        <?php if ($padroes === []): ?>
            <p class="sub">Nenhum padrão cadastrado para esta categoria. <a href="<?= $b ?>/comercial/concessionarias">Ver concessionárias</a>.</p>
        <?php else: ?>
            <ul class="guia-padroes">
                <?php foreach ($padroes as $pd): ?>
                    <li><a href="<?= $b ?>/comercial/concessionarias/<?= (int) $pd['concessionaria_id'] ?>"><strong><?= View::e($pd['concessionaria']) ?></strong> <?= View::e($pd['titulo']) ?></a>
                        <small><?= View::e(implode(' · ', array_filter([$pd['documento'], $pd['revisao'] ? 'rev. ' . $pd['revisao'] : null]))) ?></small></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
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
