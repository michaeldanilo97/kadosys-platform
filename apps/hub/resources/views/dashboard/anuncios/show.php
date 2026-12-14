<?php

use Hub\Models\Anuncio;
use Hub\Models\AnuncioAlteracao;

/**
 * @var array $config
 * @var Anuncio $anuncio
 * @var array<int, AnuncioAlteracao> $historico
 * @var string $csrf
 * @var string $csrfToken
 * @var string|null $sucesso
 * @var string|null $erro
 */
$basePath = $config['base_path'] ?? '';
$e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn (float $v): string => 'R$ ' . number_format($v, 2, ',', '.');
$data = static fn (?string $v): string => $v !== null ? (new DateTimeImmutable($v))->format('d/m/Y H:i') : '-';
$voltarDetalhe = $basePath . '/dashboard/anuncios/' . $anuncio->id;
$estoqueBloqueado = $anuncio->temVariacoes() || $anuncio->logistica === 'fulfillment';
?>
<main class="dashboard-main">
    <p class="dashboard-eyebrow"><a href="<?= $basePath ?>/dashboard/anuncios"><i class="bi bi-arrow-left"></i> Anúncios</a></p>

    <?php if ($sucesso): ?><div class="auth-alert success"><?= $e($sucesso) ?></div><?php endif; ?>
    <?php if ($erro): ?><div class="auth-alert error"><?= $e($erro) ?></div><?php endif; ?>

    <div class="glass-card dash-panel hub-detalhe-topo">
        <?php if ($anuncio->thumbnail): ?>
            <img src="<?= $e($anuncio->thumbnail) ?>" alt="" class="hub-detalhe-img" referrerpolicy="no-referrer">
        <?php else: ?>
            <span class="hub-detalhe-img anuncio-thumb-vazio"><i class="bi bi-image"></i></span>
        <?php endif; ?>
        <div class="hub-detalhe-info">
            <h1 class="dashboard-title"><?= $e($anuncio->titulo) ?></h1>
            <p class="text-dim">
                <?= $e($anuncio->mlItemId) ?> · conta <?= $e($anuncio->contaNickname) ?>
                <?php if ($anuncio->sku): ?> · SKU <?= $e($anuncio->sku) ?><?php endif; ?>
            </p>
            <div class="hub-tags">
                <span class="hub-status <?= $anuncio->statusCor() ?>"><?= $e($anuncio->statusLabel()) ?></span>
                <span class="hub-tag"><?= $e($anuncio->tipoLabel()) ?></span>
                <?php if ($anuncio->condicao): ?><span class="hub-tag"><?= $anuncio->condicao === 'new' ? 'Novo' : ($anuncio->condicao === 'used' ? 'Usado' : $e($anuncio->condicao)) ?></span><?php endif; ?>
                <?php if ($anuncio->freteGratis): ?><span class="hub-tag verde">Frete grátis</span><?php endif; ?>
                <?php if ($anuncio->logisticaLabel()): ?><span class="hub-tag azul"><?= $e($anuncio->logisticaLabel()) ?></span><?php endif; ?>
                <?php if ($anuncio->catalogo): ?><span class="hub-tag roxo">Catálogo</span><?php endif; ?>
                <?php if ($anuncio->temVariacoes()): ?><span class="hub-tag"><?= $anuncio->qtdVariacoes ?> variações</span><?php endif; ?>
            </div>
            <?php if ($anuncio->subStatus): ?>
                <p class="hub-conta-erro"><i class="bi bi-info-circle"></i> Situação no Mercado Livre: <?= $e(implode(' · ', $anuncio->subStatusLabels())) ?> <small>(<?= $e($anuncio->subStatus) ?>)</small></p>
            <?php endif; ?>
        </div>
        <?php if ($anuncio->permalink): ?>
            <div class="hub-detalhe-botoes">
            <button type="button" class="btn-k btn-k-grad"
                    data-comparar="<?= $basePath ?>/dashboard/anuncios/<?= $anuncio->id ?>/comparar"
                    data-csrf="<?= $e($csrfToken) ?>"
                    data-comparar-titulo="<?= $e($anuncio->titulo) ?>"><i class="bi bi-people"></i> Comparar com concorrentes</button>
            <a href="<?= $e($anuncio->permalink) ?>" target="_blank" rel="noopener" class="btn-k btn-k-outline"><i class="bi bi-box-arrow-up-right"></i> Ver no Mercado Livre</a>
            </div>
        <?php endif; ?>
    </div>

    <div class="kpi-grid">
        <div class="glass-card kpi-card"><p class="kpi-label">Preço</p><p class="kpi-valor"><?= $moeda($anuncio->preco) ?></p></div>
        <div class="glass-card kpi-card"><p class="kpi-label">Estoque disponível</p><p class="kpi-valor"><?= number_format($anuncio->estoque, 0, ',', '.') ?></p></div>
        <div class="glass-card kpi-card"><p class="kpi-label">Vendidos</p><p class="kpi-valor"><?= number_format($anuncio->vendidos, 0, ',', '.') ?></p></div>
        <div class="glass-card kpi-card"><p class="kpi-label">Criado no ML em</p><p class="kpi-valor hub-kpi-menor"><?= $data($anuncio->mlCriadoEm) ?></p></div>
    </div>

    <?php if ($anuncio->permalink): ?>
        <div class="glass-card dash-panel hub-cnc-painel"
             data-concorrentes-auto="<?= $basePath ?>/dashboard/anuncios/<?= $anuncio->id ?>/comparar"
         data-anunciar-base="<?= $basePath ?>/dashboard/anunciar?conta=<?= $anuncio->mlContaId ?>"
             data-csrf="<?= $e($csrfToken) ?>">
            <div class="dash-panel-head">
                <h2><i class="bi bi-people"></i> Principais concorrentes</h2>
                <button type="button" class="btn-k btn-k-outline btn-k-sm"
                        data-comparar="<?= $basePath ?>/dashboard/anuncios/<?= $anuncio->id ?>/comparar"
                        data-csrf="<?= $e($csrfToken) ?>"
                        data-comparar-titulo="<?= $e($anuncio->titulo) ?>"><i class="bi bi-layout-three-columns"></i> Comparação completa</button>
            </div>
            <div class="hub-cnc-conteudo"></div>
        </div>
    <?php endif; ?>

    <div class="hub-grid-2">
        <div class="glass-card dash-panel">
            <div class="dash-panel-head"><h2><i class="bi bi-pencil-square"></i> Editar no Mercado Livre</h2></div>

            <?php if (!$anuncio->editavel()): ?>
                <p class="crud-empty">Só anúncios ativos ou pausados podem ser alterados por aqui.</p>
            <?php else: ?>
                <form method="POST" action="<?= $basePath ?>/dashboard/anuncios/<?= $anuncio->id ?>/atualizar" class="crud-form-grid">
                    <?= $csrf ?>
                    <input type="hidden" name="voltar" value="<?= $e($voltarDetalhe) ?>">
                    <div class="form-field">
                        <label for="preco">Preço (R$)</label>
                        <input type="text" id="preco" name="preco" inputmode="decimal" value="<?= number_format($anuncio->preco, 2, ',', '.') ?>" required>
                        <?php if ($anuncio->temVariacoes()): ?>
                            <span class="form-hint">Aplicado em todas as <?= $anuncio->qtdVariacoes ?> variações.</span>
                        <?php endif; ?>
                    </div>
                    <div class="form-field">
                        <label for="estoque">Estoque</label>
                        <input type="number" id="estoque" name="estoque" min="0" max="99999" value="<?= $anuncio->estoque ?>" <?= $estoqueBloqueado ? 'readonly' : '' ?>>
                        <?php if ($anuncio->temVariacoes()): ?>
                            <span class="form-hint">Estoque por variação (cor/tamanho) - altere direto no Mercado Livre.</span>
                        <?php elseif ($anuncio->logistica === 'fulfillment'): ?>
                            <span class="form-hint">Anúncio no Full: o estoque é o do armazém do Mercado Livre.</span>
                        <?php endif; ?>
                    </div>
                    <div class="crud-form-actions crud-field-full">
                        <button type="submit" class="btn-k btn-k-grad"><i class="bi bi-cloud-upload"></i> Salvar no Mercado Livre</button>
                    </div>
                </form>

                <?php if ($anuncio->podePausar() || $anuncio->podeReativar()): ?>
                    <form method="POST" action="<?= $basePath ?>/dashboard/anuncios/<?= $anuncio->id ?>/status" class="hub-form-status"
                          <?php if ($anuncio->podePausar()): ?>data-confirm="Pausar este anúncio no Mercado Livre? Ele deixa de aparecer pros compradores até você reativar."<?php endif; ?>>
                        <?= $csrf ?>
                        <input type="hidden" name="voltar" value="<?= $e($voltarDetalhe) ?>">
                        <input type="hidden" name="acao" value="<?= $anuncio->podePausar() ? 'pausar' : 'reativar' ?>">
                        <?php if ($anuncio->podePausar()): ?>
                            <button type="submit" class="btn-k btn-k-outline"><i class="bi bi-pause-fill"></i> Pausar anúncio</button>
                        <?php else: ?>
                            <button type="submit" class="btn-k btn-k-grad"><i class="bi bi-play-fill"></i> Reativar anúncio</button>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            <?php endif; ?>

            <p class="text-dim hub-nota">Última sincronização deste anúncio: <?= $data($anuncio->sincronizadoEm) ?></p>
        </div>

        <div class="glass-card dash-panel">
            <div class="dash-panel-head"><h2><i class="bi bi-clock-history"></i> Histórico de alterações</h2></div>
            <?php if ($historico === []): ?>
                <p class="crud-empty">Nenhuma alteração feita pelo painel ainda.</p>
            <?php else: ?>
                <ul class="hub-historico">
                    <?php foreach ($historico as $h): ?>
                        <li>
                            <span class="hub-tag"><?= $e($h->campoLabel()) ?></span>
                            <span><?= $e($h->valorAnterior ?? '-') ?> <i class="bi bi-arrow-right"></i> <strong><?= $e($h->valorNovo ?? '-') ?></strong></span>
                            <small class="text-dim"><?= $data($h->createdAt) ?><?= $h->usuarioNome ? ' · ' . $e($h->usuarioNome) : '' ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</main>
