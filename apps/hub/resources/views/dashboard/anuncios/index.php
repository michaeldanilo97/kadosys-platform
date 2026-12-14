<?php

use Hub\Models\Anuncio;
use Hub\Models\ContaMl;

/**
 * @var array $config
 * @var array<int, ContaMl> $contas
 * @var array<int, Anuncio> $anuncios
 * @var int $total
 * @var int $pagina
 * @var int $totalPaginas
 * @var array{conta:int, status:string, estoque:string, busca:string, ordem:string} $filtros
 * @var array{total:int, ativos:int, pausados:int, sem_estoque:int, estoque_baixo:int, vendidos:int, valor_estoque:float} $resumo
 * @var ContaMl|null $contaSincronizar
 * @var string $csrfToken
 * @var string $csrf
 * @var string|null $sucesso
 * @var string|null $erro
 * @var string $voltar
 */
$basePath = $config['base_path'] ?? '';
$e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn (float $v): string => 'R$ ' . number_format($v, 2, ',', '.');
$contasConectadas = array_values(array_filter($contas, static fn (ContaMl $c) => $c->conectada()));
$temFiltro = $filtros['conta'] || $filtros['status'] !== '' || $filtros['estoque'] !== '' || $filtros['busca'] !== '';

$linkPagina = static function (int $p) use ($filtros, $basePath): string {
    $q = array_filter($filtros + ['pagina' => $p], static fn ($v) => $v !== '' && $v !== 0 && $v !== null);

    return $basePath . '/dashboard/anuncios?' . http_build_query($q);
};
?>
<main class="dashboard-main">
    <div class="dash-page-head">
        <div>
            <p class="dashboard-eyebrow">Mercado Livre</p>
            <h1 class="dashboard-title">Anúncios</h1>
            <p class="dash-page-subtitle">
                <?= number_format($resumo['total'], 0, ',', '.') ?> anúncios ·
                <?= number_format($resumo['ativos'], 0, ',', '.') ?> ativos ·
                <?= number_format($resumo['pausados'], 0, ',', '.') ?> pausados
            </p>
        </div>
        <?php if ($contasConectadas !== []): ?>
            <div class="hub-sync-acoes">
                <a href="<?= $basePath ?>/dashboard/anunciar" class="btn-k btn-k-outline"><i class="bi bi-plus-lg"></i> Anunciar produto</a>
                <?php if (count($contasConectadas) === 1): ?>
                    <button type="button" class="btn-k btn-k-grad" data-sync-conta="<?= $contasConectadas[0]->id ?>" data-sync-nome="<?= $e($contasConectadas[0]->nickname) ?>">
                        <i class="bi bi-arrow-repeat"></i> Sincronizar
                    </button>
                <?php else: ?>
                    <button type="button" class="btn-k btn-k-grad" data-sync-todas>
                        <i class="bi bi-arrow-repeat"></i> Sincronizar todas
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($sucesso): ?><div class="auth-alert success"><?= $e($sucesso) ?></div><?php endif; ?>
    <?php if ($erro): ?><div class="auth-alert error"><?= $e($erro) ?></div><?php endif; ?>

    <div class="glass-card hub-sync" data-sync-painel hidden
         data-sync-url="<?= $basePath ?>/dashboard/anuncios/sincronizar"
         data-csrf="<?= $e($csrfToken) ?>"
         data-contas="<?= $e(json_encode(array_map(static fn (ContaMl $c) => ['id' => $c->id, 'nome' => $c->nickname], $contasConectadas), JSON_UNESCAPED_UNICODE)) ?>"
         <?php if ($contaSincronizar !== null): ?>data-sync-auto="<?= $contaSincronizar->id ?>"<?php endif; ?>>
        <div class="hub-sync-topo">
            <i class="bi bi-arrow-repeat hub-girando" data-sync-icone></i>
            <strong data-sync-titulo>Sincronizando...</strong>
            <span class="text-dim" data-sync-contador></span>
        </div>
        <div class="hub-progresso"><div class="hub-progresso-barra" data-sync-barra></div></div>
        <p class="text-dim hub-sync-msg" data-sync-msg>Não feche esta página até terminar.</p>
    </div>

    <?php if ($contas === []): ?>
        <div class="glass-card dash-panel hub-onboarding">
            <div class="hub-onboarding-icone"><i class="bi bi-plug-fill"></i></div>
            <div>
                <h2>Conecte uma conta pra ver seus anúncios</h2>
                <p>Os anúncios aparecem aqui depois que você conectar sua conta de vendedor do Mercado Livre.</p>
                <a href="<?= $basePath ?>/dashboard/contas" class="btn-k btn-k-grad"><i class="bi bi-link-45deg"></i> Ir para Contas Mercado Livre</a>
            </div>
        </div>
    <?php else: ?>
        <form method="GET" action="<?= $basePath ?>/dashboard/anuncios" class="glass-card hub-filtros">
            <div class="crud-search">
                <i class="bi bi-search"></i>
                <input type="search" name="busca" value="<?= $e($filtros['busca']) ?>" placeholder="Buscar por título, código (MLB...) ou SKU">
            </div>
            <?php if (count($contas) > 1): ?>
                <select name="conta" aria-label="Conta">
                    <option value="">Todas as contas</option>
                    <?php foreach ($contas as $conta): ?>
                        <option value="<?= $conta->id ?>" <?= $filtros['conta'] === $conta->id ? 'selected' : '' ?>><?= $e($conta->nickname) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <select name="status" aria-label="Status">
                <option value="">Todos os status</option>
                <?php foreach (Anuncio::STATUS as $valor => [$label]): ?>
                    <option value="<?= $valor ?>" <?= $filtros['status'] === $valor ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <select name="estoque" aria-label="Estoque">
                <option value="">Qualquer estoque</option>
                <option value="zerado" <?= $filtros['estoque'] === 'zerado' ? 'selected' : '' ?>>Sem estoque</option>
                <option value="baixo" <?= $filtros['estoque'] === 'baixo' ? 'selected' : '' ?>>Estoque baixo (1 a <?= Anuncio::ESTOQUE_BAIXO ?>)</option>
            </select>
            <select name="ordem" aria-label="Ordenar">
                <?php foreach ([
                    'recentes' => 'Mais recentes',
                    'vendidos' => 'Mais vendidos',
                    'preco_maior' => 'Maior preço',
                    'preco_menor' => 'Menor preço',
                    'estoque_menor' => 'Menor estoque',
                    'titulo' => 'Título (A-Z)',
                ] as $valor => $label): ?>
                    <option value="<?= $valor ?>" <?= $filtros['ordem'] === $valor ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn-k btn-k-grad"><i class="bi bi-funnel"></i> Filtrar</button>
            <?php if ($temFiltro): ?>
                <a href="<?= $basePath ?>/dashboard/anuncios" class="btn-k btn-k-outline">Limpar</a>
            <?php endif; ?>
        </form>

        <div class="glass-card dash-panel">
            <?php if ($anuncios === []): ?>
                <p class="crud-empty">
                    <?= $temFiltro
                        ? 'Nenhum anúncio encontrado com esses filtros.'
                        : 'Nenhum anúncio sincronizado ainda - clique em "Sincronizar" pra trazer seus anúncios do Mercado Livre.' ?>
                </p>
            <?php else: ?>
                <p class="text-dim hub-nota"><?= number_format($total, 0, ',', '.') ?> resultado<?= $total === 1 ? '' : 's' ?> · edite preço/estoque direto na linha e clique em <i class="bi bi-check2"></i> pra enviar ao Mercado Livre.</p>
                <div class="crud-table-wrapper">
                    <table class="crud-table hub-tabela">
                        <thead>
                            <tr>
                                <th>Anúncio</th>
                                <th>Status</th>
                                <th>Preço / Estoque</th>
                                <th class="hub-num">Vendidos</th>
                                <th class="actions-col">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($anuncios as $anuncio): ?>
                                <tr>
                                    <td>
                                        <a href="<?= $basePath ?>/dashboard/anuncios/<?= $anuncio->id ?>" class="hub-anuncio-cel">
                                            <?php require dirname(__DIR__, 2) . '/partials/anuncio-thumb.php'; ?>
                                            <span>
                                                <strong><?= $e($anuncio->titulo) ?></strong>
                                                <small>
                                                    <?= $e($anuncio->mlItemId) ?>
                                                    <?php if ($anuncio->sku): ?> · SKU <?= $e($anuncio->sku) ?><?php endif; ?>
                                                    · <?= $e($anuncio->tipoLabel()) ?>
                                                    <?php if (count($contas) > 1): ?> · <?= $e($anuncio->contaNickname) ?><?php endif; ?>
                                                </small>
                                                <span class="hub-tags">
                                                    <?php if ($anuncio->freteGratis): ?><span class="hub-tag verde">Frete grátis</span><?php endif; ?>
                                                    <?php if ($anuncio->logistica === 'fulfillment'): ?><span class="hub-tag azul">Full</span><?php endif; ?>
                                                    <?php if ($anuncio->catalogo): ?><span class="hub-tag roxo">Catálogo</span><?php endif; ?>
                                                    <?php if ($anuncio->temVariacoes()): ?><span class="hub-tag"><?= $anuncio->qtdVariacoes ?> variações</span><?php endif; ?>
                                                </span>
                                            </span>
                                        </a>
                                    </td>
                                    <td><span class="hub-status <?= $anuncio->statusCor() ?>"><?= $e($anuncio->statusLabel()) ?></span></td>
                                    <td>
                                        <?php if ($anuncio->editavel()): ?>
                                            <form method="POST" action="<?= $basePath ?>/dashboard/anuncios/<?= $anuncio->id ?>/atualizar" class="hub-edicao-rapida">
                                                <?= $csrf ?>
                                                <input type="hidden" name="voltar" value="<?= $e($voltar) ?>">
                                                <label>
                                                    <span>R$</span>
                                                    <input type="text" name="preco" inputmode="decimal" value="<?= number_format($anuncio->preco, 2, ',', '') ?>" aria-label="Preço">
                                                </label>
                                                <label title="<?= $anuncio->temVariacoes() ? 'Estoque por variação - altere no Mercado Livre' : ($anuncio->logistica === 'fulfillment' ? 'Estoque controlado pelo Full' : 'Estoque') ?>">
                                                    <span>Est.</span>
                                                    <input type="number" name="estoque" min="0" max="99999" value="<?= $anuncio->estoque ?>" aria-label="Estoque"
                                                        class="<?= $anuncio->estoque <= 0 ? 'hub-zerado' : ($anuncio->estoque <= Anuncio::ESTOQUE_BAIXO ? 'hub-baixo' : '') ?>"
                                                        <?= $anuncio->temVariacoes() || $anuncio->logistica === 'fulfillment' ? 'readonly' : '' ?>>
                                                </label>
                                                <button type="submit" class="crud-icon-btn" title="Salvar no Mercado Livre"><i class="bi bi-check2"></i></button>
                                            </form>
                                        <?php else: ?>
                                            <strong><?= $moeda($anuncio->preco) ?></strong>
                                            <small class="text-dim"> · <?= $anuncio->estoque ?> un.</small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="hub-num"><?= number_format($anuncio->vendidos, 0, ',', '.') ?></td>
                                    <td class="actions-col">
                                        <div class="hub-acoes">
                                            <?php if ($anuncio->podePausar() || $anuncio->podeReativar()): ?>
                                                <form method="POST" action="<?= $basePath ?>/dashboard/anuncios/<?= $anuncio->id ?>/status"
                                                      <?php if ($anuncio->podePausar()): ?>data-confirm="Pausar este anúncio no Mercado Livre? Ele deixa de aparecer pros compradores até você reativar."<?php endif; ?>>
                                                    <?= $csrf ?>
                                                    <input type="hidden" name="voltar" value="<?= $e($voltar) ?>">
                                                    <input type="hidden" name="acao" value="<?= $anuncio->podePausar() ? 'pausar' : 'reativar' ?>">
                                                    <button type="submit" class="crud-icon-btn" title="<?= $anuncio->podePausar() ? 'Pausar' : 'Reativar' ?>">
                                                        <i class="bi <?= $anuncio->podePausar() ? 'bi-pause-fill' : 'bi-play-fill' ?>"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <button type="button" class="crud-icon-btn hub-btn-comparar" title="Comparar com concorrentes"
                                                    data-comparar="<?= $basePath ?>/dashboard/anuncios/<?= $anuncio->id ?>/comparar"
                                                    data-csrf="<?= $e($csrfToken) ?>"
                                                    data-comparar-titulo="<?= $e($anuncio->titulo) ?>"><i class="bi bi-people"></i></button>
                                            <a href="<?= $basePath ?>/dashboard/anuncios/<?= $anuncio->id ?>" class="crud-icon-btn" title="Detalhes"><i class="bi bi-eye"></i></a>
                                            <?php if ($anuncio->permalink): ?>
                                                <a href="<?= $e($anuncio->permalink) ?>" target="_blank" rel="noopener" class="crud-icon-btn" title="Ver no Mercado Livre"><i class="bi bi-box-arrow-up-right"></i></a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($totalPaginas > 1): ?>
                    <nav class="crud-pagination" aria-label="Paginação">
                        <?php if ($pagina > 1): ?><a href="<?= $e($linkPagina($pagina - 1)) ?>">&laquo; Anterior</a><?php endif; ?>
                        <?php for ($p = max(1, $pagina - 2); $p <= min($totalPaginas, $pagina + 2); $p++): ?>
                            <?php if ($p === $pagina): ?>
                                <span class="atual"><?= $p ?></span>
                            <?php else: ?>
                                <a href="<?= $e($linkPagina($p)) ?>"><?= $p ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                        <?php if ($pagina < $totalPaginas): ?><a href="<?= $e($linkPagina($pagina + 1)) ?>">Próxima &raquo;</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</main>
