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

            <div class="corte" data-corte aria-hidden="true">
                <svg viewBox="0 0 220 220">
                    <defs>
                        <radialGradient id="corte-cobre" cx="40%" cy="35%" r="70%"><stop offset="0" stop-color="#FDE68A"/><stop offset=".45" stop-color="#F59E0B"/><stop offset="1" stop-color="#B45309"/></radialGradient>
                        <radialGradient id="corte-aluminio" cx="40%" cy="35%" r="70%"><stop offset="0" stop-color="#F8FAFC"/><stop offset=".55" stop-color="#CBD5E1"/><stop offset="1" stop-color="#64748B"/></radialGradient>
                        <linearGradient id="corte-capa" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#0EA5E9"/><stop offset="1" stop-color="#0D9488"/></linearGradient>
                    </defs>
                    <circle class="corte-energia" cx="110" cy="110" r="104"/>
                    <circle cx="110" cy="110" r="92" fill="url(#corte-capa)"/>
                    <circle cx="110" cy="110" r="80" fill="#0B1424"/>
                    <circle cx="110" cy="110" r="74" fill="#14B8A6" opacity=".22"/>
                    <circle cx="110" cy="110" r="66" fill="#0B1424"/>
                    <g class="corte-fios">
                        <?php
                        // 19 fios (1 + 6 + 12): condutor encordoado classe 2.
                        $fios = [[110, 110]];
                        foreach ([[6, 22], [12, 44]] as [$n, $r]) {
                            for ($i = 0; $i < $n; $i++) {
                                $a = 2 * M_PI * $i / $n + ($n === 12 ? M_PI / 12 : 0);
                                $fios[] = [110 + $r * cos($a), 110 + $r * sin($a)];
                            }
                        }
                        foreach ($fios as $k => [$x, $y]):
                        ?><circle cx="<?= round($x, 2) ?>" cy="<?= round($y, 2) ?>" r="10.6" fill="url(#corte-<?= $k % 3 === 0 ? 'aluminio' : 'cobre' ?>)" style="--i:<?= $k ?>"/><?php endforeach; ?>
                    </g>
                </svg>
                <ul class="corte-legenda">
                    <li><b>Condutor</b> encordoado</li>
                    <li><b>Isolação</b> XLPE</li>
                    <li><b>Cobertura</b> NeoCable</li>
                </ul>
            </div>
        </div>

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
</body>
</html>
