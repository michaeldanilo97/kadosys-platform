<?php

use Hub\Models\ContaMl;

/**
 * @var array $config
 * @var array<int, ContaMl> $contas
 * @var int $limite
 * @var string $planoLabel
 * @var bool $integracaoConfigurada
 * @var string $csrf
 * @var string|null $sucesso
 * @var string|null $erro
 */
$basePath = $config['base_path'] ?? '';
$e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$usadas = count($contas);
$podeConectarNova = $integracaoConfigurada && $usadas < $limite;
$data = static fn (?string $v): string => $v !== null ? (new DateTimeImmutable($v))->format('d/m/Y H:i') : '-';
?>
<main class="dashboard-main">
    <div class="dash-page-head">
        <div>
            <p class="dashboard-eyebrow">Integração</p>
            <h1 class="dashboard-title">Contas Mercado Livre</h1>
            <p class="dash-page-subtitle">
                Plano <?= $e($planoLabel) ?>: <?= $usadas ?> de <?= $limite ?> conta<?= $limite === 1 ? '' : 's' ?> em uso
            </p>
        </div>
        <?php if ($podeConectarNova): ?>
            <a href="<?= $basePath ?>/dashboard/mercadolivre/conectar" class="btn-k btn-k-grad"><i class="bi bi-plus-lg"></i> Conectar conta</a>
        <?php endif; ?>
    </div>

    <?php if ($sucesso): ?><div class="auth-alert success"><?= $e($sucesso) ?></div><?php endif; ?>
    <?php if ($erro): ?><div class="auth-alert error"><?= $e($erro) ?></div><?php endif; ?>

    <?php if (!$integracaoConfigurada): ?>
        <div class="auth-alert error">
            A integração com o Mercado Livre ainda não foi configurada nesta instalação
            (credenciais do aplicativo - ver <code>config/mercadolivre.php</code>).
        </div>
    <?php endif; ?>

    <?php if ($contas === []): ?>
        <div class="glass-card dash-panel hub-onboarding">
            <div class="hub-onboarding-icone"><i class="bi bi-shield-lock-fill"></i></div>
            <div>
                <h2>Nenhuma conta conectada ainda</h2>
                <p>
                    Ao clicar em <strong>Conectar conta</strong> você vai pro site oficial do Mercado Livre,
                    entra com sua conta de vendedor e autoriza o KADOSYS Hub. Não pedimos nem guardamos sua
                    senha - só uma autorização que você pode revogar quando quiser
                    (no Mercado Livre ou aqui, em "Desconectar").
                </p>
            </div>
        </div>
    <?php else: ?>
        <div class="hub-contas-grid">
            <?php foreach ($contas as $conta): ?>
                <div class="glass-card hub-conta-card">
                    <div class="hub-conta-card-head">
                        <span class="hub-conta-avatar"><?= $e(mb_strtoupper(mb_substr($conta->nickname, 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
                        <div>
                            <h3><?= $e($conta->nickname) ?></h3>
                            <small><?= $e($conta->email ?? ('ID ' . $conta->mlUserId)) ?> · <?= $e($conta->siteId) ?></small>
                        </div>
                        <?php if ($conta->conectada()): ?>
                            <span class="status-badge ok">Conectada</span>
                        <?php else: ?>
                            <span class="status-badge danger">Expirada</span>
                        <?php endif; ?>
                    </div>

                    <dl class="hub-conta-dados">
                        <div><dt>Conectada em</dt><dd><?= $data($conta->createdAt) ?></dd></div>
                        <div><dt>Última sincronização</dt><dd><?= $data($conta->ultimaSincronizacaoEm) ?></dd></div>
                    </dl>

                    <?php if ($conta->ultimoErro): ?>
                        <p class="hub-conta-erro"><i class="bi bi-exclamation-triangle"></i> <?= $e($conta->ultimoErro) ?></p>
                    <?php endif; ?>

                    <div class="hub-conta-acoes">
                        <?php if ($conta->conectada()): ?>
                            <a href="<?= $basePath ?>/dashboard/anuncios?sincronizar=<?= $conta->id ?>" class="btn-k btn-k-outline"><i class="bi bi-arrow-repeat"></i> Sincronizar anúncios</a>
                        <?php elseif ($integracaoConfigurada): ?>
                            <a href="<?= $basePath ?>/dashboard/mercadolivre/conectar?reconectar=<?= $conta->id ?>" class="btn-k btn-k-grad"><i class="bi bi-link-45deg"></i> Reconectar</a>
                        <?php endif; ?>
                        <?php if ($conta->conectada()): ?>
                            <a href="<?= $basePath ?>/dashboard/contas/<?= $conta->id ?>/diagnostico" class="crud-icon-btn" title="Diagnóstico da API (o que o Mercado Livre libera pra esta conta)"><i class="bi bi-activity"></i></a>
                        <?php endif; ?>
                        <?php if ($conta->permalink): ?>
                            <a href="<?= $e($conta->permalink) ?>" target="_blank" rel="noopener" class="crud-icon-btn" title="Ver perfil no Mercado Livre"><i class="bi bi-box-arrow-up-right"></i></a>
                        <?php endif; ?>
                        <form method="POST" action="<?= $basePath ?>/dashboard/contas/<?= $conta->id ?>/desconectar"
                              data-confirm="Desconectar a conta &quot;<?= $e($conta->nickname) ?>&quot;? Os anúncios dela saem do painel, mas nada é alterado no Mercado Livre.">
                            <?= $csrf ?>
                            <button type="submit" class="crud-icon-btn danger" title="Desconectar"><i class="bi bi-plug"></i></button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($integracaoConfigurada && !$podeConectarNova): ?>
            <p class="text-dim hub-nota">
                <i class="bi bi-info-circle"></i> Você atingiu o limite de contas do seu plano. Pra conectar outra,
                desconecte uma das atuais ou fale com a Kadosys pra mudar de plano.
            </p>
        <?php endif; ?>
    <?php endif; ?>
</main>
