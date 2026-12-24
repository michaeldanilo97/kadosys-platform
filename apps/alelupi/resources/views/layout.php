<?php

use Alelupi\App;
use Alelupi\Sessao;
use Alelupi\Youtube;

$nome = App::config('nome');
$tituloPagina = ($titulo ?? null) ? $titulo . ' · ' . $nome : $nome . ' · ' . App::config('frase');
$desc = $nome . ': ' . App::config('frase') . '. Histórias da Bíblia, na ordem, com música e animação para crianças. ' . App::config('slogan') . '.';
$menu = ['inicio' => ['/', 'Início', '🏠'], 'videos' => ['/videos', 'Vídeos', '🎬'], 'mapa' => ['/mapa', 'Mapa', '🗺️'], 'brincar' => ['/brincar', 'Brincar', '🎈'], 'turma' => ['/turma', 'Turma', '🦁'], 'pais' => ['/pais', 'Pais', '💜'], 'contato' => ['/contato', 'Contato', '✉️']];
$pagina ??= '';
$tesouros = array_keys($menu);
$ehPainel = str_starts_with((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/admin');
$enfeites = [['⭐', 6, 12, 0], ['🎵', 88, 18, 2], ['❤️', 14, 62, 4], ['✨', 80, 70, 1], ['🎶', 46, 8, 3], ['⭐', 94, 44, 5], ['💜', 4, 88, 2.5], ['🌟', 64, 90, 1.5]];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= App::e($tituloPagina) ?></title>
<meta name="description" content="<?= App::e($desc) ?>">
<meta name="theme-color" content="#5A1FA0">
<?php if (in_array($pagina, ['', 'cantinho'], true)): ?><meta name="robots" content="noindex"><?php endif; ?>
<meta property="og:title" content="<?= App::e($tituloPagina) ?>">
<meta property="og:description" content="<?= App::e($desc) ?>">
<meta property="og:image" content="<?= App::e(App::config('url')) ?>/assets/img/logo/capa.jpg">
<meta property="og:type" content="website">
<link rel="icon" href="/assets/img/logo/icone-64.png" type="image/png">
<link rel="apple-touch-icon" href="/assets/img/logo/icone-192.png">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="preload" href="/assets/fonts/baloo2-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= App::asset('assets/css/site.css') ?>">
<link rel="stylesheet" href="<?= App::asset('assets/css/magia.css') ?>">
<script src="<?= App::asset('assets/js/tema.js') ?>"></script>
<script src="<?= App::asset('assets/voz/lista.js') ?>" defer></script>
<script src="<?= App::asset('assets/js/site.js') ?>" defer></script>
<?php if (!$ehPainel): ?><script src="<?= App::asset('assets/js/magia.js') ?>" defer></script><?php endif; ?>
<?php if (!empty($chave) && $pagina === 'brincar'): ?><script src="<?= App::asset('assets/js/oficina.js') ?>" defer></script>
<script src="<?= App::asset('assets/js/brincar.js') ?>" defer></script><?php endif; ?>
<?php if (!empty($scripts)): ?><link rel="stylesheet" href="<?= App::asset('assets/css/amiguinho.css') ?>">
<?php foreach ($scripts as $s): ?><script src="<?= App::asset('assets/js/' . $s . '.js') ?>" defer></script>
<?php endforeach; endif; ?>
</head>
<body class="pg-<?= App::e($pagina ?: 'outra') ?>" data-logado="<?= !empty($perfilAtual) ? '1' : '0' ?>">
<div class="ceu" aria-hidden="true">
    <div class="raios"></div>
    <?php foreach ($enfeites as [$e, $x, $y, $d]): ?>
        <span class="enfeite" style="--x:<?= $x ?>%;--y:<?= $y ?>%;--d:<?= $d ?>s"><?= $e ?></span>
    <?php endforeach; ?>
</div>

<a class="pular" href="#conteudo">Pular para o conteúdo</a>

<header class="topo">
    <div class="topo-progresso" data-progresso aria-hidden="true"></div>
    <a class="topo-logo" href="/" aria-label="<?= App::e($nome) ?> - início">
        <img src="/assets/img/logo/logo-horizontal.webp" alt="<?= App::e($nome) ?>" width="700" height="215">
    </a>
    <button class="menu-botao" type="button" aria-expanded="false" aria-controls="menu" data-menu><span></span><span></span><span></span><b class="sr">Menu</b></button>
    <nav class="menu" id="menu" aria-label="Principal">
        <?php foreach ($menu as $k => [$url, $rot, $em]): ?>
            <a href="<?= $url ?>"<?= $pagina === $k ? ' aria-current="page"' : '' ?>><span aria-hidden="true"><?= $em ?></span> <?= App::e($rot) ?></a>
        <?php endforeach; ?>
        <?php if (!empty($perfilAtual)): ?>
            <a class="menu-jogar eu" href="/cantinho"<?= $pagina === 'cantinho' ? ' aria-current="page"' : '' ?>>
                <img src="/assets/img/turma/<?= App::e(App::conteudo('turma')[$perfilAtual['avatar']]['img'] ?? 'alelupi') ?>-alegre.webp" alt="" width="40" height="40">
                <?= App::e($perfilAtual['apelido']) ?> <span class="estrelinhas">⭐ <?= (int) $perfilAtual['estrelas'] ?></span>
            </a>
        <?php else: ?>
            <a class="menu-jogar" href="/entrar"<?= $pagina === 'cantinho' ? ' aria-current="page"' : '' ?>><span aria-hidden="true">🎮</span> Jogar</a>
        <?php endif; ?>
    </nav>
</header>

<main id="conteudo">
<?= $conteudo ?>
<?php if (!$ehPainel && in_array($pagina, $tesouros, true)): ?>
    <button type="button" class="tesouro tesouro-<?= App::e($pagina) ?>" data-tesouro="<?= App::e($pagina) ?>" aria-label="Estrela escondida"><span aria-hidden="true">⭐</span></button>
<?php endif; ?>
</main>

<footer class="rodape">
    <div class="rodape-onda" aria-hidden="true"></div>
    <div class="rodape-dentro">
        <img src="/assets/img/logo/logo-vertical.webp" alt="" width="140" height="140" loading="lazy">
        <div>
            <p class="rodape-frase"><?= App::e(App::config('frase')) ?></p>
            <p><?= App::e(App::config('slogan')) ?></p>
            <a class="botao botao-yt" href="<?= App::e(Youtube::urlInscrever()) ?>" target="_blank" rel="noopener"><span aria-hidden="true">▶</span> Inscreva-se no canal</a>
        </div>
        <nav aria-label="Rodapé">
            <a href="/videos">Vídeos</a>
            <a href="/mapa">Mapa das histórias</a>
            <a href="/brincar">Brincar</a>
            <a href="/turma">A Turma</a>
            <a href="/pais">Pais e igrejas</a>
            <a href="/contato">Contato e parcerias</a>
            <a href="/privacidade">Privacidade</a>
        </nav>
    </div>
    <p class="rodape-copia">© <?= date('Y') ?> <?= App::e($nome) ?></p>
</footer>

<dialog class="player" id="player" aria-label="Assistir vídeo">
    <div class="player-caixa">
        <button type="button" class="player-fechar" data-fechar-player aria-label="Fechar">✕</button>
        <div class="player-tela" data-player-tela></div>
        <p class="player-titulo" data-player-titulo></p>
    </div>
</dialog>
<?php if (!$ehPainel): ?><?= \Alelupi\View::parcial('_magia', ['total' => count($tesouros)]) ?><?php endif; ?>
<input type="hidden" id="csrf" value="<?= Sessao::token() ?>">
</body>
</html>
