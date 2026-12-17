<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Familia;
use Neo\Models\Produto;

$base = $config['base_path'] ?? '';
$editar = $usuario->pode('comercial.produtos.editar');
$abaAtiva = 'produtos';
$link = static fn (array $f): string => $base . '/comercial/produtos?' . http_build_query($f);
?>
<?php require __DIR__ . '/../partes/abas-produtos.php'; ?>

<div class="kpis">
    <a class="kpi" href="<?= $link([]) ?>"><span>Produtos ativos</span><strong><?= number_format((int) ($resumo['total'] ?? 0), 0, ',', '.') ?></strong></a>
    <a class="kpi" href="<?= $link(['unidade' => 'MT']) ?>"><span>Em metro (MT)</span><strong><?= number_format((int) ($resumo['mt'] ?? 0), 0, ',', '.') ?></strong></a>
    <a class="kpi" href="<?= $link(['unidade' => 'KG']) ?>"><span>Em quilo (KG)</span><strong><?= number_format((int) ($resumo['kg'] ?? 0), 0, ',', '.') ?></strong></a>
    <a class="kpi<?= ($resumo['sem_familia'] ?? 0) > 0 ? ' atencao' : '' ?>" href="<?= $link(['situacao' => 'sem_familia']) ?>"><span>Sem família</span><strong><?= (int) ($resumo['sem_familia'] ?? 0) ?></strong></a>
</div>

<section class="cartao">
    <div class="cabecalho-acoes">
        <div>
            <h2>Produtos</h2>
            <p class="sub" style="margin:0">A unidade (MT ou KG) do cadastro será usada para validar as quantidades dos relatórios.</p>
        </div>
        <?php if ($editar): ?>
            <div class="linha-acoes">
                <a class="btn" href="<?= $base ?>/comercial/produtos/importar"><?= Icone::svg('upload') ?> Importar cadastro</a>
                <a class="btn btn-primario" href="<?= $base ?>/comercial/produtos/novo"><?= Icone::svg('mais') ?> Novo produto</a>
            </div>
        <?php endif; ?>
    </div>

    <form class="filtros" method="get" action="<?= $base ?>/comercial/produtos">
        <div class="campo largo"><label for="q">Buscar</label><input id="q" name="q" value="<?= View::e($filtros['q']) ?>" placeholder="Código UNO, descrição ou agrupamento"></div>
        <div class="campo"><label for="unidade">Unidade</label>
            <select id="unidade" name="unidade"><option value="">Todas</option><?php foreach (Produto::UNIDADES as $u => $r): ?><option value="<?= $u ?>"<?= $filtros['unidade'] === $u ? ' selected' : '' ?>><?= $u ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="familia">Família</label>
            <select id="familia" name="familia"><option value="">Todas</option>
                <?php foreach ($familias as $f): ?><option value="<?= (int) $f['id'] ?>"<?= $filtros['familia'] === (string) $f['id'] ? ' selected' : '' ?>><?= View::e(Familia::nome($f)) ?></option><?php endforeach; ?>
            </select></div>
        <div class="campo"><label for="situacao">Situação</label>
            <select id="situacao" name="situacao">
                <?php foreach (['' => 'Todas', 'sem_familia' => 'Sem família', 'provisorio' => 'Cadastro incompleto', 'inativo' => 'Inativos'] as $v => $r): ?>
                    <option value="<?= $v ?>"<?= $filtros['situacao'] === $v ? ' selected' : '' ?>><?= $r ?></option>
                <?php endforeach; ?>
            </select></div>
        <?php foreach (['subgrupo', 'subgrupo_02'] as $n): ?><?php if ($filtros[$n] !== ''): ?><input type="hidden" name="<?= $n ?>" value="<?= View::e($filtros[$n]) ?>"><?php endif; ?><?php endforeach; ?>
        <button type="submit" class="btn">Filtrar</button>
    </form>

    <?php if ($resultado['itens'] === []): ?>
        <p class="vazio-texto">Nenhum produto encontrado.<?= $editar && $resultado['total'] === 0 ? ' Use "Importar cadastro" com a planilha da tabela de produtos.' : '' ?></p>
    <?php else: ?>
        <div class="tabela-wrap">
            <table class="tabela">
                <thead><tr><th>Código UNO</th><th>Descrição técnica</th><th>Un.</th><th>Família</th></tr></thead>
                <tbody>
                <?php foreach ($resultado['itens'] as $p): ?>
                    <tr>
                        <td class="texto-mono"><a href="<?= $base ?>/comercial/produtos/<?= (int) $p['id'] ?>"><?= View::e($p['codigo_uno']) ?></a></td>
                        <td><?= View::e($p['descricao_tecnica'] ?? '—') ?><?php if ($p['tabela_preco_grupo']): ?><small><?= View::e($p['tabela_preco_grupo']) ?></small><?php endif; ?>
                            <?php if (!$p['ativo']): ?><span class="etiqueta etiqueta-off">Inativo</span><?php endif; ?></td>
                        <td><span class="etiqueta"><?= View::e($p['unidade'] ?? '—') ?></span></td>
                        <td><?= $p['familia_id'] ? '<a href="' . $base . '/comercial/familias/' . (int) $p['familia_id'] . '">' . View::e(Familia::nome($p + ['id' => $p['familia_id']])) . '</a>' : '<span class="etiqueta etiqueta-cobre">Sem família</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php $total = $resultado['total']; $urlBase = $base . '/comercial/produtos'; require __DIR__ . '/../partes/paginacao.php'; ?>
</section>
