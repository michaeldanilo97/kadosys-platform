<?php
use Neo\Core\Formato;
use Neo\Core\View;
use Neo\Models\TabelaPreco;

$base = $config['base_path'] ?? '';
$t = $tabela;
$colunas = TabelaPreco::COLUNAS;
?>
<p><a href="<?= $base ?>/comercial/tabelas">‹ Tabelas de preços</a></p>

<section class="cartao">
    <div class="cabecalho-acoes">
        <div>
            <h2>Tabela <?= View::e(TabelaPreco::competenciaTexto($t['competencia'])) ?> · versão <?= (int) $t['versao'] ?> de <?= (int) $t['versoes_competencia'] ?>
                <?php if ($atual !== null && $atual['id'] === $t['id']): ?> <span class="etiqueta etiqueta-ok">Atual</span><?php endif; ?></h2>
            <p class="sub" style="margin:0">Importada em <?= View::e(Formato::dataHora($t['concluida_em'] ?? $t['created_at'])) ?> por <?= View::e($t['usuario_nome'] ?? '—') ?> · <?= View::e($t['arquivo_nome'] ?? '') ?><?= $t['observacao'] ? ' · ' . View::e($t['observacao']) : '' ?></p>
        </div>
        <?php if ($anterior !== null): ?><a class="btn" href="<?= $base ?>/comercial/tabelas/comparar?<?= http_build_query(['de' => $anterior['id'], 'para' => $t['id']]) ?>">Comparar com a anterior (<?= View::e(TabelaPreco::competenciaTexto($anterior['competencia'])) ?>)</a><?php endif; ?>
    </div>

    <div class="previa-grade">
        <div class="kpi"><span>Produtos com preço</span><strong><?= number_format((int) $t['produtos'], 0, ',', '.') ?></strong></div>
        <?php foreach ($semPreco as $c => $q): ?>
            <a class="kpi" href="<?= $base ?>/comercial/tabelas/<?= (int) $t['id'] ?>?<?= http_build_query(['sem' => $c]) ?>"><span>Sem preço <?= View::e($colunas[$c]) ?></span><strong><?= number_format($q, 0, ',', '.') ?></strong></a>
        <?php endforeach; ?>
    </div>

    <form class="filtros" method="get" action="<?= $base ?>/comercial/tabelas/<?= (int) $t['id'] ?>">
        <div class="campo largo"><label for="q">Buscar</label><input id="q" name="q" value="<?= View::e($filtros['q']) ?>" placeholder="Código UNO ou descrição"></div>
        <div class="campo"><label for="sem">Sem preço em</label><select id="sem" name="sem"><option value="">—</option><?php foreach ($colunas as $c => $r): ?><option value="<?= $c ?>"<?= $filtros['sem'] === (string) $c ? ' selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></div>
        <button type="submit" class="btn">Filtrar</button>
    </form>

    <?php if ($resultado['itens'] === []): ?>
        <p class="vazio-texto">Nenhum produto com esses filtros.</p>
    <?php else: ?>
        <div class="tabela-wrap"><table class="tabela">
            <thead><tr><th>Produto</th><th>Unidade</th><?php foreach ($colunas as $r): ?><th class="num"><?= $r ?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($resultado['itens'] as $i): ?>
                <tr>
                    <td><?= $i['produto_id'] ? '<a class="texto-mono" href="' . $base . '/comercial/produtos/' . (int) $i['produto_id'] . '">' . View::e($i['produto_codigo']) . '</a>' : '<span class="texto-mono">' . View::e($i['produto_codigo']) . '</span> <span class="etiqueta etiqueta-cobre">fora do cadastro</span>' ?>
                        <small><?= View::e(mb_strimwidth((string) $i['descricao'], 0, 90, '…')) ?></small></td>
                    <td><?= View::e($i['unidade'] ?? '—') ?></td>
                    <?php foreach (array_keys($colunas) as $c): ?><td class="num" title="<?= View::e($i['o' . $c] ?? 'sem preço') ?>"><?= TabelaPreco::preco($i['p' . $c]) ?></td><?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
    <?php $total = $resultado['total']; $urlBase = $base . '/comercial/tabelas/' . (int) $t['id']; require __DIR__ . '/../partes/paginacao.php'; ?>
    <p class="contagem">Preços com até 4 casas na tela; passe o mouse para ver o valor exato da planilha.</p>
</section>
