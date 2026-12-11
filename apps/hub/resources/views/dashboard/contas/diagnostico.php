<?php

use Hub\Models\ContaMl;

/**
 * @var array $config
 * @var ContaMl $conta
 * @var array|null $resultado
 * @var string $relatorio
 * @var string $concorrente
 */
$basePath = $config['base_path'] ?? '';
$e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<main class="dashboard-main">
    <div class="dash-page-head">
        <div>
            <p class="dashboard-eyebrow"><a href="<?= $basePath ?>/dashboard/contas">Contas Mercado Livre</a></p>
            <h1 class="dashboard-title">Diagnóstico da API</h1>
            <p class="dash-page-subtitle">O que o Mercado Livre libera para a conta <strong><?= $e($conta->nickname) ?></strong> e para o aplicativo do Hub, testado agora pelo servidor.</p>
        </div>
        <a href="<?= $basePath ?>/dashboard/contas/<?= $conta->id ?>/diagnostico" class="btn-k btn-k-outline"><i class="bi bi-arrow-repeat"></i> Testar de novo</a>
    </div>

    <form method="GET" action="<?= $basePath ?>/dashboard/contas/<?= $conta->id ?>/diagnostico" class="glass-card hub-diag-form">
        <label for="diag-concorrente">Testar a leitura de um anúncio de <strong>outro vendedor</strong> (opcional): cole o link ou o código MLB</label>
        <div>
            <input id="diag-concorrente" name="concorrente" type="text" maxlength="500" value="<?= $e($concorrente) ?>" placeholder="https://produto.mercadolivre.com.br/MLB-... ou MLB1234567890">
            <button type="submit" class="btn-k btn-k-grad"><i class="bi bi-play-fill"></i> Testar</button>
        </div>
    </form>

    <?php if ($resultado === null): ?>
        <div class="glass-card"><p class="hub-conta-erro"><i class="bi bi-exclamation-triangle"></i> A conta precisa estar conectada para o diagnóstico. Reconecte em Contas Mercado Livre.</p></div>
    <?php else: ?>
        <?php if ($resultado['escopos_mp'] !== []): ?>
            <div class="glass-card hub-diag-alerta">
                <h2><i class="bi bi-exclamation-octagon"></i> O aplicativo tem escopos do Mercado Pago</h2>
                <p>Desde 30/08/2026 o Mercado Livre exige aplicativos separados para Mercado Livre e Mercado Pago. Este aplicativo tem: <strong><?= $e(implode(', ', $resultado['escopos_mp'])) ?></strong>. Crie um aplicativo novo só do Mercado Livre no portal de desenvolvedores e troque o App ID/Secret do Hub.</p>
            </div>
        <?php endif; ?>

        <div class="glass-card hub-diag">
            <?php foreach ($resultado['testes'] as $t): ?>
                <details class="hub-diag-item <?= $t['ok'] ? 'ok' : 'falha' ?>">
                    <summary>
                        <span class="hub-diag-marca"><?= $t['ok'] ? '✓' : '✕' ?></span>
                        <span class="hub-diag-nome"><?= $e($t['nome']) ?></span>
                        <span class="hub-diag-status"><?= $t['status'] > 0 ? 'HTTP ' . (int) $t['status'] : '-' ?></span>
                        <span class="hub-diag-resumo"><?= $e($t['resumo']) ?></span>
                    </summary>
                    <p class="hub-diag-caminho">GET <?= $e($t['caminho']) ?></p>
                    <?php if ($t['detalhe'] !== ''): ?><pre><?= $e($t['detalhe']) ?></pre><?php endif; ?>
                </details>
            <?php endforeach; ?>
        </div>

        <?php if ($resultado['escopos'] !== []): ?>
            <div class="glass-card hub-diag-escopos">
                <h2>Escopos do aplicativo</h2>
                <div class="hub-tags">
                    <?php foreach ($resultado['escopos'] as $escopo): ?>
                        <span class="hub-tag <?= str_starts_with($escopo, 'urn:mp:') ? 'vermelho' : '' ?>"><?= $e($escopo) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="glass-card hub-diag-relatorio">
            <h2>Relatório para o suporte do Mercado Livre</h2>
            <p class="text-dim">Copie e cole no chamado (developers.mercadolivre.com.br &gt; Suporte). Não contém tokens nem senhas.</p>
            <textarea readonly rows="12" onclick="this.select()"><?= $e($relatorio) ?></textarea>
        </div>
    <?php endif; ?>
</main>
