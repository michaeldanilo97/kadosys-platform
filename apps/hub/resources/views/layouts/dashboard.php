<?php

use Hub\Core\Csrf;
use Hub\Core\View;

/**
 * @var string $content
 * @var string $pageTitle
 * @var array $config
 * @var \Hub\Models\Loja|null $loja
 * @var \Hub\Models\User|null $user
 * @var string|null $activeMenu
 */
$basePath = $config['base_path'] ?? '';
$menu = $activeMenu ?? '';
$tituloTopbar = preg_replace('/\s*-\s*KADOSYS Hub$/', '', $pageTitle ?? '') ?: 'Painel';
$iniciais = $user?->name ? mb_strtoupper(mb_substr($user->name, 0, 1, 'UTF-8'), 'UTF-8') : 'U';

// Aviso de teste gratis (contagem regressiva) - so aparece pra quem
// ainda esta em trial e nao vencido (depois de vencer, o
// AuthMiddleware ja bloqueia o resto do painel e manda pra
// /dashboard/assinatura). Mesmo padrao do Food/Barbearias.
$avisoTrialTexto = '';
if ($menu !== 'assinatura' && $loja?->metodoPagamento === 'trial' && $loja->trialExpiraEm !== null) {
    $expiraEm = new \DateTimeImmutable($loja->trialExpiraEm);
    $agora = new \DateTimeImmutable();

    if ($agora <= $expiraEm) {
        // Diferenca por DATA de calendario (sem a hora do dia).
        $diasRestantes = (int) $agora->setTime(0, 0, 0)->diff($expiraEm->setTime(0, 0, 0))->days;
        $avisoTrialTexto = sprintf(
            'Seu teste grátis termina em %d dia%s (%s). Clique aqui para escolher um plano.',
            $diasRestantes,
            $diasRestantes === 1 ? '' : 's',
            $expiraEm->format('d/m/Y')
        );
    }
}

// Menu cresce fase a fase - os itens so entram aqui junto com o
// controller correspondente, pra nunca ter um link que ainda nao
// existe (Perguntas, Vendas, Metricas etc chegam nas proximas fases).
$itensMenu = [
    ['slug' => 'painel', 'href' => '/dashboard', 'icone' => 'bi-house-door-fill', 'label' => 'Painel'],
    ['slug' => 'anuncios', 'href' => '/dashboard/anuncios', 'icone' => 'bi-megaphone-fill', 'label' => 'Anúncios'],
    ['slug' => 'anunciar', 'href' => '/dashboard/anunciar', 'icone' => 'bi-plus-square-fill', 'label' => 'Anunciar produto'],
    ['slug' => 'contas', 'href' => '/dashboard/contas', 'icone' => 'bi-shop', 'label' => 'Contas Mercado Livre'],
    ['slug' => 'faturas', 'href' => '/dashboard/faturas', 'icone' => 'bi-receipt', 'label' => 'Faturas'],
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'KADOSYS Hub', ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="manifest" href="<?= $basePath ?>/manifest.json">
    <link rel="apple-touch-icon" href="<?= $basePath ?>/assets/icons/apple-touch-icon.png">
    <meta name="theme-color" content="#0F172A">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= $basePath ?>/assets/css/app.css?v=<?= View::assetVersion('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= $basePath ?>/assets/css/site.css?v=<?= View::assetVersion('assets/css/site.css') ?>">
    <?php if ($loja?->corPrimaria !== null): ?>
        <style>:root { --primary: <?= htmlspecialchars($loja->corPrimaria, ENT_QUOTES, 'UTF-8') ?>; }</style>
    <?php endif; ?>
    <script>
        // Aplica o tema ANTES da primeira renderizacao, pra nao piscar
        // escuro por uma fracao de segundo quando o padrao e o claro.
        // O tema padrao do painel e o claro - so troca se a pessoa ja
        // escolheu "escuro" antes (ver assets/js/dashboard.js).
        (function () {
            try {
                if (window.localStorage.getItem('kadosys_hub_theme') !== 'dark') {
                    document.documentElement.setAttribute('data-theme', 'light');
                }
            } catch (error) {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        })();
    </script>
</head>
<body data-base-path="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>">
<div class="dash-shell">
    <div class="sidebar-overlay" data-sidebar-overlay></div>
    <aside class="dash-sidebar" data-sidebar>
        <div class="dash-sidebar-brand">
            <?php if ($loja?->logoPath): ?>
                <img src="<?= $basePath . '/' . htmlspecialchars($loja->logoPath, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($loja->nome, ENT_QUOTES, 'UTF-8') ?>" class="dash-sidebar-logo">
            <?php else: ?>
                <span class="dash-sidebar-brand-label"><span class="text-gradient">KADOSYS</span> Hub</span>
            <?php endif; ?>
            <button type="button" class="dash-sidebar-collapse-btn" data-sidebar-collapse aria-label="Recolher menu">
                <i class="bi bi-chevron-left"></i>
            </button>
        </div>
        <nav class="dash-nav">
            <?php foreach ($itensMenu as $item): ?>
                <a href="<?= $basePath . $item['href'] ?>" class="dash-nav-link<?= $menu === $item['slug'] ? ' active' : '' ?>" title="<?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>">
                    <span class="icone"><i class="bi <?= $item['icone'] ?>"></i></span>
                    <span class="dash-nav-link-label"><?= $item['label'] ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="dash-sidebar-footer">
            <p class="loja-nome"><?= htmlspecialchars($loja->nome ?? '', ENT_QUOTES, 'UTF-8') ?></p>
            <p class="usuario-nome"><?= htmlspecialchars($user->name ?? '', ENT_QUOTES, 'UTF-8') ?></p>
            <div class="dash-sidebar-footer-actions">
                <button type="button" class="btn-theme-toggle" data-theme-toggle aria-label="Alternar tema claro/escuro">
                    <i class="bi bi-moon-stars" data-theme-icon></i> <span class="dash-sidebar-footer-label">Tema</span>
                </button>
            </div>
        </div>
    </aside>

    <div class="dash-main">
        <header class="dash-topbar">
            <button type="button" class="sidebar-toggle-btn" data-sidebar-toggle aria-label="Abrir menu"><i class="bi bi-list"></i></button>
            <h1 class="dash-topbar-title"><?= htmlspecialchars($tituloTopbar, ENT_QUOTES, 'UTF-8') ?></h1>

            <div class="topbar-dropdown dash-topbar-user" data-topbar-dropdown>
                <button type="button" class="dash-topbar-user-btn" aria-label="Menu do usuário" aria-expanded="false" data-dropdown-toggle>
                    <span class="dash-topbar-avatar"><?= htmlspecialchars($iniciais, ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="dash-topbar-user-name"><?= htmlspecialchars($user->name ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                    <i class="bi bi-chevron-down dash-topbar-user-chevron"></i>
                </button>

                <div class="topbar-dropdown-panel user-panel" data-dropdown-panel hidden>
                    <div class="topbar-dropdown-head"><?= htmlspecialchars($loja->nome ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                    <form method="POST" action="<?= $basePath ?>/logout" class="user-panel-item">
                        <?= Csrf::field() ?>
                        <button type="submit" class="btn-logout-inline"><i class="bi bi-box-arrow-right"></i> Sair</button>
                    </form>
                </div>
            </div>
        </header>

        <?php if ($avisoTrialTexto !== ''): ?>
            <a href="<?= $basePath ?>/dashboard/assinatura" class="dash-pix-aviso">
                <i class="bi bi-hourglass-split"></i>
                <span><?= htmlspecialchars($avisoTrialTexto, ENT_QUOTES, 'UTF-8') ?></span>
                <i class="bi bi-arrow-right"></i>
            </a>
        <?php endif; ?>

        <?= $content ?>
    </div>
</div>

<script src="<?= $basePath ?>/assets/js/kadosys-modal.js?v=<?= View::assetVersion('assets/js/kadosys-modal.js') ?>"></script>
<script src="<?= $basePath ?>/assets/js/dashboard.js?v=<?= View::assetVersion('assets/js/dashboard.js') ?>"></script>
<?php foreach (($scripts ?? []) as $script): ?>
<script src="<?= $basePath ?>/assets/js/<?= $script ?>?v=<?= View::assetVersion('assets/js/' . $script) ?>"></script>
<?php endforeach; ?>
</body>
</html>
