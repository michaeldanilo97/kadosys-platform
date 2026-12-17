<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Familia;

$base = $config['base_path'] ?? '';
$editar = $usuario->pode('comercial.produtos.editar');
$p = $produto;
$rotulos = [
    'codigo_uno' => 'Código UNO', 'descricao_tecnica' => 'Descrição técnica', 'descricao_comercial' => 'Descrição comercial',
    'unidade' => 'Unidade', 'tabela_preco_grupo' => 'Agrupamento', 'secao' => 'Seção (bitola)', 'familia_id' => 'Família', 'ativo' => 'Situação',
];
$formatarValor = static fn (string $c, ?string $v): string => $v === null ? '—' : match ($c) {
    'familia_id' => $familias[(int) $v] ?? ('#' . $v),
    'ativo' => $v === '1' ? 'Ativo' : 'Inativo',
    default => $v,
};
?>
<p><a href="<?= $base ?>/comercial/produtos">‹ Produtos</a></p>

<section class="cartao">
    <div class="cabecalho-acoes">
        <div>
            <h2 class="texto-mono"><?= View::e($p['codigo_uno']) ?></h2>
            <p class="sub" style="margin:0"><?= View::e($p['descricao_tecnica'] ?? 'Sem descrição técnica') ?></p>
        </div>
        <?php if ($editar): ?><a class="btn btn-primario" href="<?= $base ?>/comercial/produtos/<?= (int) $p['id'] ?>/editar">Editar</a><?php endif; ?>
    </div>
    <div class="duas-colunas">
        <dl class="dados" style="align-content:start">
            <div><dt>Unidade</dt><dd><?= View::e($p['unidade'] ?? '—') ?></dd></div>
            <div><dt>Situação</dt><dd><?= $p['ativo'] ? 'Ativo' : 'Inativo' ?></dd></div>
            <div><dt>Descrição comercial</dt><dd><?= View::e($p['descricao_comercial'] ?? '—') ?></dd></div>
            <div><dt>Agrupamento (TABELA PRECO)</dt><dd><?= View::e($p['tabela_preco_grupo'] ?? '—') ?></dd></div>
            <div><dt>Família</dt><?= $p['familia_id'] ? '<dd><a href="' . $base . '/comercial/familias/' . (int) $p['familia_id'] . '">' . View::e(Familia::nome($p + ['id' => $p['familia_id']])) . '</a></dd>' : '<dd class="falta">Sem família</dd>' ?></div>
            <div><dt>Seção (bitola)</dt><dd><?= View::e($p['secao'] ?? '—') ?></dd></div>
            <div><dt>Subgrupo / Subgrupo 02</dt><dd><?= $p['familia_id'] ? View::e($p['subgrupo'] . ' / ' . $p['subgrupo_02']) : '—' ?></dd></div>
        </dl>
        <div class="foto foto-grande<?= $foto ? '' : ' foto-vazia' ?>"<?= $foto ? ' style="background-image:url(\'' . $base . '/uploads/familias/' . View::e($foto) . '\')"' : '' ?> role="img" aria-label="Foto da família">
            <?= $foto ? '' : Icone::svg('cabo') ?>
        </div>
    </div>
    <p class="sub" style="margin:1.2rem 0 0">Vendas e faturamento do produto entram na Fase 5.</p>
</section>

<?php if ($precos !== null): ?>
    <section class="cartao" style="margin-top:1.25rem">
        <h2>Preços nas tabelas</h2>
        <p class="sub">Uma linha por versão importada (mais recente primeiro). Passe o mouse no preço para ver o valor exato.</p>
        <?php if ($precos === []): ?>
            <p class="vazio-texto">Este produto não aparece em nenhuma tabela de preços importada.</p>
        <?php else: ?>
            <div class="tabela-wrap"><table class="tabela">
                <thead><tr><th>Competência</th><th>Importada em</th><?php foreach (\Neo\Models\TabelaPreco::COLUNAS as $rot): ?><th class="num"><?= $rot ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php foreach ($precos as $t): ?>
                    <tr>
                        <td><a href="<?= $base ?>/comercial/tabelas/<?= (int) $t['id'] ?>"><?= View::e(\Neo\Models\TabelaPreco::competenciaTexto($t['competencia'])) ?></a></td>
                        <td><?= View::e(\Neo\Core\Formato::dataHora($t['concluida_em'])) ?></td>
                        <?php foreach (array_keys(\Neo\Models\TabelaPreco::COLUNAS) as $c): ?><td class="num" title="<?= View::e($t['p' . $c] ?? '') ?>"><?= \Neo\Models\TabelaPreco::preco($t['p' . $c]) ?></td><?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<div style="margin-top:1.25rem"><?php require __DIR__ . '/../partes/alteracoes.php'; ?></div>

<?php if ($editar && $podeExcluir): ?>
    <form method="post" action="<?= $base ?>/comercial/produtos/<?= (int) $p['id'] ?>/excluir" data-confirmar="Excluir o produto <?= View::e($p['codigo_uno']) ?>? Use só para cadastro feito por engano." style="margin-top:1.25rem">
        <?= $csrf ?><button type="submit" class="btn btn-perigo">Excluir produto</button>
    </form>
<?php endif; ?>
