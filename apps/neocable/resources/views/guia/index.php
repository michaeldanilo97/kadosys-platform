<?php
use Neo\Core\CatalogoNeo;
use Neo\Core\GuiaCategorias;
use Neo\Core\Icone;
use Neo\Core\View;

$b = $config['base_path'] ?? '';
$mapa = [];
foreach (GuiaCategorias::CATEGORIAS as $cid => $c) {
    $mapa[$cid] = ['titulo' => $c['curto'], 'icone' => $c['icone'], 'cor' => $c['cor']];
}
$semVinculo = array_sum(array_map('count', $porCategoria)) === 0;
$fonte = CatalogoNeo::fonte();
$porGrupo = [];
foreach (CatalogoNeo::linhas() as $slug => $l) {
    $porGrupo[$l['grupo']][$slug] = $l;
}
$pilula = static function (?string $cat) use ($b, $podeEditar): string {
    if (!GuiaCategorias::existe($cat)) {
        return '<span class="guia-sem-cena">Categoria não definida' . ($podeEditar ? ' · <a href="' . $b . '/comercial/guia/familias">definir</a>' : '') . '</span>';
    }
    $c = GuiaCategorias::CATEGORIAS[$cat];
    return '<a class="guia-pilula" style="--cena:' . View::e($c['cor']) . '" href="' . $b . '/comercial/guia/' . $cat . '"><span aria-hidden="true">' . $c['icone'] . '</span> ' . View::e($c['curto']) . '</a>';
};
?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/guia.css?v=<?= View::assetVersion('assets/css/guia.css') ?>">

<section class="guia-hero">
    <div class="guia-hero-texto">
        <span class="mkt-enviar-selo"><?= Icone::svg('lampada') ?> Guia técnico do vendedor</span>
        <h2>Especificação e aplicação de cada cabo</h2>
        <p>Digite o código UNO, parte da descrição ou a família. A ficha mostra a construção do cabo, a tensão, os dados da tabela do catálogo Neocable e onde ele é aplicado.</p>
        <form class="guia-busca" method="get" action="<?= $b ?>/comercial/guia" role="search">
            <span class="guia-busca-campo"><?= Icone::svg('busca') ?>
            <label class="sr-only" for="guia-q">Buscar código ou família</label>
            <input id="guia-q" type="search" name="q" value="<?= View::e($q) ?>" placeholder="Ex.: código UNO, triplex 16, CAA, protegido 15 kV…" autocomplete="off" autofocus
                data-guia-busca data-url="<?= $b ?>/comercial/guia/busca" data-base="<?= $b ?>/comercial/guia" data-editar="<?= $podeEditar ? '1' : '0' ?>"
                data-categorias="<?= View::e(json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"></span>
            <button class="btn btn-primario btn-energia" type="submit">Buscar</button>
        </form>
    </div>
    <nav class="guia-atalhos" aria-label="Atalhos do guia">
        <a href="<?= $b ?>/comercial/guia/glossario"><span aria-hidden="true">📖</span><strong>Glossário</strong><small>XLPE, HEPR, CA, CC, kV, AWG…</small></a>
        <a href="<?= $b ?>/comercial/concessionarias"><span aria-hidden="true">🏢</span><strong>Padrões das concessionárias</strong><small>Normas de cada distribuidora</small></a>
        <a href="<?= $b ?>/comercial/guia/desafio"><span aria-hidden="true">🏆</span><strong>Desafio</strong><small>Teste o que aprendeu <em data-guia-recorde></em></small></a>
    </nav>
</section>

<section class="guia-resultado" data-guia-resultado aria-live="polite"<?= $q === '' ? ' hidden' : '' ?>>
    <?php if ($q !== ''): ?>
        <?php if ($resultado['produtos'] !== []): ?>
            <h3>Produtos</h3>
            <ul class="guia-lista">
                <?php foreach ($resultado['produtos'] as $p): ?>
                    <li class="guia-res">
                        <a class="guia-prod" href="<?= $b ?>/comercial/guia/produto/<?= $p['id'] ?>">
                            <span class="guia-codigo"><?= View::e($p['codigo']) ?></span>
                            <strong><?= View::e($p['descricao']) ?></strong>
                            <small><?= View::e($p['familia'] ?? 'Sem família') ?></small>
                            <span class="guia-res-linha"><?= $p['linha_nome'] !== null ? View::e($p['linha_nome'] . ($p['tensao'] ? ' · ' . $p['tensao'] : '')) : 'Linha do catálogo não identificada' ?></span>
                            <?php if ($p['atributos'] !== []): ?><span class="guia-attrs"><?php foreach (array_slice($p['atributos'], 0, 4) as $a): ?><span><?= View::e($a) ?></span><?php endforeach; ?></span><?php endif; ?>
                        </a>
                        <span class="guia-res-acoes"><?= $pilula($p['categoria']) ?><a class="btn" href="<?= $b ?>/comercial/guia/produto/<?= $p['id'] ?>">Ficha técnica →</a></span>
                        <?php if ($p['observacao']): ?><p class="guia-obs"><?= View::e($p['observacao']) ?></p><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($resultado['familias'] !== []): ?>
            <h3>Famílias</h3>
            <ul class="guia-lista">
                <?php foreach ($resultado['familias'] as $f): ?>
                    <li class="guia-res"><div class="guia-prod"><strong><?= View::e($f['nome']) ?></strong><small><?= (int) $f['produtos'] ?> produto(s)</small></div><span class="guia-res-acoes"><?= $pilula($f['categoria']) ?></span><?php if ($f['observacao']): ?><p class="guia-obs"><?= View::e($f['observacao']) ?></p><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($resultado['produtos'] === [] && $resultado['familias'] === []): ?>
            <p class="guia-vazio">Nada encontrado para “<?= View::e($q) ?>”. Tente o código UNO, parte da descrição ou o nome da família.</p>
        <?php endif; ?>
    <?php endif; ?>
</section>

<div class="guia-secao-topo" id="linhas"><h2>Linhas de cabos Neocable</h2><a class="btn" href="<?= $b ?>/comercial/guia/glossario">📖 Entender os termos</a></div>
<div class="guia-grupos">
    <?php foreach ($porGrupo as $g => $linhas): ?>
        <section class="guia-grupo">
            <h3><?= View::e(CatalogoNeo::grupos()[$g] ?? $g) ?></h3>
            <ul>
                <?php foreach ($linhas as $slug => $l): $r = CatalogoNeo::resumo($l); ?>
                    <li><a href="<?= $b ?>/comercial/guia/linha/<?= $slug ?>">
                        <strong><?= View::e($l['nome']) ?></strong>
                        <small><?= View::e(trim($r['tensao'] . ($r['secoes'] !== '' ? ' · ' . $r['secoes'] : ''), ' ·')) ?></small>
                        <?php if ($r['construcao'] !== []): ?><span class="guia-attrs"><?php foreach (array_slice($r['construcao'], 0, 3) as $c): ?><span><?= View::e($c) ?></span><?php endforeach; ?></span><?php endif; ?>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
</div>

<?php if ($semVinculo): ?>
    <section class="cartao guia-aviso-vinculo">
        <strong>As famílias ainda não foram ligadas às categorias de aplicação.</strong>
        <?= $podeEditar ? 'Em <a href="' . $b . '/comercial/guia/familias">Categorias das famílias</a> você confere a sugestão de cada uma e salva.' : 'Peça ao gestor para definir a categoria de cada família.' ?>
    </section>
<?php endif; ?>

<div class="guia-secao-topo">
    <h2>Onde cada cabo é aplicado</h2>
    <?php if ($podeEditar): ?><a class="btn" href="<?= $b ?>/comercial/guia/familias"><?= Icone::svg('editar') ?> Categorias das famílias</a><?php endif; ?>
</div>
<section class="guia-cards">
    <?php foreach (GuiaCategorias::CATEGORIAS as $cid => $c): ?>
        <a class="guia-card" href="<?= $b ?>/comercial/guia/<?= $cid ?>" style="--cena: <?= View::e($c['cor']) ?>">
            <?php if ($c['cena'] !== null): ?>
                <span class="guia-card-img"><img src="<?= $b ?>/comercial/guia/<?= $c['cena'] ?>/miniatura" alt="" loading="lazy"></span>
            <?php else: ?>
                <span class="guia-card-img guia-card-icone" aria-hidden="true"><?= $c['icone'] ?></span>
            <?php endif; ?>
            <span class="guia-card-corpo">
                <strong><?= $c['icone'] ?> <?= View::e($c['titulo']) ?></strong>
                <span class="guia-card-resumo"><?= View::e($c['resumo']) ?></span>
                <?php if ($porCategoria[$cid] !== []): ?>
                    <span class="guia-chips"><?php foreach (array_slice($porCategoria[$cid], 0, 4) as $f): ?><span><?= View::e($f['nome']) ?></span><?php endforeach; ?><?= count($porCategoria[$cid]) > 4 ? '<span>+' . (count($porCategoria[$cid]) - 4) . '</span>' : '' ?></span>
                <?php endif; ?>
            </span>
        </a>
    <?php endforeach; ?>
</section>
<p class="sub guia-aviso">Dados técnicos do site <a href="<?= View::e($fonte['site']) ?>" target="_blank" rel="noopener">neocable.com.br</a> e do <a href="<?= View::e($fonte['catalogo']) ?>" target="_blank" rel="noopener"><?= View::e($fonte['catalogo_versao']) ?></a>. A escolha do cabo em obra segue o projeto e o padrão da distribuidora.</p>
<script src="<?= $b ?>/assets/js/guia.js?v=<?= View::assetVersion('assets/js/guia.js') ?>" defer></script>
