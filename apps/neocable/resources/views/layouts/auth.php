<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/../partes/head.php'; ?>
</head>
<body>
<main class="auth">
    <section class="auth-visual">
        <?php require __DIR__ . '/../partes/marca.php'; ?>
        <div>
            <h1>Decisões comerciais com <em>dados reais</em> do UNO.</h1>
            <p>Vendas, faturamento, preços e clientes em um só lugar, com rastreabilidade de cada importação.</p>
        </div>
        <span class="rodape">Uso interno Neocable &middot; acesso restrito</span>
        <svg class="cabos" viewBox="0 0 520 420" aria-hidden="true">
            <path class="c1" d="M0 380 C 140 300, 220 420, 360 260 S 520 120, 520 60"/>
            <path class="c2" d="M40 420 C 180 330, 260 360, 380 220 S 500 90, 520 20"/>
            <path class="c3" d="M100 420 C 220 360, 320 330, 420 200 S 520 120, 520 100"/>
        </svg>
    </section>
    <section class="auth-form">
        <div class="auth-card">
            <?php require __DIR__ . '/../partes/marca.php'; ?>
            <?= $content ?>
        </div>
    </section>
</main>
</body>
</html>
