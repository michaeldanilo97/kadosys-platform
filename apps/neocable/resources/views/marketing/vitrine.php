<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\MktCampanha;
use Neo\Models\MktMaterial;

$b = $config['base_path'] ?? '';
$url = static fn (array $mudar) => $b . '/comercial/vitrine?' . http_build_query(array_filter(array_merge(['aba' => $aba, 'tipo' => $filtros['tipo'], 'familia' => $filtros['familia'] ?: null, 'busca' => $filtros['busca']], $mudar), static fn ($v) => $v !== null && $v !== '' && $v !== 'todos'));
$modo = 'vitrine';
?>
<div class="mkt">
<?php if ($campanhas !== []): ?>
    <section class="mkt-palco" data-carrossel aria-roledescription="carrossel" aria-label="Campanhas ativas">
        <?php foreach ($campanhas as $i => $c): ?>
            <a class="mkt-slide<?= $i === 0 ? ' ativo' : '' ?>" href="<?= $b ?>/comercial/vitrine/campanhas/<?= $c['id'] ?>" style="--c: <?= View::e($c['cor']) ?>" data-slide>
                <?php if ($c['banner_arquivo'] !== null): ?><img src="<?= $b ?>/comercial/vitrine/campanhas/<?= $c['id'] ?>/banner" alt=""><?php endif; ?>
                <span class="mkt-slide-veu"></span>
                <span class="mkt-slide-texto">
                    <span class="mkt-slide-selo"><?= Icone::svg('megafone') ?> Campanha<?= !$c['lida'] ? ' · <b>nova para você</b>' : '' ?></span>
                    <strong><?= View::e($c['titulo']) ?></strong>
                    <?php if ($c['slogan']): ?><em><?= View::e($c['slogan']) ?></em><?php endif; ?>
                    <span class="mkt-slide-rodape"><span class="mkt-contagem"><?= Icone::svg('relogio') ?> <?= View::e(MktCampanha::prazoTexto($c)) ?></span><span class="btn btn-vidro btn-pequeno">Ver briefing →</span></span>
                </span>
            </a>
        <?php endforeach; ?>
        <?php if (count($campanhas) > 1): ?><div class="mkt-pontos"><?php foreach ($campanhas as $i => $c): ?><button type="button" data-ir="<?= $i ?>" aria-label="Campanha <?= $i + 1 ?>"<?= $i === 0 ? ' class="ativo"' : '' ?>></button><?php endforeach; ?></div><?php endif; ?>
    </section>
<?php else: ?>
    <section class="mkt-palco mkt-palco-vazio">
        <span class="mkt-slide-texto"><span class="mkt-slide-selo"><?= Icone::svg('vitrine') ?> Vitrine de marketing</span><strong>Tudo o que você precisa para vender.</strong><em>Catálogos, fichas técnicas, banners e vídeos, sempre na versão certa.</em></span>
    </section>
<?php endif; ?>

<section class="mkt-barra">
    <nav class="segmentado" aria-label="Mostrar">
        <a href="<?= View::e($url(['aba' => 'todos'])) ?>"<?= $aba === 'todos' ? ' class="ativo" aria-current="true"' : '' ?>>Todos</a>
        <a href="<?= View::e($url(['aba' => 'favoritos'])) ?>"<?= $aba === 'favoritos' ? ' class="ativo" aria-current="true"' : '' ?>>★ Favoritos</a>
    </nav>
    <form method="get" action="<?= $b ?>/comercial/vitrine" class="mkt-busca">
        <input type="hidden" name="aba" value="<?= View::e($aba) ?>"><input type="hidden" name="tipo" value="<?= View::e($filtros['tipo']) ?>">
        <label class="busca-campo"><?= Icone::svg('busca') ?><span class="sr-only">Buscar</span><input type="search" name="busca" value="<?= View::e($filtros['busca']) ?>" placeholder="Buscar catálogo, ficha, campanha…" data-filtrar-cartoes=".mkt-grade .mkt-card"></label>
        <?php if ($familias !== []): ?>
            <select name="familia" aria-label="Família de cabos" data-enviar-ao-mudar><option value="">Todas as famílias</option><?php foreach ($familias as $id => $nome): ?><option value="<?= $id ?>"<?= (int) $id === $filtros['familia'] ? ' selected' : '' ?>><?= View::e($nome) ?></option><?php endforeach; ?></select>
        <?php endif; ?>
    </form>
    <div class="mkt-atalhos">
        <a class="btn btn-pequeno" href="<?= $b ?>/comercial/vitrine/envios"><?= Icone::svg('compartilhar') ?> Meus envios</a>
        <a class="btn btn-pequeno" href="<?= $b ?>/comercial/vitrine/pedidos"><?= Icone::svg('mais') ?> Pedir material</a>
    </div>
</section>

<nav class="mkt-tipos" aria-label="Tipo">
    <a href="<?= View::e($url(['tipo' => null])) ?>" class="<?= $filtros['tipo'] === '' ? 'ativo' : '' ?>">✨ Tudo</a>
    <?php foreach (MktMaterial::TIPOS as $k => [$rot, $ic, $cor]): ?>
        <a href="<?= View::e($url(['tipo' => $k])) ?>" class="<?= $filtros['tipo'] === $k ? 'ativo' : '' ?>" style="--tipo: <?= $cor ?>"><?= $ic ?> <?= View::e($rot) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($envios !== [] && $aba === 'todos' && $filtros['busca'] === '' && $filtros['tipo'] === ''): ?>
    <section class="mkt-pulso-envios" aria-label="Seus últimos envios">
        <span class="mkt-pulso-titulo"><span class="auth-pulso"></span> Seus envios</span>
        <?php foreach ($envios as $e): ?>
            <a href="<?= $b ?>/comercial/vitrine/envios" class="mkt-envio-chip<?= (int) $e['aberturas'] > 0 ? ' aberto' : '' ?>">
                <strong><?= View::e($e['cliente'] ?: ($e['rotulo'] ?: 'Sem destinatário')) ?></strong>
                <small><?= View::e($e['titulo']) ?> · <?= (int) $e['aberturas'] > 0 ? 'abriu ' . (int) $e['aberturas'] . 'x' : 'ainda não abriu' ?></small>
            </a>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php if ($materiais === []): ?>
    <section class="cartao vazio"><div class="ic"><?= Icone::svg('vitrine') ?></div>
        <h2><?= $aba === 'favoritos' ? 'Nenhum favorito ainda' : 'Nada por aqui ainda' ?></h2>
        <p><?= $aba === 'favoritos' ? 'Toque na estrela dos materiais que você mais usa para tê-los sempre à mão.' : 'Quando o marketing publicar catálogos, banners e fichas, eles aparecem aqui. Precisa de algo? Peça ao marketing.' ?></p>
        <a class="btn btn-primario" href="<?= $b ?>/comercial/vitrine/pedidos"><?= Icone::svg('mais') ?> Pedir material</a>
    </section>
<?php else: ?>
    <section class="mkt-grade">
        <?php foreach ($materiais as $m) { require __DIR__ . '/partes-card.php'; } ?>
    </section>
<?php endif; ?>
</div>
<?php require __DIR__ . '/partes-compartilhar.php'; ?>
