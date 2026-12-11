<?php

use Hub\Core\View;
use Hub\Models\Anuncio;
use Hub\Models\ContaMl;
use Hub\Models\User;

/**
 * @var array $config
 * @var User|null $user
 * @var \Hub\Models\Loja|null $loja
 * @var array<int, ContaMl> $contas
 * @var array{total:int, ativos:int, pausados:int, sem_estoque:int, estoque_baixo:int, vendidos:int, valor_estoque:float} $resumo
 * @var array<int, Anuncio> $atencao
 * @var array<int, Anuncio> $maisVendidos
 * @var bool $integracaoConfigurada
 */
$basePath = $config['base_path'] ?? '';
$e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn (float $v): string => 'R$ ' . number_format($v, 2, ',', '.');
$expiradas = array_filter($contas, static fn (ContaMl $c) => $c->status === ContaMl::STATUS_EXPIRADA);
?>
<main class="dashboard-main">
    <p class="dashboard-eyebrow">Painel</p>
    <h1 class="dashboard-title">Olá, <?= $e($user->name ?? '') ?> 👋</h1>

    <?php if ($contas === []): ?>
        <div class="glass-card dash-panel hub-onboarding">
            <div class="hub-onboarding-icone"><i class="bi bi-plug-fill"></i></div>
            <div>
                <h2>Conecte sua conta do Mercado Livre</h2>
                <p>
                    É só autorizar o KADOSYS Hub no próprio site do Mercado Livre - não pedimos
                    sua senha. Em seguida trazemos todos os seus anúncios pra cá, e você já pode
                    ajustar preço, estoque e pausar/reativar sem abrir o Mercado Livre.
                </p>
                <?php if ($integracaoConfigurada): ?>
                    <a href="<?= $basePath ?>/dashboard/mercadolivre/conectar" class="btn-k btn-k-grad"><i class="bi bi-link-45deg"></i> Conectar conta</a>
                <?php else: ?>
                    <p class="text-dim"><i class="bi bi-info-circle"></i> A integração com o Mercado Livre está sendo ativada pela Kadosys - o botão de conexão aparece aqui assim que estiver pronta.</p>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php foreach ($expiradas as $conta): ?>
        <a href="<?= $basePath ?>/dashboard/contas" class="dash-pix-aviso">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span>A conexão com a conta "<?= $e($conta->nickname) ?>" expirou - reconecte pra continuar editando os anúncios dela.</span>
            <i class="bi bi-arrow-right"></i>
        </a>
    <?php endforeach; ?>

    <div class="kpi-grid hub-kpis">
        <a href="<?= $basePath ?>/dashboard/anuncios?status=active" class="glass-card kpi-card">
            <div class="kpi-top"><span class="kpi-icon green"><i class="bi bi-broadcast"></i></span></div>
            <p class="kpi-label">Anúncios ativos</p>
            <p class="kpi-valor"><?= number_format($resumo['ativos'], 0, ',', '.') ?></p>
        </a>
        <a href="<?= $basePath ?>/dashboard/anuncios?status=paused" class="glass-card kpi-card">
            <div class="kpi-top"><span class="kpi-icon violet"><i class="bi bi-pause-circle-fill"></i></span></div>
            <p class="kpi-label">Pausados</p>
            <p class="kpi-valor"><?= number_format($resumo['pausados'], 0, ',', '.') ?></p>
        </a>
        <a href="<?= $basePath ?>/dashboard/anuncios?status=active&amp;estoque=zerado" class="glass-card kpi-card">
            <div class="kpi-top"><span class="kpi-icon red"><i class="bi bi-box-seam"></i></span></div>
            <p class="kpi-label">Ativos sem estoque</p>
            <p class="kpi-valor"><?= number_format($resumo['sem_estoque'], 0, ',', '.') ?></p>
        </a>
        <a href="<?= $basePath ?>/dashboard/anuncios?status=active&amp;estoque=baixo" class="glass-card kpi-card">
            <div class="kpi-top"><span class="kpi-icon amber"><i class="bi bi-exclamation-diamond-fill"></i></span></div>
            <p class="kpi-label">Estoque baixo (até <?= Anuncio::ESTOQUE_BAIXO ?>)</p>
            <p class="kpi-valor"><?= number_format($resumo['estoque_baixo'], 0, ',', '.') ?></p>
        </a>
        <a href="<?= $basePath ?>/dashboard/anuncios?ordem=vendidos" class="glass-card kpi-card">
            <div class="kpi-top"><span class="kpi-icon blue"><i class="bi bi-bag-check-fill"></i></span></div>
            <p class="kpi-label">Unidades vendidas (total)</p>
            <p class="kpi-valor"><?= number_format($resumo['vendidos'], 0, ',', '.') ?></p>
        </a>
        <div class="glass-card kpi-card">
            <div class="kpi-top"><span class="kpi-icon cyan"><i class="bi bi-cash-stack"></i></span></div>
            <p class="kpi-label">Valor em estoque (ativos)</p>
            <p class="kpi-valor"><?= $moeda($resumo['valor_estoque']) ?></p>
        </div>
    </div>

    <div class="hub-grid-2">
        <div class="glass-card dash-panel">
            <div class="dash-panel-head">
                <h2><i class="bi bi-exclamation-circle"></i> Precisam de atenção</h2>
                <a href="<?= $basePath ?>/dashboard/anuncios?status=active&amp;ordem=estoque_menor">Ver todos</a>
            </div>
            <?php if ($atencao === []): ?>
                <p class="crud-empty">Nenhum anúncio ativo sem estoque ou com estoque baixo. 👏</p>
            <?php else: ?>
                <ul class="hub-lista">
                    <?php foreach ($atencao as $anuncio): ?>
                        <li>
                            <a href="<?= $basePath ?>/dashboard/anuncios/<?= $anuncio->id ?>" class="hub-lista-item">
                                <?php require dirname(__DIR__) . '/partials/anuncio-thumb.php'; ?>
                                <span class="hub-lista-texto">
                                    <strong><?= $e($anuncio->titulo) ?></strong>
                                    <small><?= $e($anuncio->mlItemId) ?> · <?= $moeda($anuncio->preco) ?></small>
                                </span>
                                <span class="status-badge <?= $anuncio->estoque <= 0 ? 'danger' : 'warn' ?>">
                                    <?= $anuncio->estoque <= 0 ? 'Sem estoque' : $anuncio->estoque . ' un.' ?>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="glass-card dash-panel">
            <div class="dash-panel-head">
                <h2><i class="bi bi-trophy"></i> Mais vendidos</h2>
                <a href="<?= $basePath ?>/dashboard/anuncios?ordem=vendidos">Ver ranking</a>
            </div>
            <?php if ($maisVendidos === []): ?>
                <p class="crud-empty">As vendas aparecem aqui depois da primeira sincronização.</p>
            <?php else: ?>
                <ul class="hub-lista">
                    <?php foreach ($maisVendidos as $anuncio): ?>
                        <li>
                            <a href="<?= $basePath ?>/dashboard/anuncios/<?= $anuncio->id ?>" class="hub-lista-item">
                                <?php require dirname(__DIR__) . '/partials/anuncio-thumb.php'; ?>
                                <span class="hub-lista-texto">
                                    <strong><?= $e($anuncio->titulo) ?></strong>
                                    <small><?= $e($anuncio->contaNickname) ?> · <?= $moeda($anuncio->preco) ?></small>
                                </span>
                                <span class="status-badge info"><?= number_format($anuncio->vendidos, 0, ',', '.') ?> vendidos</span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($contas !== []): ?>
        <div class="glass-card dash-panel">
            <div class="dash-panel-head">
                <h2><i class="bi bi-shop"></i> Contas conectadas</h2>
                <a href="<?= $basePath ?>/dashboard/contas">Gerenciar</a>
            </div>
            <div class="hub-contas-mini">
                <?php foreach ($contas as $conta): ?>
                    <div class="hub-conta-mini">
                        <span class="hub-conta-avatar"><?= $e(mb_strtoupper(mb_substr($conta->nickname, 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
                        <span>
                            <strong><?= $e($conta->nickname) ?></strong>
                            <small>
                                <?= $conta->ultimaSincronizacaoEm !== null
                                    ? 'Sincronizada em ' . (new DateTimeImmutable($conta->ultimaSincronizacaoEm))->format('d/m/Y H:i')
                                    : 'Ainda não sincronizada' ?>
                            </small>
                        </span>
                        <span class="status-badge <?= $conta->conectada() ? 'ok' : 'danger' ?>"><?= $conta->conectada() ? 'Conectada' : 'Reconectar' ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</main>
