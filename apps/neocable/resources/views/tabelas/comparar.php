<?php
use Neo\Core\Formato;
use Neo\Core\View;
use Neo\Models\TabelaPreco;

$base = $config['base_path'] ?? '';
$rotulo = static fn (array $t): string => TabelaPreco::competenciaTexto($t['competencia']) . ' · v' . $t['versao'] . ' · ' . Formato::dataHora($t['concluida_em'] ?? $t['created_at']);
$n = static fn (int $v): string => number_format($v, 0, ',', '.');
$sobem = count(array_filter($diff['alterados'], static fn ($a) => (float) $a['variacao'] > 0));
?>
<p><a href="<?= $base ?>/comercial/tabelas">‹ Tabelas de preços</a></p>

<section class="cartao">
    <h2>Comparar tabelas</h2>
    <form class="filtros" method="get" action="<?= $base ?>/comercial/tabelas/comparar">
        <div class="campo largo"><label for="de">De (anterior)</label><select id="de" name="de"><?php foreach ($todas as $t): ?><option value="<?= (int) $t['id'] ?>"<?= $t['id'] === $de['id'] ? ' selected' : '' ?>><?= View::e($rotulo($t)) ?></option><?php endforeach; ?></select></div>
        <div class="campo largo"><label for="para">Para</label><select id="para" name="para"><?php foreach ($todas as $t): ?><option value="<?= (int) $t['id'] ?>"<?= $t['id'] === $para['id'] ? ' selected' : '' ?>><?= View::e($rotulo($t)) ?></option><?php endforeach; ?></select></div>
        <button type="submit" class="btn">Comparar</button>
    </form>

    <div class="previa-grade">
        <div class="kpi"><span>Preços alterados</span><strong><?= $n(count($diff['alterados'])) ?></strong><small><?= $n($sobem) ?> subiram · <?= $n(count($diff['alterados']) - $sobem) ?> caíram</small></div>
        <div class="kpi"><span>Produtos novos</span><strong><?= $n(count($diff['novos'])) ?></strong></div>
        <div class="kpi"><span>Produtos removidos</span><strong><?= $n(count($diff['removidos'])) ?></strong></div>
        <div class="kpi"><span>Passaram a ter preço</span><strong><?= $n(count($diff['ganhou_coluna'])) ?></strong><small>produto + coluna</small></div>
        <div class="kpi"><span>Deixaram de ter preço</span><strong><?= $n(count($diff['perdeu_coluna'])) ?></strong><small>produto + coluna</small></div>
    </div>

    <details class="bloco" open><summary>Preços alterados (<?= $n(count($diff['alterados'])) ?>), maior variação primeiro</summary>
        <?php if ($diff['alterados'] === []): ?><p class="vazio-texto">Nenhum preço mudou.</p><?php else: ?>
        <div class="tabela-wrap"><table class="tabela">
            <thead><tr><th>Produto</th><th>Coluna</th><th class="num">De</th><th class="num">Para</th><th class="num">Diferença</th></tr></thead>
            <tbody><?php foreach (array_slice($diff['alterados'], 0, 1000) as $a): ?>
                <tr><td class="texto-mono"><?= View::e($a['produto_codigo']) ?><small><?= View::e(mb_strimwidth((string) $a['descricao'], 0, 80, '…')) ?></small></td>
                    <td><?= View::e(TabelaPreco::COLUNAS[$a['coluna']]) ?></td>
                    <td class="num" title="<?= View::e($a['de']) ?>"><?= TabelaPreco::preco($a['de']) ?></td>
                    <td class="num" title="<?= View::e($a['para']) ?>"><?= TabelaPreco::preco($a['para']) ?></td>
                    <td class="num <?= (float) $a['variacao'] > 0 ? 'variacao-sobe' : 'variacao-desce' ?>"><?= ((float) $a['variacao'] > 0 ? '+' : '') . View::e(Formato::numero($a['variacao'])) ?>%</td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php if (count($diff['alterados']) > 1000): ?><p class="sub">Mostrando 1.000 de <?= $n(count($diff['alterados'])) ?>.</p><?php endif; ?>
        <?php endif; ?>
    </details>
    <?php foreach (['novos' => 'Produtos novos (estão em "Para" e não em "De")', 'removidos' => 'Produtos removidos (estavam em "De" e não estão em "Para")'] as $k => $titulo): ?>
        <details class="bloco"><summary><?= $titulo ?> (<?= $n(count($diff[$k])) ?>)</summary>
            <?php if ($diff[$k] === []): ?><p class="vazio-texto">Nenhum.</p><?php else: ?>
            <div class="secoes"><?php foreach (array_slice($diff[$k], 0, 1000) as $p): ?><span class="etiqueta" title="<?= View::e((string) $p['descricao']) ?>"><?= View::e($p['produto_codigo']) ?></span><?php endforeach; ?></div><?php endif; ?></details>
    <?php endforeach; ?>
    <?php foreach (['ganhou_coluna' => 'Passaram a ter preço numa coluna', 'perdeu_coluna' => 'Deixaram de ter preço numa coluna'] as $k => $titulo): ?>
        <details class="bloco"><summary><?= $titulo ?> (<?= $n(count($diff[$k])) ?>)</summary>
            <?php if ($diff[$k] === []): ?><p class="vazio-texto">Nenhum.</p><?php else: ?>
            <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Produto</th><th>Coluna</th><th class="num">Preço</th></tr></thead><tbody>
                <?php foreach (array_slice($diff[$k], 0, 1000) as $p): ?><tr><td class="texto-mono"><?= View::e($p['produto_codigo']) ?></td><td><?= View::e(TabelaPreco::COLUNAS[$p['coluna']]) ?></td><td class="num" title="<?= View::e($p['preco']) ?>"><?= TabelaPreco::preco($p['preco']) ?></td></tr><?php endforeach; ?>
            </tbody></table></div><?php endif; ?></details>
    <?php endforeach; ?>
</section>
