<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/../partes/head.php'; ?>
</head>
<body class="pagina-auth">
<canvas class="auth-fios" data-auth-fios aria-hidden="true"></canvas>
<div class="auth-aurora" aria-hidden="true"></div>
<main class="auth">
    <section class="auth-visual">
        <?php require __DIR__ . '/../partes/marca.php'; ?>

        <div class="auth-hero">
            <span class="auth-selo"><span class="auth-pulso"></span> Conectado ao UNO &middot; uso interno</span>
            <h1>Inteligência comercial que corre por <em data-palavras='["seus dados reais","seus preços","seu faturamento","seus clientes","suas propostas"]'>seus dados reais</em><span class="auth-cursor" aria-hidden="true"></span></h1>
            <p>Vendas, faturamento, tabelas de preço e clientes da NeoCable em um só lugar, com cada número rastreável até a importação.</p>

            <?php require __DIR__ . '/../partes/corte-cabo.php'; ?>
        </div>

        <?php
        // concessionarias em que a NeoCable e homologada (logos em public/assets/img/homologacoes)
        $homologacoes = ['cemig' => 'Cemig', 'neoenergia' => 'Neoenergia', 'equatorial' => 'Grupo Equatorial Energia', 'cpfl' => 'CPFL Energia', 'energisa' => 'Grupo Energisa',
            'copel' => 'Copel', 'celesc' => 'Celesc Distribuição', 'edp' => 'EDP', 'roraima' => 'Roraima Energia', 'amazonas' => 'Amazonas Energia'];
        $imgHomolog = ($config['base_path'] ?? '') . '/assets/img/homologacoes/';
        ?>
        <section class="homologacoes" aria-label="Homologações">
            <span class="homolog-titulo"><span class="auth-pulso"></span> Homologada nas principais concessionárias</span>
            <div class="homolog-trilho">
                <div class="homolog-fita">
                    <?php foreach ([false, true] as $copia): ?>
                        <ul<?= $copia ? ' aria-hidden="true"' : '' ?>>
                            <?php foreach ($homologacoes as $arq => $nome): ?>
                                <li><img src="<?= \Neo\Core\View::e($imgHomolog . $arq . '.png') ?>" alt="<?= $copia ? '' : \Neo\Core\View::e($nome) ?>" loading="lazy" decoding="async"></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <span class="rodape">NeoCable Intelligence &middot; acesso restrito &middot; <?= date('Y') ?></span>
    </section>

    <section class="auth-form">
        <div class="auth-card" data-auth-card>
            <span class="auth-borda" aria-hidden="true"></span>
            <span class="auth-luz" aria-hidden="true"></span>
            <div class="auth-conteudo">
                <?php require __DIR__ . '/../partes/marca.php'; ?>
                <?= $content ?>
            </div>
        </div>
    </section>
</main>
<?php $faseConexao = 'conectando'; require __DIR__ . '/../partes/conexao.php'; ?>
</body>
</html>
