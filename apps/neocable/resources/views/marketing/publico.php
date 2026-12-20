<?php
use Neo\Core\MktArquivos;
use Neo\Core\View;
use Neo\Models\MktMaterial;

$b = $config['base_path'] ?? '';
$arq = $b . '/m/' . $token . '/arquivo';
[$tipoRot, $tipoIc, $tipoCor] = $m !== null ? (MktMaterial::TIPOS[$m['tipo']] ?? MktMaterial::TIPOS['outro']) : MktMaterial::TIPOS['outro'];
$descricao = $m !== null ? mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($m['descricao'] ?: $tipoRot . ' NeoCable'))), 0, 200) : '';
?><!DOCTYPE html>
<html lang="pt-BR" data-tema="claro">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title><?= View::e($pageTitle) ?></title>
<?php if ($m !== null): ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="NeoCable">
<meta property="og:title" content="<?= View::e($m['titulo']) ?>">
<meta property="og:description" content="<?= View::e($descricao) ?>">
<meta property="og:url" content="<?= View::e($urlPagina) ?>">
<?php if ($m['previa'] !== null): ?><meta property="og:image" content="<?= View::e($urlPagina) ?>/previa"><?php endif; ?>
<?php endif; ?>
<link rel="icon" href="<?= $b ?>/assets/img/neocable.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= $b ?>/assets/css/neo.css?v=<?= View::assetVersion('assets/css/neo.css') ?>">
</head>
<body class="mkt-publico" style="--tipo: <?= View::e($tipoCor) ?>">
<header class="mkt-publico-topo">
    <span class="mkt-publico-marca"><img src="<?= $b ?>/assets/img/neocable.svg" alt="" width="34" height="34"><b>NeoCable</b></span>
    <?php if ($m !== null): ?><span class="mkt-publico-por">Enviado por <b><?= View::e($vendedor) ?></b></span><?php endif; ?>
</header>
<main class="mkt-publico-corpo">
<?php if ($m === null): ?>
    <section class="mkt-publico-vazio"><span>🔌</span><h1>Este material não está mais disponível</h1><p>Ele pode ter sido atualizado ou retirado. Peça o link novo a quem enviou.</p></section>
<?php else: ?>
    <section class="mkt-publico-cabeca">
        <span class="mkt-tipo estatico"><?= $tipoIc ?> <?= View::e($tipoRot) ?></span>
        <h1><?= View::e($m['titulo']) ?></h1>
        <?php if ($m['descricao']): ?><p><?= nl2br(View::e($m['descricao'])) ?></p><?php endif; ?>
        <div class="mkt-publico-acoes">
            <?php if ($m['arquivo'] !== null): ?><a class="btn btn-primario btn-energia" href="<?= $arq ?>">⤓ Baixar <?= View::e(strtoupper(pathinfo((string) $m['nome_original'], PATHINFO_EXTENSION))) ?> · <?= MktArquivos::tamanhoTexto($m['tamanho']) ?></a><?php endif; ?>
            <?php if ($m['link_externo'] !== null && $video === null): ?><a class="btn btn-primario" href="<?= View::e($m['link_externo']) ?>" target="_blank" rel="noopener noreferrer">▶ Assistir</a><?php endif; ?>
        </div>
    </section>
    <section class="mkt-publico-visor">
        <?php if ($video !== null): ?>
            <iframe src="<?= View::e($video) ?>" title="<?= View::e($m['titulo']) ?>" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
        <?php elseif ($m['mime'] === 'application/pdf'): ?>
            <iframe class="mkt-so-largo" src="<?= $arq ?>?ver=1#view=FitH" title="<?= View::e($m['titulo']) ?>"></iframe>
            <a class="mkt-so-estreito" href="<?= $arq ?>?ver=1" target="_blank" rel="noopener">
                <?php if ($m['previa'] !== null): ?><img src="<?= $b ?>/m/<?= View::e($token) ?>/previa" alt="<?= View::e($m['titulo']) ?>"><?php else: ?><span class="mkt-thumb-arte grande"><span class="mkt-thumb-ic"><?= $tipoIc ?></span><small>Toque para abrir o PDF</small></span><?php endif; ?>
            </a>
        <?php elseif ($m['mime'] !== null && str_starts_with((string) $m['mime'], 'image/')): ?>
            <img src="<?= $arq ?>?ver=1" alt="<?= View::e($m['titulo']) ?>">
        <?php elseif ($m['mime'] === 'video/mp4'): ?>
            <video src="<?= $arq ?>?ver=1" controls preload="metadata"></video>
        <?php elseif ($m['previa'] !== null): ?>
            <img src="<?= $b ?>/m/<?= View::e($token) ?>/previa" alt="<?= View::e($m['titulo']) ?>">
        <?php else: ?>
            <div class="mkt-thumb-arte grande"><span class="mkt-thumb-ic"><?= $tipoIc ?></span><small>Toque em “Baixar” para abrir</small></div>
        <?php endif; ?>
    </section>
<?php endif; ?>
</main>
<footer class="mkt-publico-rodape">NeoCable · material oficial<?= $m !== null && $m['versao'] > 1 ? ' · versão ' . (int) $m['versao'] : '' ?></footer>
</body>
</html>
