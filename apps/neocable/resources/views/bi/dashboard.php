<?php
use Neo\Core\Formato;
use Neo\Core\Grafico;
use Neo\Core\View;
use Neo\Models\Indicadores;

$acao = ($config['base_path'] ?? '') . '/comercial/dashboard';
$ocultos = ['base' => $base];
require __DIR__ . '/../partes/bi-apoio.php';
$tv = $totais['vendas'];
$tf = $totais['faturamento'];
$n = static fn ($x): string => number_format((int) $x, 0, ',', '.');
$chavesMeses = array_keys($mensal['vendas']['atual'] + $mensal['faturamento']['atual']);
sort($chavesMeses);
$mesesGrafico = Grafico::meses($f['de'] !== '' ? $f['de'] : ($chavesMeses[0] ?? date('Y-m')) . '-01', $f['ate'] !== '' ? $f['ate'] : (end($chavesMeses) ?: date('Y-m')) . '-01');
$alinhar = static function (array $serie, string $deslocar): array {
    $saida = [];

    foreach ($serie as $mes => $r) {
        $saida[(new DateTimeImmutable($mes . '-01'))->modify($deslocar)->format('Y-m')] = $r['valor'];
    }

    return $saida;
};
$pf = $pedidosFaturados;
?>
<section class="cartao">
    <?php require __DIR__ . '/../partes/bi-filtros.php'; ?>
    <div class="kpis kpis-bi">
        <div class="kpi"><span>Total de vendas</span><strong class="kpi-valor"><?= $reais($tv['atual']['valor']) ?></strong><?= $anterior ? $varHtml($tv['atual']['valor'], $tv['anterior']['valor']) : '' ?></div>
        <div class="kpi"><span>Total faturado</span><strong class="kpi-valor"><?= $reais($tf['atual']['valor']) ?></strong><?= $anterior ? $varHtml($tf['atual']['valor'], $tf['anterior']['valor']) : '' ?></div>
        <div class="kpi"><span>Pedidos</span><strong><?= $n($tv['atual']['docs']) ?></strong><?= $anterior ? $varHtml((string) $tv['atual']['docs'], (string) $tv['anterior']['docs']) : '' ?></div>
        <div class="kpi"><span>Notas fiscais</span><strong><?= $n($tf['atual']['docs']) ?></strong><?= $anterior ? $varHtml((string) $tf['atual']['docs'], (string) $tf['anterior']['docs']) : '' ?></div>
        <div class="kpi"><span>Ticket médio</span><strong class="kpi-valor"><?= $reais($tv['atual']['ticket']) ?></strong><small>por pedido · por nota: <?= $reais($tf['atual']['ticket']) ?></small></div>
        <div class="kpi"><span>Volume vendido</span><strong class="kpi-valor kpi-volume"><?= $volume($tv['atual']['mt'], $tv['atual']['kg']) ?></strong>
            <small>metros e quilos, sem somar<?= $tv['atual']['sem_unidade'] > 0 ? ' · ' . $n($tv['atual']['sem_unidade']) . ' item(ns) sem unidade' : '' ?></small></div>
        <div class="kpi"><span>Volume faturado</span><strong class="kpi-valor kpi-volume"><?= $volume($tf['atual']['mt'], $tf['atual']['kg']) ?></strong><small>metros e quilos</small></div>
        <a class="kpi" href="<?= View::e($linkBi('/comercial/faturamento')) ?>"><span>Pedidos x faturados</span><strong class="kpi-valor"><?= $pf['percentual'] !== null ? Formato::valor($pf['percentual']) . '%' : '—' ?></strong>
            <small>dos pedidos do período já faturado · saldo <?= $reais($pf['saldo']) ?></small></a>
    </div>
    <?php if (!empty($coberturaNotas['de'])): ?>
        <p class="sub">Notas importadas: faturamento de <?= date('d/m/Y', strtotime($coberturaNotas['de'])) ?> a <?= date('d/m/Y', strtotime($coberturaNotas['ate'])) ?>. Fora dessas datas o faturamento aparece zerado porque não há notas importadas.</p>
    <?php endif; ?>
</section>

<section class="cartao">
    <h2>Evolução mensal</h2>
    <?php
    $series = [
        ['rotulo' => 'Vendas', 'classe' => 'serie-1', 'valores' => array_map(static fn ($r) => $r['valor'], $mensal['vendas']['atual'])],
        ['rotulo' => 'Faturamento', 'classe' => 'serie-2', 'valores' => array_map(static fn ($r) => $r['valor'], $mensal['faturamento']['atual'])],
    ];

    if ($anterior) {
        $series[] = ['rotulo' => 'Vendas no ano anterior', 'classe' => 'serie-ant', 'valores' => $alinhar($mensal['vendas']['anterior'], '+1 year'), 'tracejada' => true];
    }

    echo Grafico::linhas($mesesGrafico, $series, 'Vendas e faturamento por mês');
    ?>
</section>

<section class="cartao">
    <div class="linha-acoes" style="justify-content:space-between">
        <h2><?= $base === 'vendas' ? 'Vendas' : 'Faturamento' ?> por estado e região</h2>
        <div class="linha-acoes"><?php foreach (Indicadores::BASES as $b => $rot): ?><a class="btn btn-pequeno<?= $b === $base ? ' btn-primario' : '' ?>" href="<?= View::e($linkBi('/comercial/dashboard', ['base' => $b])) ?>"><?= $rot ?></a><?php endforeach; ?></div>
    </div>
    <div class="duas-colunas mapa-colunas">
        <div><?= Grafico::mapa($estados, static fn (string $uf): string => $linkBi('/comercial/dashboard', ['uf' => $uf, 'base' => $base]), $base === 'vendas' ? 'vendas' : 'faturamento') ?>
            <?php if ($f['uf'] !== ''): ?><p class="sub">Filtrando <?= View::e($f['uf']) ?>: os rankings abaixo mostram os clientes e produtos do estado. <a href="<?= View::e($linkBi('/comercial/dashboard', ['uf' => '', 'base' => $base])) ?>">Ver todos os estados</a></p><?php endif; ?></div>
        <div>
            <div class="tabela-wrap"><table class="tabela">
                <thead><tr><th>Região</th><th class="num">Valor</th><th class="num">Part.</th></tr></thead>
                <tbody><?php foreach ($regioes as $r): ?><tr><td><a href="<?= View::e($linkBi('/comercial/dashboard', ['regiao' => $r['chave'], 'base' => $base])) ?>"><?= View::e($r['nome']) ?></a></td><td class="num"><?= $reais($r['valor']) ?></td><td class="num"><?= $r['participacao'] !== null ? Formato::valor($r['participacao']) . '%' : '—' ?></td></tr><?php endforeach; ?>
                <?php if ($regioes === []): ?><tr><td colspan="3" class="vazio-texto">Sem movimento.</td></tr><?php endif; ?></tbody>
            </table></div>
            <div class="tabela-wrap" style="margin-top:1rem;max-height:360px;overflow:auto"><table class="tabela">
                <thead><tr><th>Estado</th><th class="num">Valor</th><th class="num">Volume</th><th class="num">Part.</th></tr></thead>
                <tbody><?php foreach ($estados as $r): ?><tr><td><a href="<?= View::e($linkBi('/comercial/dashboard', ['uf' => $r['chave'], 'base' => $base])) ?>"><?= View::e($r['nome']) ?></a></td><td class="num"><?= $reais($r['valor']) ?></td><td class="num"><?= $volume($r['mt'], $r['kg']) ?></td><td class="num"><?= $r['participacao'] !== null ? Formato::valor($r['participacao']) . '%' : '—' ?></td></tr><?php endforeach; ?></tbody>
            </table></div>
        </div>
    </div>
</section>

<section class="cartao">
    <h2>Principais (<?= $base === 'vendas' ? 'vendas' : 'faturamento' ?>)</h2>
    <div class="grade-rankings">
        <?php foreach (['cliente' => ['Clientes', 'cliente'], 'grupo' => ['Grupos econômicos', 'grupo'], 'produto' => ['Produtos', 'produto'], 'familia' => ['Famílias de cabos', 'familia']] as $dim => [$titulo, $filtro]): ?>
            <div>
                <h3><?= $titulo ?></h3>
                <table class="tabela tabela-ranking"><tbody>
                    <?php foreach ($rankings[$dim] as $i => $r): ?>
                        <?php $alvo = match ($dim) { 'cliente' => explode(' · ', (string) $r['nome'])[0], 'grupo' => (string) $r['chave'] === '0' ? 'sem' : (string) $r['chave'], 'familia' => (string) $r['chave'] === '0' ? '' : (string) $r['chave'], default => (string) $r['chave'] }; ?>
                        <tr><td class="pos"><?= $i + 1 ?></td>
                            <td><?= $alvo !== '' ? '<a href="' . View::e($linkBi('/comercial/dashboard', [$filtro => $alvo, 'base' => $base])) . '">' . View::e(mb_strimwidth((string) $r['nome'], 0, 46, '…')) . '</a>' : View::e((string) $r['nome']) ?>
                                <div class="barra" style="--p:<?= min(100, (float) ($r['participacao'] ?? 0)) ?>%"></div></td>
                            <td class="num"><?= $reais($r['valor']) ?><small><?= $r['participacao'] !== null ? Formato::valor($r['participacao']) . '%' : '' ?></small></td></tr>
                    <?php endforeach; ?>
                    <?php if ($rankings[$dim] === []): ?><tr><td class="vazio-texto">Sem movimento.</td></tr><?php endif; ?>
                </tbody></table>
            </div>
        <?php endforeach; ?>
    </div>
</section>
