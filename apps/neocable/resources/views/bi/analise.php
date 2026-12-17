<?php
use Neo\Core\Formato;
use Neo\Core\Grafico;
use Neo\Core\View;
use Neo\Models\Indicadores;

$url = '/comercial/' . $base;
$acao = ($config['base_path'] ?? '') . $url;
$ocultos = ['dimensao' => $dimensao, 'ordem' => $ordem];
$basesUsadas = [$base];
require __DIR__ . '/../partes/bi-apoio.php';
$t = $totais;
$n = static fn ($x): string => number_format((int) $x, 0, ',', '.');
$doc = $base === 'vendas' ? 'Pedidos' : 'Notas';
$mesesGrafico = Grafico::meses($f['de'] !== '' ? $f['de'] : (array_key_first($mensal[$base]['atual']) ?? date('Y-m')) . '-01',
    $f['ate'] !== '' ? $f['ate'] : (array_key_last($mensal[$base]['atual']) ?? date('Y-m')) . '-01');
$linkHere = static fn (array $m): string => $linkBi($url, $m + ['dimensao' => $dimensao, 'ordem' => $ordem]);
?>
<section class="cartao">
    <?php require __DIR__ . '/../partes/bi-filtros.php'; ?>
    <div class="kpis kpis-bi">
        <div class="kpi"><span><?= $base === 'vendas' ? 'Total de vendas' : 'Total faturado' ?></span><strong class="kpi-valor"><?= $reais($t['atual']['valor']) ?></strong><?= $anterior ? $varHtml($t['atual']['valor'], $t['anterior']['valor']) : '' ?></div>
        <div class="kpi"><span><?= $doc ?></span><strong><?= $n($t['atual']['docs']) ?></strong><?= $anterior ? $varHtml((string) $t['atual']['docs'], (string) $t['anterior']['docs']) : '' ?></div>
        <div class="kpi"><span>Ticket médio</span><strong class="kpi-valor"><?= $reais($t['atual']['ticket']) ?></strong><?= $anterior ? $varHtml($t['atual']['ticket'], $t['anterior']['ticket']) : '' ?></div>
        <div class="kpi"><span>Volume em metros</span><strong class="kpi-valor"><?= $t['atual']['mt'] !== null ? Formato::valor($t['atual']['mt'], 0) . ' m' : '—' ?></strong><?= $anterior ? $varHtml($t['atual']['mt'], $t['anterior']['mt']) : '' ?></div>
        <div class="kpi"><span>Volume em quilos</span><strong class="kpi-valor"><?= $t['atual']['kg'] !== null ? Formato::valor($t['atual']['kg'], 0) . ' kg' : '—' ?></strong><?= $anterior ? $varHtml($t['atual']['kg'], $t['anterior']['kg']) : '' ?></div>
        <div class="kpi"><span>Clientes</span><strong><?= $n($t['atual']['clientes']) ?></strong><?= $anterior ? $varHtml((string) $t['atual']['clientes'], (string) $t['anterior']['clientes']) : '' ?></div>
    </div>
    <?php if ($t['atual']['sem_unidade'] > 0): ?><p class="sub"><?= $n($t['atual']['sem_unidade']) ?> item(ns) de produto fora do cadastro: entram no valor, mas não no volume (sem unidade).</p><?php endif; ?>
    <?php if ($base === 'faturamento' && !empty($coberturaNotas['de'])): ?>
        <p class="sub">Notas importadas: de <?= date('d/m/Y', strtotime($coberturaNotas['de'])) ?> a <?= date('d/m/Y', strtotime($coberturaNotas['ate'])) ?> (<?= $n($coberturaNotas['notas']) ?> notas).</p>
    <?php endif; ?>
</section>

<section class="cartao">
    <h2>Evolução mensal</h2>
    <?php
    $series = [['rotulo' => $base === 'vendas' ? 'Vendas' : 'Faturamento', 'classe' => $base === 'vendas' ? 'serie-1' : 'serie-2', 'valores' => array_map(static fn ($r) => $r['valor'], $mensal[$base]['atual'])]];

    if ($anterior) {
        $ant = [];

        foreach ($mensal[$base]['anterior'] as $mes => $r) {
            $ant[(new DateTimeImmutable($mes . '-01'))->modify('+1 year')->format('Y-m')] = $r['valor'];
        }

        $series[] = ['rotulo' => 'Mesmo mês do ano anterior', 'classe' => 'serie-ant', 'valores' => $ant, 'tracejada' => true];
    }

    echo Grafico::linhas($mesesGrafico, $series, 'Evolução mensal');
    ?>
</section>

<section class="cartao">
    <div class="linha-acoes" style="justify-content:space-between">
        <h2>Ranking por <?= mb_strtolower(Indicadores::DIMENSOES[$dimensao]) ?></h2>
        <div class="linha-acoes">
            <?php foreach (Indicadores::DIMENSOES as $d => $rot): ?><a class="btn btn-pequeno<?= $d === $dimensao ? ' btn-primario' : '' ?>" href="<?= View::e($linkBi($url, ['dimensao' => $d, 'ordem' => $ordem])) ?>"><?= $rot ?></a><?php endforeach; ?>
        </div>
    </div>
    <p class="sub">Ordenar por:
        <?php foreach (['valor' => 'valor', 'mt' => 'volume em metros', 'kg' => 'volume em quilos'] as $o => $rot): ?>
            <?= $o === $ordem ? '<strong>' . $rot . '</strong>' : '<a href="' . View::e($linkBi($url, ['dimensao' => $dimensao, 'ordem' => $o])) . '">' . $rot . '</a>' ?><?= $o !== 'kg' ? ' · ' : '' ?>
        <?php endforeach; ?>
        <?= $rankingAnterior !== null ? ' · variação contra o mesmo período do ano anterior' : '' ?></p>
    <div class="tabela-wrap"><table class="tabela">
        <thead><tr><th>#</th><th><?= Indicadores::DIMENSOES[$dimensao] ?></th><th class="num">Valor</th><th class="num">Part.</th><th class="num">Metros</th><th class="num">Quilos</th><th class="num"><?= $doc ?></th>
            <?php if ($rankingAnterior !== null): ?><th class="num">Ano anterior</th><th class="num">Variação</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($ranking as $i => $r): ?>
            <?php $ant = $rankingAnterior[(string) $r['chave']] ?? null; ?>
            <tr><td class="pos"><?= $i + 1 ?></td>
                <td><?= View::e((string) $r['nome']) ?>
                    <?php if ($dimensao === 'cliente'): ?><small><a href="<?= ($config['base_path'] ?? '') ?>/comercial/clientes/<?= (int) $r['chave'] ?>/consumo?base=<?= $base ?>">análise de consumo</a></small><?php endif; ?>
                    <?php if ($dimensao === 'grupo' && (string) $r['chave'] !== '0'): ?><small><a href="<?= ($config['base_path'] ?? '') ?>/comercial/grupos/<?= (int) $r['chave'] ?>/consumo?base=<?= $base ?>">consolidado do grupo</a></small><?php endif; ?></td>
                <td class="num"><?= $reais($r['valor']) ?></td><td class="num"><?= $r['participacao'] !== null ? Formato::valor($r['participacao']) . '%' : '—' ?></td>
                <td class="num"><?= $r['mt'] !== null ? Formato::valor($r['mt'], 0) : '—' ?></td><td class="num"><?= $r['kg'] !== null ? Formato::valor($r['kg'], 0) : '—' ?></td><td class="num"><?= $n($r['docs']) ?></td>
                <?php if ($rankingAnterior !== null): ?><td class="num"><?= $reais($ant['valor'] ?? null) ?></td><td class="num"><?= $ant ? $pctHtml(Indicadores::variacao($r['valor'], $ant['valor'])) : '<small>novo</small>' ?></td><?php endif; ?></tr>
        <?php endforeach; ?>
        <?php if ($ranking === []): ?><tr><td colspan="9" class="vazio-texto">Sem movimento no período.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <?php if (count($ranking) === 50): ?><p class="sub">Mostrando os 50 primeiros.</p><?php endif; ?>
</section>

<?php if ($pedidosFaturados !== null): ?>
    <?php $pr = $pedidosFaturados['resumo']; ?>
    <section class="cartao">
        <h2>Pedidos emitidos x faturados</h2>
        <p class="sub">Pedidos do período (que contam nos indicadores) comparados com o que já foi faturado deles: notas ligadas ao pedido, em qualquer data. Só conta o que está importado: pedido sem nota importada aparece como não faturado.</p>
        <div class="previa-grade">
            <div class="kpi"><span>Pedidos do período</span><strong class="kpi-valor"><?= $reais($pr['pedido']) ?></strong><small><?= $n($pr['pedidos']) ?> pedidos</small></div>
            <div class="kpi"><span>Já faturado</span><strong class="kpi-valor"><?= $reais($pr['faturado']) ?></strong><small><?= $pr['percentual'] !== null ? Formato::valor($pr['percentual']) . '% do pedido' : '' ?></small></div>
            <div class="kpi"><span>Saldo</span><strong class="kpi-valor"><?= $reais($pr['saldo']) ?></strong><small>pedido − faturado</small></div>
            <div class="kpi"><span>Situação</span><strong><?= $n($pr['completos']) ?></strong><small>faturados por completo · <?= $n($pr['parciais']) ?> parciais · <?= $n($pr['sem_nota']) ?> sem nota</small></div>
        </div>
        <div class="tabela-wrap"><table class="tabela">
            <thead><tr><th>Pedido</th><th>Cliente</th><th class="num">Pedido</th><th class="num">Faturado</th><th class="num">Saldo</th><th class="num">Notas</th></tr></thead>
            <tbody><?php foreach ($pedidosFaturados['pedidos'] as $p): ?>
                <tr><td class="texto-mono"><?= View::e($p['doc']) ?><small><?= date('d/m/Y', strtotime($p['data'])) ?></small></td><td><?= View::e($p['cliente_codigo']) ?><small><?= View::e(mb_strimwidth((string) $p['cliente_nome'], 0, 50, '…')) ?></small></td>
                    <td class="num"><?= $reais($p['pedido']) ?></td><td class="num"><?= $reais($p['faturado']) ?></td><td class="num"><?= $reais($p['saldo']) ?></td><td class="num"><?= $n($p['notas']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <p class="sub">Os 30 maiores saldos. Saldo negativo = faturado acima do pedido.</p>
    </section>
<?php endif; ?>
