<?php
use Neo\Core\View;

$b = $config['base_path'] ?? '';
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>Conectar TV · NeoCable</title>
<link rel="icon" href="<?= $b ?>/assets/img/neocable.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= $b ?>/assets/css/tv.css?v=<?= View::assetVersion('assets/css/tv.css') ?>">
</head>
<body class="tv-pagina">
<main class="tv-parear" data-tv-parear data-base="<?= $b ?>" data-segredo="<?= View::e((string) ($segredo ?? '')) ?>">
    <img class="tv-parear-logo" src="<?= $b ?>/assets/img/neocable.svg" alt="NeoCable">
    <?php if ($codigo !== null): ?>
        <h1>Conectar esta TV</h1>
        <p>No sistema, abra <b>Marketing › TVs da empresa</b>, clique em <b>Conectar TV</b> e digite o código:</p>
        <div class="tv-codigo" aria-label="Código <?= View::e(implode(' ', str_split($codigo))) ?>"><?php foreach (str_split($codigo) as $n): ?><span><?= View::e($n) ?></span><?php endforeach; ?></div>
        <p class="tv-parear-aguarde"><i></i> Aguardando… o código troca a cada 15 minutos.</p>
        <p class="tv-parear-ok">✓ Conectada! Carregando a programação…</p>
    <?php else: ?>
        <h1>Link de TV inválido</h1>
        <p>Este link foi trocado ou a TV foi removida do painel.</p>
        <p><a class="tv-botao" href="<?= $b ?>/tv">Conectar por código</a></p>
    <?php endif; ?>
</main>
<script src="<?= $b ?>/assets/js/tv.js?v=<?= View::assetVersion('assets/js/tv.js') ?>"></script>
</body>
</html>
