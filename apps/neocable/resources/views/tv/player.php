<?php
use Neo\Core\View;

$b = $config['base_path'] ?? '';
$tk = (string) $tela['token'];
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title><?= View::e($tela['nome']) ?> · NeoCable TV</title>
<link rel="icon" href="<?= $b ?>/assets/img/neocable.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= $b ?>/assets/css/tv.css?v=<?= View::assetVersion('assets/css/tv.css') ?>">
</head>
<body class="tv-pagina<?= $previa ? ' tv-em-previa' : '' ?>">
<main class="tv<?= $tela['orientacao'] === 'vertical' ? ' tv-vertical' : '' ?>" data-tv data-base="<?= $b ?>" data-token="<?= View::e($tk) ?>" data-dados="<?= $b ?>/tv/<?= View::e($tk) ?>/dados" data-previa="<?= $previa ? '1' : '0' ?>">
    <div class="tv-palco" data-tv-palco></div>
    <div class="tv-vazio" data-tv-vazio hidden>
        <img src="<?= $b ?>/assets/img/neocable.svg" alt="">
        <p>Nenhum conteúdo programado para agora.</p>
    </div>
    <div class="tv-relogio" data-tv-relogio<?= $tela['mostrar_relogio'] ? '' : ' hidden' ?>><b></b><small></small></div>
    <div class="tv-letreiro" data-tv-letreiro hidden><span></span></div>
    <div class="tv-progresso"><i data-tv-progresso></i></div>
    <span class="tv-rede" data-tv-rede hidden title="Sem conexão: passando a última programação recebida">●</span>
</main>
<script src="<?= $b ?>/assets/js/tv.js?v=<?= View::assetVersion('assets/js/tv.js') ?>"></script>
</body>
</html>
