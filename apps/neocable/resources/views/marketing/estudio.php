<?php
use Neo\Core\Icone;
use Neo\Core\MktArquivos;
use Neo\Core\View;
use Neo\Models\MktMaterial;

$b = $config['base_path'] ?? '';
$url = static fn (array $mudar) => $b . '/marketing/estudio?' . http_build_query(array_filter(array_merge($filtros, $mudar), static fn ($v) => $v !== null && $v !== '' && $v !== 0));
$modo = 'estudio';
$visita = null;
?>
<div class="mkt">
<section class="mkt-estudio-hero">
    <div>
        <span class="mkt-slide-selo"><?= Icone::svg('pincel') ?> Estúdio de marketing</span>
        <h2>Publique uma vez. O comercial usa certo, sempre.</h2>
        <p>Cada material ganha versões, validade e um link rastreável: quando você troca o arquivo, quem já recebeu passa a ver o novo.</p>
        <div class="inicio-acoes">
            <a class="btn btn-primario btn-energia" href="<?= $b ?>/marketing/materiais/novo"><?= Icone::svg('mais') ?> Novo material</a>
            <a class="btn btn-vidro" href="<?= $b ?>/marketing/criador"><?= Icone::svg('estrela') ?> Criar arte</a>
            <a class="btn btn-vidro" href="<?= $b ?>/marketing/campanhas/nova"><?= Icone::svg('megafone') ?> Nova campanha</a>
        </div>
    </div>
    <div class="mkt-kpis vidro">
        <a href="<?= View::e($url(['situacao' => 'publicado'])) ?>"><small>Na vitrine</small><strong><?= (int) ($biblioteca['publicados'] ?? 0) ?></strong></a>
        <a href="<?= View::e($url(['situacao' => 'rascunho'])) ?>"><small>Rascunhos</small><strong><?= (int) ($biblioteca['rascunhos'] ?? 0) ?></strong></a>
        <div class="<?= ($biblioteca['vencendo'] ?? 0) > 0 ? 'atencao' : '' ?>"><small>Vencem em 15 dias</small><strong><?= (int) ($biblioteca['vencendo'] ?? 0) ?></strong></div>
        <div class="<?= ($biblioteca['vencidos'] ?? 0) > 0 ? 'ruim' : '' ?>"><small>Vencidos (fora da vitrine)</small><strong><?= (int) ($biblioteca['vencidos'] ?? 0) ?></strong></div>
        <a href="<?= $b ?>/marketing/pedidos" class="<?= $pedidosNovos > 0 ? 'atencao' : '' ?>"><small>Pedidos novos</small><strong><?= $pedidosNovos ?></strong></a>
    </div>
</section>

<form class="mkt-soltar" method="post" action="<?= $b ?>/marketing/materiais" enctype="multipart/form-data" data-mkt-soltar>
    <?= $csrf ?>
    <input type="file" name="arquivo" accept="<?= MktArquivos::aceitos() ?>" data-mkt-soltar-arquivo hidden>
    <div class="mkt-soltar-alvo" data-mkt-soltar-alvo tabindex="0" role="button" aria-label="Escolher arquivo para publicar">
        <span class="mkt-soltar-ic">⤓</span>
        <strong>Solte um arquivo aqui para publicar rapidinho</strong>
        <small>PDF, imagem, PowerPoint, Word, Excel, MP4 ou ZIP · até <?= intdiv(MktArquivos::MAXIMO, 1048576) ?> MB</small>
    </div>
    <div class="mkt-soltar-form" data-mkt-soltar-form hidden>
        <span class="mkt-soltar-nome" data-mkt-soltar-nome></span>
        <div class="campo"><label for="q-titulo">Título</label><input id="q-titulo" name="titulo" maxlength="150" required data-mkt-soltar-titulo></div>
        <div class="campo"><label for="q-tipo">Tipo</label><select id="q-tipo" name="tipo" data-mkt-soltar-tipo><?php foreach (MktMaterial::TIPOS as $k => [$r, $i]): ?><option value="<?= $k ?>"><?= $i ?> <?= View::e($r) ?></option><?php endforeach; ?></select></div>
        <input type="hidden" name="compartilhavel" value="1">
        <div class="campo"><label for="q-sit">Publicar</label><select id="q-sit" name="situacao"><option value="publicado">Já na vitrine</option><option value="rascunho">Rascunho</option></select></div>
        <button class="btn btn-primario" type="submit"><?= Icone::svg('upload') ?> Publicar</button>
        <button class="btn" type="button" data-mkt-soltar-cancelar>Cancelar</button>
    </div>
</form>

<section class="mkt-barra">
    <nav class="segmentado" aria-label="Situação">
        <?php foreach (['' => 'Ativos', 'publicado' => 'Publicados', 'rascunho' => 'Rascunhos', 'arquivado' => 'Arquivados', 'todos' => 'Todos'] as $k => $rot): ?>
            <a href="<?= View::e($url(['situacao' => $k])) ?>"<?= $filtros['situacao'] === $k ? ' class="ativo" aria-current="true"' : '' ?>><?= $rot ?></a>
        <?php endforeach; ?>
    </nav>
    <form method="get" action="<?= $b ?>/marketing/estudio" class="mkt-busca">
        <input type="hidden" name="situacao" value="<?= View::e($filtros['situacao']) ?>"><input type="hidden" name="tipo" value="<?= View::e($filtros['tipo']) ?>">
        <label class="busca-campo"><?= Icone::svg('busca') ?><span class="sr-only">Buscar</span><input type="search" name="busca" value="<?= View::e($filtros['busca']) ?>" placeholder="Buscar na biblioteca" data-filtrar-cartoes=".mkt-grade .mkt-card"></label>
        <?php if ($campanhas !== []): ?><select name="campanha" aria-label="Campanha" data-enviar-ao-mudar><option value="">Todas as campanhas</option><?php foreach ($campanhas as $c): ?><option value="<?= $c['id'] ?>"<?= $filtros['campanha'] === $c['id'] ? ' selected' : '' ?>><?= View::e($c['titulo']) ?></option><?php endforeach; ?></select><?php endif; ?>
    </form>
</section>
<nav class="mkt-tipos" aria-label="Tipo">
    <a href="<?= View::e($url(['tipo' => null])) ?>" class="<?= $filtros['tipo'] === '' ? 'ativo' : '' ?>">✨ Tudo</a>
    <?php foreach (MktMaterial::TIPOS as $k => [$rot, $ic, $cor]): ?><a href="<?= View::e($url(['tipo' => $k])) ?>" class="<?= $filtros['tipo'] === $k ? 'ativo' : '' ?>" style="--tipo: <?= $cor ?>"><?= $ic ?> <?= View::e($rot) ?></a><?php endforeach; ?>
</nav>
<?php if ($materiais === []): ?>
    <section class="cartao vazio"><div class="ic"><?= Icone::svg('pincel') ?></div><h2>Biblioteca vazia</h2><p>Solte o primeiro catálogo acima ou crie uma arte no Criador.</p></section>
<?php else: ?>
    <section class="mkt-grade"><?php foreach ($materiais as $m) { require __DIR__ . '/partes-card.php'; } ?></section>
<?php endif; ?>
</div>
