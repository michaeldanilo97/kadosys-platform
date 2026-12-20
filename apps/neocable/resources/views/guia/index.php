<?php
use Neo\Core\GuiaCenas;
use Neo\Core\Icone;
use Neo\Core\View;

$b = $config['base_path'] ?? '';
$mapa = [];
foreach (GuiaCenas::CENAS as $cid => $c) {
    $mapa[$cid] = ['titulo' => $c['titulo'], 'icone' => $c['icone'], 'cor' => $c['cor']];
}
$semVinculo = array_sum(array_map('count', $porCena)) === 0;
?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/guia.css?v=<?= View::assetVersion('assets/css/guia.css') ?>">

<section class="guia-hero">
    <div class="guia-hero-texto">
        <span class="mkt-enviar-selo"><?= Icone::svg('lampada') ?> Guia de aplicação</span>
        <h2>Onde e como cada cabo é instalado</h2>
        <p>Digite o código UNO, parte da descrição ou a família. Depois veja a aplicação em uma cena interativa, passo a passo.</p>
        <form class="guia-busca" method="get" action="<?= $b ?>/comercial/guia" role="search">
            <span class="guia-busca-campo"><?= Icone::svg('busca') ?>
            <label class="sr-only" for="guia-q">Buscar código ou família</label>
            <input id="guia-q" type="search" name="q" value="<?= View::e($q) ?>" placeholder="Ex.: código UNO, triplex, CAA, 15 kV…" autocomplete="off" autofocus
                data-guia-busca data-url="<?= $b ?>/comercial/guia/busca" data-base="<?= $b ?>/comercial/guia" data-editar="<?= $podeEditar ? '1' : '0' ?>"
                data-cenas="<?= View::e(json_encode($mapa, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"></span>
            <button class="btn btn-primario btn-energia" type="submit">Buscar</button>
        </form>
    </div>
    <a class="guia-desafio-card" href="<?= $b ?>/comercial/guia/desafio">
        <span class="guia-trofeu" aria-hidden="true">🏆</span>
        <strong>Desafio do vendedor</strong>
        <small>10 perguntas, contra o relógio</small>
        <em data-guia-recorde></em>
    </a>
</section>

<section class="guia-resultado" data-guia-resultado aria-live="polite"<?= $q === '' ? ' hidden' : '' ?>>
    <?php if ($q !== ''):
        $cartao = static function (?string $cena, ?int $fid, ?string $obs) use ($b, $podeEditar): string {
            if ($cena === null || !GuiaCenas::existe($cena)) {
                return '<span class="guia-sem-cena">Aplicação ainda não definida para esta família' . ($podeEditar ? ' · <a href="' . $b . '/comercial/guia/familias">vincular</a>' : '') . '</span>';
            }
            $c = GuiaCenas::CENAS[$cena];
            return '<a class="guia-ir" style="--cena:' . View::e($c['cor']) . '" href="' . $b . '/comercial/guia/' . $cena . ($fid ? '?familia=' . $fid : '') . '"><span aria-hidden="true">' . $c['icone'] . '</span> ' . View::e($c['titulo']) . ' <b>▶ Ver na prática</b></a>'
                . ($obs ? '<p class="guia-obs">' . View::e($obs) . '</p>' : '');
        };
        ?>
        <?php if ($resultado['produtos'] !== []): ?>
            <h3>Produtos</h3>
            <ul class="guia-lista">
                <?php foreach ($resultado['produtos'] as $p): ?>
                    <li><div class="guia-prod"><span class="guia-codigo"><?= View::e($p['codigo']) ?></span><strong><?= View::e($p['descricao']) ?></strong><small><?= View::e($p['familia'] ?? 'Sem família') ?><?= $p['unidade'] ? ' · ' . View::e($p['unidade']) : '' ?></small></div><?= $cartao($p['cena'], $p['familia_id'], $p['observacao']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($resultado['familias'] !== []): ?>
            <h3>Famílias</h3>
            <ul class="guia-lista">
                <?php foreach ($resultado['familias'] as $f): ?>
                    <li><div class="guia-prod"><strong><?= View::e($f['nome']) ?></strong><small><?= (int) $f['produtos'] ?> produto(s)</small></div><?= $cartao($f['cena'], $f['id'], $f['observacao']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($resultado['produtos'] === [] && $resultado['familias'] === []): ?>
            <p class="guia-vazio">Nada encontrado para “<?= View::e($q) ?>”. Tente o código UNO, parte da descrição ou o nome da família.</p>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php if ($semVinculo): ?>
    <section class="cartao guia-aviso-vinculo">
        <strong>As famílias ainda não foram ligadas às aplicações.</strong>
        <?= $podeEditar ? 'Em <a href="' . $b . '/comercial/guia/familias">Vincular famílias</a> você confere a sugestão de cada uma e salva. Até lá, a busca mostra o produto sem a aplicação.' : 'Peça ao gestor para vincular as famílias. As cenas abaixo já podem ser jogadas.' ?>
    </section>
<?php endif; ?>

<div class="guia-secao-topo">
    <h2>Aplicações</h2>
    <?php if ($podeEditar): ?><a class="btn" href="<?= $b ?>/comercial/guia/familias"><?= Icone::svg('editar') ?> Vincular famílias</a><?php endif; ?>
</div>
<section class="guia-cards">
    <?php foreach (GuiaCenas::CENAS as $cid => $c): ?>
        <a class="guia-card" href="<?= $b ?>/comercial/guia/<?= $cid ?>" style="--cena: <?= View::e($c['cor']) ?>">
            <span class="guia-card-img"><img src="<?= $b ?>/comercial/guia/<?= $cid ?>/miniatura" alt="" loading="lazy"><span class="guia-play" aria-hidden="true">▶</span></span>
            <span class="guia-card-corpo">
                <span class="guia-card-topo"><strong><?= $c['icone'] ?> <?= View::e($c['titulo']) ?></strong><span class="guia-estrelas mini" data-guia-estrelas="<?= $cid ?>"></span></span>
                <small><?= View::e($c['subtitulo']) ?></small>
                <span class="guia-card-resumo"><?= View::e($c['resumo']) ?></span>
                <?php if ($porCena[$cid] !== []): ?>
                    <span class="guia-chips"><?php foreach (array_slice($porCena[$cid], 0, 4) as $f): ?><span><?= View::e($f['nome']) ?></span><?php endforeach; ?><?= count($porCena[$cid]) > 4 ? '<span>+' . (count($porCena[$cid]) - 4) . '</span>' : '' ?></span>
                <?php endif; ?>
            </span>
        </a>
    <?php endforeach; ?>
</section>
<p class="sub guia-aviso">Orientação geral para o atendimento. A especificação de cada produto vem da descrição cadastrada, e a escolha do cabo em obra segue o projeto e a norma da distribuidora.</p>
<script src="<?= $b ?>/assets/js/guia.js?v=<?= View::assetVersion('assets/js/guia.js') ?>" defer></script>
