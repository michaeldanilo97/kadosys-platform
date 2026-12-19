<?php use Neo\Core\View; $base = $config['base_path'] ?? ''; ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= View::e($pageTitle ?? 'NeoCable Intelligence') ?></title>
<script>
    // Tema antes de pintar a tela (evita piscar). Padrao: claro.
    document.documentElement.dataset.tema = localStorage.getItem('neo_tema') || 'claro';
    document.documentElement.classList.add('js');
    if (localStorage.getItem('neo_menu') === 'recolhido') document.documentElement.classList.add('menu-recolhido');
</script>
<link rel="icon" href="<?= $base ?>/assets/img/neocable.svg" type="image/svg+xml">
<link rel="manifest" href="<?= $base ?>/manifest.webmanifest">
<link rel="apple-touch-icon" href="<?= $base ?>/assets/img/app/apple-touch-icon.png">
<meta name="theme-color" content="#0D9488">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="NeoCable">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="stylesheet" href="<?= $base ?>/assets/css/neo.css?v=<?= View::assetVersion('assets/css/neo.css') ?>">
<script src="<?= $base ?>/assets/js/neo.js?v=<?= View::assetVersion('assets/js/neo.js') ?>" defer></script>
