<?php

use Hub\Models\ContaMl;

/**
 * @var array $config
 * @var array<int, ContaMl> $contas
 * @var ContaMl|null $conta
 * @var string $termo
 * @var array|null $busca
 * @var string|null $erro
 */
$basePath = $config['base_path'] ?? '';
$e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<main class="dashboard-main">
    <div class="dash-page-head">
        <div>
            <p class="dashboard-eyebrow">Mercado Livre</p>
            <h1 class="dashboard-title">Anunciar produto</h1>
            <p class="dash-page-subtitle">Encontre o produto no catálogo do Mercado Livre e publique o seu anúncio nele, com o seu preço, estoque e prazo de preparo.</p>
        </div>
    </div>

    <?php if ($erro): ?><div class="auth-alert error"><?= $e($erro) ?></div><?php endif; ?>

    <?php if ($conta === null): ?>
        <div class="glass-card dash-panel">
            <p class="crud-empty">Conecte uma conta do Mercado Livre para anunciar.<br>
                <a href="<?= $basePath ?>/dashboard/contas" class="btn-k btn-k-grad" style="margin-top:1rem"><i class="bi bi-shop"></i> Contas Mercado Livre</a></p>
        </div>
    <?php else: ?>
        <div class="glass-card dash-panel">
            <form method="GET" action="<?= $basePath ?>/dashboard/anunciar" class="hub-anc-busca">
                <?php if (count($contas) > 1): ?>
                    <select name="conta" aria-label="Conta do Mercado Livre">
                        <?php foreach ($contas as $c): ?>
                            <option value="<?= $c->id ?>" <?= $c->id === $conta->id ? 'selected' : '' ?>><?= $e($c->nickname) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input type="hidden" name="conta" value="<?= $conta->id ?>">
                <?php endif; ?>
                <input type="search" name="q" value="<?= $e($termo) ?>" maxlength="500" autofocus
                       placeholder="Nome do produto, marca e modelo, código de barras ou link do Mercado Livre">
                <button type="submit" class="btn-k btn-k-grad"><i class="bi bi-search"></i> Procurar</button>
            </form>
            <p class="form-hint hub-anc-dica">
                <i class="bi bi-lightbulb"></i> Achou um concorrente vendendo bem? Cole o link do anúncio dele: o Hub abre o mesmo produto no catálogo
                e você anuncia nele com fotos e ficha técnica oficiais do Mercado Livre - sem copiar nada do outro vendedor.
            </p>
        </div>

        <?php if ($busca !== null): ?>
            <?php if (!empty($busca['aviso'])): ?><div class="auth-alert success"><?= $e($busca['aviso']) ?></div><?php endif; ?>
            <?php if (!empty($busca['erro'])): ?><div class="auth-alert error"><?= $e($busca['erro']) ?></div><?php endif; ?>

            <?php if ($busca['produtos'] !== []): ?>
                <div class="hub-anc-lista">
                    <?php foreach ($busca['produtos'] as $p): ?>
                        <div class="glass-card hub-anc-card">
                            <?php if ($p['fotos'] !== []): ?>
                                <img src="<?= $e($p['fotos'][0]) ?>" alt="" class="hub-anc-foto" loading="lazy" referrerpolicy="no-referrer">
                            <?php else: ?>
                                <span class="hub-anc-foto anuncio-thumb-vazio"><i class="bi bi-image"></i></span>
                            <?php endif; ?>
                            <div class="hub-anc-info">
                                <strong><?= $e($p['nome']) ?></strong>
                                <span class="text-dim">
                                    <?= $e($p['id']) ?>
                                    <?php if ($p['marca']): ?> · <?= $e($p['marca']) ?><?php endif; ?>
                                    <?php if ($p['modelo']): ?> · <?= $e($p['modelo']) ?><?php endif; ?>
                                    <?php if ($p['gtin']): ?> · EAN <?= $e($p['gtin']) ?><?php endif; ?>
                                </span>
                                <?php if ($p['pai']): ?><span class="hub-tag">Tem variações - escolha na próxima tela</span><?php endif; ?>
                                <?php if ($p['status'] !== 'active'): ?><span class="hub-tag">Produto inativo no catálogo</span><?php endif; ?>
                            </div>
                            <div class="hub-anc-acoes">
                                <a href="<?= $basePath ?>/dashboard/anunciar/produto/<?= $e(rawurlencode($p['id'])) ?>?conta=<?= $conta->id ?>" class="btn-k btn-k-grad btn-k-sm"><i class="bi bi-plus-lg"></i> Anunciar este</a>
                                <a href="<?= $e($p['link']) ?>" target="_blank" rel="noopener" class="btn-k btn-k-outline btn-k-sm"><i class="bi bi-box-arrow-up-right"></i> Ver no ML</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</main>
