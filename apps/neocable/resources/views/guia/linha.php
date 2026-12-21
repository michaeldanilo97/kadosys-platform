<?php
use Neo\Core\CatalogoNeo;
use Neo\Core\GuiaCategorias;
use Neo\Core\View;

$b = $config['base_path'] ?? '';
?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/guia.css?v=<?= View::assetVersion('assets/css/guia.css') ?>">

<div class="guia-secao-topo" style="margin-top:0">
    <a class="btn" href="<?= $b ?>/comercial/guia#linhas">← Linhas do catálogo</a>
    <a class="btn" href="<?= $b ?>/comercial/guia/glossario">📖 Glossário</a>
</div>

<section class="cartao">
    <span class="guia-rotulo"><?= View::e(CatalogoNeo::grupos()[$linha['grupo']] ?? '') ?></span>
    <h2 style="margin-top:.2rem"><?= View::e($linha['titulo']) ?></h2>
    <?php if ($categorias !== []): ?>
        <div class="guia-prod-meta">
            <?php foreach ($categorias as $cid): $c = GuiaCategorias::CATEGORIAS[$cid]; ?>
                <a class="guia-pilula" style="--cena:<?= View::e($c['cor']) ?>" href="<?= $b ?>/comercial/guia/<?= $cid ?>"><?= $c['icone'] ?> <?= View::e($c['curto']) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php $fichaCompacta = false; require __DIR__ . '/_ficha.php'; ?>
</section>

<section class="cartao">
    <h2>Tabelas técnicas</h2>
    <?php if ($linha['tabelas'] === []): ?>
        <p class="sub">No catálogo técnico, a tabela desta linha é publicada como imagem. Consulte o PDF da linha no link da ficha acima.</p>
    <?php else: ?>
        <div class="guia-filtro"><label class="sr-only" for="filtro-tab">Filtrar linhas das tabelas</label>
            <input id="filtro-tab" type="search" placeholder="Filtrar por seção, formação ou código…" data-filtro="[data-linha-tabela]"><small data-filtro-total></small></div>
        <?php foreach ($linha['tabelas'] as $tb): $rows = $tb['linhas']; ?>
            <?php require __DIR__ . '/_tabela.php'; ?>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<section class="guia-info">
    <article class="cartao">
        <h2>Produtos do cadastro nesta linha <small class="sub">(<?= count($produtos) ?>)</small></h2>
        <?php if ($produtos === []): ?>
            <p class="sub">Nenhum produto ativo com descrição que identifique esta linha.</p>
        <?php else: ?>
            <div class="guia-filtro"><label class="sr-only" for="filtro-prod">Filtrar produtos</label>
                <input id="filtro-prod" type="search" placeholder="Filtrar produtos…" data-filtro="[data-produto-linha]"><small data-filtro-total></small></div>
            <ul class="guia-prod-lista">
                <?php foreach ($produtos as $p): ?>
                    <li data-produto-linha><a href="<?= $b ?>/comercial/guia/produto/<?= $p['id'] ?>"><span class="guia-codigo"><?= View::e($p['codigo']) ?></span> <?= View::e($p['descricao']) ?></a>
                        <?php if (!$p['tabela']): ?><small class="guia-sem-tabela" title="Não há linha da tabela do catálogo que corresponda exatamente">sem linha na tabela</small><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>
    <article class="cartao">
        <h2>Padrões das concessionárias</h2>
        <?php if ($padroes === []): ?>
            <p class="sub">Nenhum padrão cadastrado para esta linha. <a href="<?= $b ?>/comercial/concessionarias">Ver concessionárias</a>.</p>
        <?php else: ?>
            <ul class="guia-padroes">
                <?php foreach ($padroes as $pd): ?>
                    <li><a href="<?= $b ?>/comercial/concessionarias/<?= (int) $pd['concessionaria_id'] ?>"><strong><?= View::e($pd['concessionaria']) ?></strong> <?= View::e($pd['titulo']) ?></a>
                        <small><?= View::e(implode(' · ', array_filter([$pd['documento'], $pd['revisao'] ? 'rev. ' . $pd['revisao'] : null]))) ?></small></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>
</section>
<script src="<?= $b ?>/assets/js/guia.js?v=<?= View::assetVersion('assets/js/guia.js') ?>" defer></script>
