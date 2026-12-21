<?php
use Neo\Core\GuiaCategorias;
use Neo\Core\View;
use Neo\Models\MktMaterial;

$b = $config['base_path'] ?? '';
$cat = GuiaCategorias::existe($p['categoria']) ? GuiaCategorias::CATEGORIAS[$p['categoria']] : null;
$esp = $p['especificacao'];
$rotuloChave = ['formacao' => 'Formação', 'secao' => 'Seção', 'codigo' => 'Seção'];
?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/guia.css?v=<?= View::assetVersion('assets/css/guia.css') ?>">

<div class="guia-secao-topo" style="margin-top:0">
    <a class="btn" href="<?= $b ?>/comercial/guia">← Voltar ao guia</a>
</div>

<section class="guia-prod-topo cartao">
    <span class="guia-codigo"><?= View::e($p['codigo']) ?></span>
    <h2><?= View::e($p['descricao']) ?></h2>
    <?php if ($p['descricao_tecnica'] !== '' && $p['descricao_tecnica'] !== $p['descricao']): ?><p class="sub">Descrição técnica: <?= View::e(str_replace('_x000D_', ' ', $p['descricao_tecnica'])) ?></p><?php endif; ?>
    <p class="sub"><?= View::e($p['familia'] ?? 'Sem família') ?><?= $p['unidade'] ? ' · ' . View::e($p['unidade']) : '' ?></p>
    <div class="guia-prod-meta">
        <?php if ($linha !== null): ?>
            <a class="guia-pilula" style="--cena:#14B8A6" href="<?= $b ?>/comercial/guia/linha/<?= View::e($linha['slug']) ?>">📘 <?= View::e($linha['nome']) ?></a>
        <?php endif; ?>
        <?php if ($cat !== null): ?>
            <a class="guia-pilula" style="--cena:<?= View::e($cat['cor']) ?>" href="<?= $b ?>/comercial/guia/<?= View::e($p['categoria']) ?>"><?= $cat['icone'] ?> <?= View::e($cat['titulo']) ?></a>
        <?php else: ?>
            <span class="guia-sem-cena">Categoria de aplicação não definida para a família<?= $podeEditar ? ' · <a href="' . $b . '/comercial/guia/familias">definir</a>' : '' ?></span>
        <?php endif; ?>
    </div>
    <?php if ($p['atributos'] !== []): ?>
        <h3 class="guia-rotulo">Lido na descrição</h3>
        <span class="guia-attrs grande"><?php foreach ($p['atributos'] as $a): ?><span><?= View::e($a) ?></span><?php endforeach; ?></span>
    <?php endif; ?>
    <?php if ($p['observacao']): ?><p class="guia-obs"><?= View::e($p['observacao']) ?></p><?php endif; ?>
</section>

<?php if ($linha === null): ?>
    <section class="cartao guia-aviso-vinculo">
        <strong>Não foi possível ligar este produto a uma linha do catálogo.</strong>
        <p><?= View::e($p['motivo'] ?? 'A descrição não traz informação suficiente para identificar a construção do cabo.') ?></p>
        <p class="sub">A ligação é feita só quando a descrição informa a construção sem ambiguidade. Consulte o setor técnico ou as <a href="<?= $b ?>/comercial/guia#linhas">linhas do catálogo</a>.</p>
    </section>
<?php else: ?>
    <section class="cartao">
        <h2>Especificação (tabela do catálogo)</h2>
        <?php foreach ($esp['avisos'] as $av): ?><p class="guia-alerta">⚠️ <?= View::e($av) ?></p><?php endforeach; ?>
        <?php if ($esp['tabelas'] === []): ?>
            <p class="sub">Nenhuma linha das tabelas do catálogo corresponde exatamente a este produto. Veja a ficha e as tabelas completas na <a href="<?= $b ?>/comercial/guia/linha/<?= View::e($linha['slug']) ?>">página da linha</a>.</p>
        <?php endif; ?>
        <div class="guia-specs">
            <?php foreach ($esp['tabelas'] as $t): $tb = $t['tabela']; foreach ($t['linhas'] as $r): ?>
                <article class="guia-spec">
                    <header>
                        <strong><?= View::e($tb['titulo']) ?></strong>
                        <small><?= View::e(($rotuloChave[$tb['chave']] ?? 'Chave') . ': ' . $r['chave'] . (($r['codigo'] ?? '') !== '' ? ' · código ' . $r['codigo'] : '')) ?><?= ($tb['norma'] ?? '') !== '' ? ' · ' . View::e($tb['norma']) : '' ?></small>
                    </header>
                    <?php if (($tb['aviso'] ?? '') !== ''): ?><p class="guia-alerta">⚠️ <?= View::e($tb['aviso']) ?></p><?php endif; ?>
                    <dl>
                        <?php foreach ($tb['colunas'] as $i => $col): ?><div><dt><?= View::e($col) ?></dt><dd><?= View::e($r['valores'][$i] ?? '') ?></dd></div><?php endforeach; ?>
                    </dl>
                    <?php if (($tb['nota'] ?? '') !== ''): ?><details class="guia-nota"><summary>Condições da tabela</summary><?= View::e($tb['nota']) ?></details><?php endif; ?>
                </article>
            <?php endforeach; endforeach; ?>
        </div>
    </section>

    <section class="cartao">
        <h2>Ficha da linha: <?= View::e($linha['nome']) ?></h2>
        <?php $fichaCompacta = false; require __DIR__ . '/_ficha.php'; ?>
    </section>
<?php endif; ?>

<section class="guia-info">
    <article class="cartao">
        <h2>Padrões das concessionárias</h2>
        <?php if ($padroes === []): ?>
            <p class="sub">Nenhum padrão cadastrado para esta linha ou categoria. <a href="<?= $b ?>/comercial/concessionarias">Ver concessionárias</a>.</p>
        <?php else: ?>
            <ul class="guia-padroes">
                <?php foreach ($padroes as $pd): ?>
                    <li><a href="<?= $b ?>/comercial/concessionarias/<?= (int) $pd['concessionaria_id'] ?>"><strong><?= View::e($pd['concessionaria']) ?></strong> <?= View::e($pd['titulo']) ?></a>
                        <small><?= View::e(implode(' · ', array_filter([$pd['documento'], $pd['revisao'] ? 'rev. ' . $pd['revisao'] : null]))) ?></small></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>
    <?php if ($materiais !== []): ?>
        <article class="cartao">
            <h2>Materiais para enviar</h2>
            <ul class="guia-materiais">
                <?php foreach ($materiais as $m): [$tr, $ti] = MktMaterial::TIPOS[$m['tipo']] ?? MktMaterial::TIPOS['outro']; ?>
                    <li><a href="<?= $b ?>/comercial/vitrine/<?= (int) $m['id'] ?>"><span aria-hidden="true"><?= $ti ?></span> <?= View::e($m['titulo']) ?> <small><?= View::e($tr) ?></small></a></li>
                <?php endforeach; ?>
            </ul>
        </article>
    <?php endif; ?>
</section>
<p class="sub guia-aviso">A identificação usa só o que está escrito na descrição do produto e casa com a tabela do catálogo apenas quando os dados batem exatamente. Na dúvida, confirme com o setor técnico.</p>
