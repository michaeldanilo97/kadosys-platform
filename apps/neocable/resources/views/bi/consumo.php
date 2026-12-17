<?php
use Neo\Core\Formato;
use Neo\Core\Grafico;
use Neo\Core\View;
use Neo\Models\Indicadores;

$b = $config['base_path'] ?? '';
$aqui = isset($cliente) ? '/comercial/clientes/' . (int) $cliente['id'] . '/consumo' : '/comercial/grupos/' . (int) $grupo['id'] . '/consumo';
$params = ['base' => $base, 'referencia' => $referencia, 'periodo' => $periodo, 'familia' => $familiaFiltro];
$link = static fn (array $m): string => $b . $aqui . '?' . http_build_query(array_filter($m + $params, static fn ($v) => $v !== ''));
$p = $periodos[$periodo];
$c = $comparativo;
$tA = $c['total']['atual'];
$tB = $c['total']['anterior'];
$dt = static fn (string $d): string => date('d/m/Y', strtotime($d));
$pct = static function (?string $v): string {
    if ($v === null) {
        return '<small>sem base anterior</small>';
    }

    $classe = str_starts_with($v, '-') ? 'pct-abaixo' : ((float) $v > 0 ? 'pct-acima' : '');

    return '<span class="' . $classe . '">' . ((float) $v > 0 ? '+' : '') . Formato::valor($v) . '%</span>';
};
$un = static fn (string $u): string => $u === 'MT' ? 'm' : ($u === 'KG' ? 'kg' : 'sem unidade');
$quedas = array_values(array_filter($c['familias'], static fn ($l) => str_starts_with((string) $l['dif'], '-')));
$serie = $mensal[$base]['atual'];
?>
<p><a href="<?= $b ?><?= isset($cliente) ? '/comercial/clientes/' . (int) $cliente['id'] : '/comercial/grupos/' . (int) $grupo['id'] ?>">‹ <?= View::e($nome) ?></a></p>

<section class="cartao">
    <h2>Consumo · <?= View::e($nome) ?></h2>
    <form class="filtros" method="get" action="<?= $b . $aqui ?>">
        <div class="campo"><label for="base">Base</label><select id="base" name="base"><?php foreach (Indicadores::BASES as $k => $r): ?><option value="<?= $k ?>"<?= $k === $base ? ' selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></div>
        <div class="campo largo"><label for="periodo">Comparação</label><select id="periodo" name="periodo"><?php foreach ($periodos as $k => $pp): ?><option value="<?= $k ?>"<?= $k === $periodo ? ' selected' : '' ?>><?= View::e($pp['titulo']) ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="referencia">Data de referência</label><input type="date" id="referencia" name="referencia" value="<?= View::e($referencia) ?>"></div>
        <div class="campo"><label for="familia">Família</label><select id="familia" name="familia"><option value="">Todas</option>
            <?php foreach ($familias as $famOpc): ?><option value="<?= (int) $famOpc['id'] ?>"<?= $familiaFiltro === (string) $famOpc['id'] ? ' selected' : '' ?>><?= View::e(\Neo\Models\Familia::nome($famOpc)) ?></option><?php endforeach; ?></select></div>
        <button type="submit" class="btn btn-primario">Aplicar</button>
    </form>
    <p class="sub">Período atual: <strong><?= $dt($p['atual'][0]) ?> a <?= $dt($p['atual'][1]) ?></strong> · base de comparação: <strong><?= $dt($p['anterior'][0]) ?> a <?= $dt($p['anterior'][1]) ?></strong>. Valores sem IPI; volume comparado só na mesma unidade (metros com metros, quilos com quilos).</p>
    <?php if (!$temRegra): ?><div class="alerta alerta-info">Nenhuma <?= $base === 'vendas' ? 'situação de pedido' : 'NOP' ?> está marcada para contar nos indicadores: os números aparecem zerados.</div><?php endif; ?>

    <div class="kpis kpis-bi">
        <div class="kpi"><span>Valor no período</span><strong class="kpi-valor">R$ <?= Formato::valor($tA['valor'] ?? '0') ?></strong><small>antes: R$ <?= Formato::valor($tB['valor'] ?? '0') ?> · <?= $pct(Indicadores::variacao($tA['valor'] ?? '0', $tB['valor'])) ?></small></div>
        <div class="kpi"><span>Metros</span><strong class="kpi-valor"><?= Formato::valor($tA['mt'] ?? '0', 0) ?> m</strong><small>antes: <?= Formato::valor($tB['mt'] ?? '0', 0) ?> m · <?= $pct(Indicadores::variacao($tA['mt'] ?? '0', $tB['mt'])) ?></small></div>
        <div class="kpi"><span>Quilos</span><strong class="kpi-valor"><?= Formato::valor($tA['kg'] ?? '0', 0) ?> kg</strong><small>antes: <?= Formato::valor($tB['kg'] ?? '0', 0) ?> kg · <?= $pct(Indicadores::variacao($tA['kg'] ?? '0', $tB['kg'])) ?></small></div>
        <div class="kpi"><span>Participação no total</span><strong class="kpi-valor"><?= $participacao !== null ? Formato::valor($participacao) . '%' : '—' ?></strong><small>do valor de todos os clientes no período atual</small></div>
    </div>

    <?php if ($quedas !== []): ?>
        <h3>Quedas de volume por família</h3>
        <ul class="resumo-quedas">
            <?php foreach (array_slice($quedas, 0, 5) as $q): ?>
                <li><strong><?= View::e($q['nome']) ?></strong>: <?= Formato::valor($q['anterior'] ?? '0', 0) ?> → <?= Formato::valor($q['atual'] ?? '0', 0) ?> <?= $un($q['unidade']) ?>
                    (<?= Formato::valor($q['dif'], 0) ?> <?= $un($q['unidade']) ?><?= $q['pct'] !== null ? ', ' . $pct($q['pct']) : '' ?>)</li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?php foreach (['familias' => 'Por família', 'produtos' => 'Por produto'] as $nivel => $titulo): ?>
    <section class="cartao">
        <h2><?= $titulo ?></h2>
        <p class="sub">Da maior queda de volume para o maior crescimento.</p>
        <div class="tabela-wrap"<?= $nivel === 'produtos' ? ' style="max-height:520px;overflow:auto"' : '' ?>><table class="tabela">
            <thead><tr><th><?= $nivel === 'familias' ? 'Família' : 'Produto' ?></th><th>Un.</th><th class="num">Volume anterior</th><th class="num">Volume atual</th><th class="num">Diferença</th><th class="num">%</th><th class="num">Valor anterior</th><th class="num">Valor atual</th></tr></thead>
            <tbody>
            <?php foreach ($c[$nivel] as $l): ?>
                <tr><td<?= $nivel === 'produtos' ? ' class="texto-mono"' : '' ?>><?= $nivel === 'familias' && $l['chave'] !== '0' ? '<a href="' . View::e($link(['familia' => $l['chave']])) . '">' . View::e($l['nome']) . '</a>' : View::e($l['nome']) ?><?= $l['descricao'] !== null ? '<small>' . View::e(mb_strimwidth($l['descricao'], 0, 60, '…')) . '</small>' : '' ?></td>
                    <td><?= $un($l['unidade']) ?></td>
                    <td class="num"><?= $l['anterior'] !== null ? Formato::valor($l['anterior'], 0) : '—' ?></td><td class="num"><?= $l['atual'] !== null ? Formato::valor($l['atual'], 0) : '—' ?></td>
                    <td class="num"><?= Formato::valor($l['dif'], 0) ?></td><td class="num"><?= $l['anterior'] === null ? '<small>novo</small>' : $pct($l['pct']) ?></td>
                    <td class="num">R$ <?= Formato::valor($l['valor_anterior'] ?? '0') ?></td><td class="num">R$ <?= Formato::valor($l['valor_atual'] ?? '0') ?></td></tr>
            <?php endforeach; ?>
            <?php if ($c[$nivel] === []): ?><tr><td colspan="8" class="vazio-texto">Sem movimento nos dois períodos.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>
<?php endforeach; ?>

<?php if ($clientesDoGrupo !== null): ?>
    <section class="cartao">
        <h2>Por distribuidora do grupo</h2>
        <div class="tabela-wrap"><table class="tabela">
            <thead><tr><th>Cliente</th><th class="num">Valor anterior</th><th class="num">Valor atual</th><th class="num">Variação</th><th class="num">Metros atual</th><th class="num">Quilos atual</th></tr></thead>
            <tbody><?php foreach ($clientesDoGrupo as $l): ?>
                <tr><td><a href="<?= $b ?>/comercial/clientes/<?= (int) $l['chave'] ?>/consumo?<?= http_build_query(['base' => $base, 'periodo' => $periodo, 'referencia' => $referencia]) ?>"><?= View::e((string) $l['nome']) ?></a></td>
                    <td class="num">R$ <?= Formato::valor($l['anterior']['valor'] ?? '0') ?></td><td class="num">R$ <?= Formato::valor($l['atual']['valor'] ?? '0') ?></td>
                    <td class="num"><?= $l['anterior'] === null ? '<small>novo</small>' : $pct($l['variacao']) ?></td>
                    <td class="num"><?= Formato::valor($l['atual']['mt'] ?? null, 0) ?></td><td class="num"><?= Formato::valor($l['atual']['kg'] ?? null, 0) ?></td></tr>
            <?php endforeach; ?>
            <?php if ($clientesDoGrupo === []): ?><tr><td colspan="6" class="vazio-texto">Sem movimento.</td></tr><?php endif; ?></tbody>
        </table></div>
        <p class="sub">Cada documento entra no grupo vigente na data dele.</p>
    </section>
<?php endif; ?>

<section class="cartao">
    <h2>Evolução mensal (24 meses)</h2>
    <?= Grafico::linhas(Grafico::meses((new DateTimeImmutable($referencia))->modify('first day of this month -23 months')->format('Y-m-d'), $referencia),
        [['rotulo' => $base === 'vendas' ? 'Vendas' : 'Faturamento', 'classe' => $base === 'vendas' ? 'serie-1' : 'serie-2', 'valores' => array_map(static fn ($r) => $r['valor'], $serie)]], 'Evolução mensal') ?>
    <?php if (isset($cliente)): ?>
        <p class="sub">Preços praticados deste cliente: <a href="<?= $b ?>/comercial/precos?<?= http_build_query(['q' => $cliente['codigo_uno'], 'situacao' => 'todas']) ?>">Análise de preços</a>.</p>
    <?php endif; ?>
</section>
