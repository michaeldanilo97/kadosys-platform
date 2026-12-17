<?php
use Neo\Core\Formato;
use Neo\Core\View;
use Neo\Models\Familia;
use Neo\Models\Indicadores;
use Neo\Models\Inteligencia;
use Neo\Models\ResumoGerencial as R;

$b = $config['base_path'] ?? '';
$p = $periodos[$periodo];
$dt = static fn (string $d): string => date('d/m/Y', strtotime($d));
$n = static fn ($x): string => number_format((int) $x, 0, ',', '.');
$un = static fn (?string $u): string => R::unidade($u);
$pct = static function (?string $v): string {
    if ($v === null) {
        return '—';
    }

    $classe = str_starts_with($v, '-') ? 'pct-abaixo' : ((float) $v > 0 ? 'pct-acima' : '');

    return '<span class="' . $classe . '">' . ((float) $v > 0 ? '+' : '') . Formato::valor($v) . '%</span>';
};
$podeConsumo = $usuario->pode('comercial.vendas');
$linkConsumo = static function (array $l) use ($agrupar, $base, $periodo, $referencia, $b, $podeConsumo): ?string {
    if (!$podeConsumo || $agrupar === 'total') {
        return null;
    }

    $q = ['base' => $base, 'periodo' => $periodo, 'referencia' => $referencia] + ((string) $l['familia'] !== '0' ? ['familia' => (string) $l['familia']] : []);

    return $b . '/comercial/' . ($agrupar === 'grupo' ? 'grupos' : 'clientes') . '/' . (int) $l['alvo'] . '/consumo?' . http_build_query($q);
};
$criterio = 'variação a partir de ' . Formato::valor($cfg['variacao_minima']) . '% e pelo menos R$ ' . Formato::valor($cfg['valor_minimo']) . ' no período de comparação';
$baseNome = $base === 'faturamento' ? 'faturamento (notas, pela data de faturamento)' : 'vendas (pedidos, pela data de abertura)';
$quem = $agrupar === 'grupo' ? 'Grupo econômico' : 'Cliente';
$mostra = static fn (array $r): string => $r['total'] > count($r['linhas']) ? ' · mostrando ' . count($r['linhas']) . ' de ' . $r['total'] : '';

// --- resumo: os principais de cada tema, em texto
$resumo = [];
foreach (array_slice($quedas['linhas'], 0, 3) as $l) { $resumo[] = ['queda', R::queda($agrupar, $l)]; }
foreach (array_slice($crescimentos['linhas'], 0, 2) as $l) { $resumo[] = ['crescimento', R::crescimento($agrupar, $l)]; }
foreach (array_slice($novos['linhas'], 0, 1) as $l) { $resumo[] = ['crescimento', R::novo($agrupar, $l)]; }
foreach (array_slice($familiasQueda['linhas'], 0, 2) as $l) { $resumo[] = ['queda', R::familia($l, true)]; }
foreach (array_slice($estados['linhas'], 0, 2) as $l) { $resumo[] = ['queda', R::estado($l, $base)]; }
foreach (array_slice($participacao['linhas'], 0, 2) as $l) { $resumo[] = ['crescimento', R::participacao($l)]; }
foreach (array_slice($precos['linhas'], 0, 2) as $l) { $resumo[] = ['preco', R::preco($l)]; }
$resumo[] = ['pedido', R::pedidosFaturados($pedidosFaturados)];
$rotuloTipo = ['queda' => 'Queda', 'crescimento' => 'Crescimento', 'preco' => 'Preço', 'pedido' => 'Pedidos x notas'];
?>
<section class="cartao">
    <h2>Inteligência Comercial</h2>
    <form class="filtros" method="get" action="<?= $b ?>/comercial/inteligencia">
        <div class="campo"><label for="base">Base</label><select id="base" name="base"><?php foreach (Indicadores::BASES as $k => $r): ?><option value="<?= $k ?>"<?= $k === $base ? ' selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></div>
        <div class="campo largo"><label for="periodo">Comparação</label><select id="periodo" name="periodo"><?php foreach ($periodos as $k => $pp): ?><option value="<?= $k ?>"<?= $k === $periodo ? ' selected' : '' ?>><?= View::e($pp['titulo']) ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="referencia">Data de referência</label><input type="date" id="referencia" name="referencia" value="<?= View::e($referencia) ?>"></div>
        <div class="campo"><label for="agrupar">Analisar por</label><select id="agrupar" name="agrupar"><?php foreach (Inteligencia::AGRUPAR as $k => $r): ?><option value="<?= $k ?>"<?= $k === $agrupar ? ' selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="grupo">Grupo econômico</label><select id="grupo" name="grupo"><option value="">Todos</option><option value="sem"<?= ($filtro['grupo'] ?? '') === 'sem' ? ' selected' : '' ?>>Sem grupo</option>
            <?php foreach ($grupos as $g): ?><option value="<?= (int) $g['id'] ?>"<?= ($filtro['grupo'] ?? '') === (string) $g['id'] ? ' selected' : '' ?>><?= View::e($g['nome']) ?></option><?php endforeach; ?></select></div>
        <div class="campo" style="min-width:80px"><label for="uf">UF</label><input id="uf" name="uf" value="<?= View::e($filtro['uf'] ?? '') ?>" maxlength="2" style="text-transform:uppercase"></div>
        <div class="campo"><label for="familia">Família</label><select id="familia" name="familia"><option value="">Todas</option>
            <?php foreach ($familias as $famOpc): ?><option value="<?= (int) $famOpc['id'] ?>"<?= ($filtro['familia'] ?? '') === (string) $famOpc['id'] ? ' selected' : '' ?>><?= View::e(Familia::nome($famOpc)) ?></option><?php endforeach; ?></select></div>
        <button type="submit" class="btn btn-primario">Aplicar</button>
    </form>
    <p class="sub">Período atual: <strong><?= $dt($p['atual'][0]) ?> a <?= $dt($p['atual'][1]) ?></strong> · período de comparação: <strong><?= $dt($p['anterior'][0]) ?> a <?= $dt($p['anterior'][1]) ?></strong> · base: <strong><?= $baseNome ?></strong>.
        Valores sem IPI; volume comparado só na mesma unidade (metros com metros, quilos com quilos). Tudo calculado na hora com os registros importados.</p>
    <p class="sub">Critérios: <?= $criterio ?>; preço médio a partir de <?= Formato::valor($cfg['variacao_preco']) ?>% de variação.
        <?php if ($gestor): ?><a href="<?= $b ?>/comercial/inteligencia/criterios">Alterar critérios</a><?php endif; ?></p>
    <?php if (!$temRegra[$base]): ?><div class="alerta alerta-info">Nenhuma <?= $base === 'vendas' ? 'situação de pedido' : 'NOP' ?> está marcada para contar nos indicadores: não há o que comparar até o gestor marcar em Regras dos indicadores.</div><?php endif; ?>
    <?php if ($base === 'faturamento' && !empty($coberturaNotas['de'])): ?><div class="alerta alerta-info">Notas importadas só de <?= $dt($coberturaNotas['de']) ?> a <?= $dt($coberturaNotas['ate']) ?>: períodos fora disso aparecem sem faturamento.</div><?php endif; ?>

    <h3>Indicadores de atenção</h3>
    <div class="kpis kpis-bi">
        <div class="kpi"><span>Quedas de consumo</span><strong><?= $n($quedas['total']) ?></strong><small><?= $quem === 'Cliente' ? 'cliente' : 'grupo' ?> × família</small></div>
        <div class="kpi"><span>Crescimentos</span><strong><?= $n($crescimentos['total']) ?></strong><small>+ <?= $n($novos['total']) ?> passaram a comprar a família</small></div>
        <div class="kpi"><span>Famílias em retração</span><strong><?= $n($familiasQueda['total']) ?></strong><small><?= $n($familiasCrescimento['total']) ?> em crescimento</small></div>
        <div class="kpi"><span>Estados com redução</span><strong><?= $n($estados['total']) ?></strong><small>no valor <?= $base === 'faturamento' ? 'faturado' : 'vendido' ?></small></div>
        <div class="kpi"><span>Alterações de preço médio</span><strong><?= $n($precos['total']) ?></strong><small>produtos</small></div>
        <div class="kpi"><span>Pedidos sem nota</span><strong><?= $n($pedidosFaturados['sem_nota'] ?? 0) ?></strong><small>dos <?= $n($pedidosFaturados['pedidos'] ?? 0) ?> do período atual</small></div>
    </div>
</section>

<section class="cartao">
    <h2>Resumo gerencial</h2>
    <p class="sub"><?= $dt($p['atual'][0]) ?> a <?= $dt($p['atual'][1]) ?> comparado a <?= $dt($p['anterior'][0]) ?> a <?= $dt($p['anterior'][1]) ?>, em <?= $baseNome ?>. Os textos descrevem só o que os números mostram; não indicam causas.</p>
    <ul class="resumo-gerencial">
        <?php foreach ($resumo as [$tipo, $frase]): ?><li><span class="etiqueta tipo-<?= $tipo ?>"><?= $rotuloTipo[$tipo] ?></span> <?= View::e($frase) ?></li><?php endforeach; ?>
    </ul>
    <?php if (count($resumo) === 1): ?><p class="vazio-texto">Nenhuma variação atende aos critérios neste período.</p><?php endif; ?>
</section>

<?php
$tabelaConsumo = static function (string $titulo, string $sub, array $r, bool $comAlvo, string $vazio) use ($quem, $un, $pct, $linkConsumo, $mostra): void { ?>
    <section class="cartao">
        <h2><?= $titulo ?></h2>
        <p class="sub"><?= $sub . $mostra($r) ?></p>
        <div class="tabela-wrap"><table class="tabela">
            <thead><tr><?php if ($comAlvo): ?><th style="min-width:220px"><?= $quem ?></th><?php endif; ?><th style="min-width:200px">Família · principais produtos</th><th class="num">Volume anterior</th><th class="num">Volume atual</th><th class="num">%</th><th class="num">Valor anterior</th><th class="num">Valor atual</th></tr></thead>
            <tbody>
            <?php foreach ($r['linhas'] as $l): $lk = $comAlvo ? $linkConsumo($l) : null; $u = ' ' . $un($l['unidade']); ?>
                <tr><?php if ($comAlvo): ?><td><?= $lk ? '<a href="' . View::e($lk) . '">' . View::e($l['nome'] ?? '#' . $l['alvo']) . '</a>' : View::e($l['nome'] ?? '#' . $l['alvo']) ?></td><?php endif; ?>
                    <td><?= View::e($l['familia_nome']) ?><?php if ($l['produtos'] !== []): ?><small class="texto-mono"><?= View::e(implode(' · ', array_map(static fn ($x) => $x['produto'] . ' ' . ((float) $x['dif'] > 0 ? '+' : '') . Formato::valor($x['dif'], 0), $l['produtos']))) ?></small><?php endif; ?></td>
                    <td class="num"><?= Formato::valor($l['anterior'], 0) . $u ?></td><td class="num"><?= Formato::valor($l['atual'], 0) . $u ?></td>
                    <td class="num"><?= $l['pct'] === null ? '<small>novo</small>' : $pct($l['pct']) ?></td>
                    <td class="num">R$ <?= Formato::valor($l['valor_anterior']) ?></td><td class="num">R$ <?= Formato::valor($l['valor_atual']) ?></td></tr>
            <?php endforeach; ?>
            <?php if ($r['linhas'] === []): ?><tr><td colspan="<?= $comAlvo ? 7 : 6 ?>" class="vazio-texto"><?= $vazio ?></td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>
<?php };

$tabelaConsumo('Maiores quedas de consumo', $quem . ' × família, da maior queda percentual. Critério: ' . $criterio . '.', $quedas, true, 'Nenhuma queda atende aos critérios.');
$tabelaConsumo('Crescimentos expressivos', $quem . ' × família, do maior crescimento percentual. Critério: ' . $criterio . '.', $crescimentos, true, 'Nenhum crescimento atende aos critérios.');
$tabelaConsumo('Passaram a comprar a família', 'Sem volume da família no período de comparação e pelo menos R$ ' . Formato::valor($cfg['valor_minimo']) . ' no período atual.', $novos, true, 'Nenhum caso no período.');
$tabelaConsumo('Famílias com retração', 'Volume total de cada família (todos os clientes do filtro). Critério: ' . $criterio . '.', $familiasQueda, false, 'Nenhuma família em retração pelos critérios.');
$tabelaConsumo('Famílias em crescimento', 'Volume total de cada família. Critério: ' . $criterio . '.', $familiasCrescimento, false, 'Nenhuma família em crescimento pelos critérios.');
?>

<section class="cartao">
    <h2>Estados com redução</h2>
    <p class="sub">Valor sem IPI pela UF do cliente<?= $base === 'faturamento' ? ' (Estado da nota)' : '' ?>. Critério: <?= $criterio . $mostra($estados) ?>.</p>
    <div class="tabela-wrap"><table class="tabela">
        <thead><tr><th>UF</th><th>Região</th><th class="num">Valor anterior</th><th class="num">Valor atual</th><th class="num">Diferença</th><th class="num">%</th></tr></thead>
        <tbody>
        <?php foreach ($estados['linhas'] as $l): ?>
            <tr><td><?= $usuario->pode('comercial.' . $base) ? '<a href="' . $b . '/comercial/' . $base . '?' . View::e(http_build_query(['de' => $p['atual'][0], 'ate' => $p['atual'][1], 'uf' => $l['uf'], 'dimensao' => 'cliente'])) . '">' . View::e($l['uf']) . '</a>' : View::e($l['uf']) ?></td>
                <td><?= View::e($l['regiao']) ?></td><td class="num">R$ <?= Formato::valor($l['anterior']) ?></td><td class="num">R$ <?= Formato::valor($l['atual']) ?></td>
                <td class="num">R$ <?= Formato::valor($l['dif']) ?></td><td class="num"><?= $pct($l['pct']) ?></td></tr>
        <?php endforeach; ?>
        <?php if ($estados['linhas'] === []): ?><tr><td colspan="6" class="vazio-texto">Nenhum estado com redução pelos critérios.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>

<section class="cartao">
    <h2>Produtos com aumento de participação</h2>
    <p class="sub">Participação = valor do produto ÷ valor de todos os produtos do filtro (sem IPI): R$ <?= Formato::valor($participacao['totais']['anterior'] ?? '0') ?> no período de comparação e R$ <?= Formato::valor($participacao['totais']['atual'] ?? '0') ?> no atual.
        Entra com pelo menos R$ <?= Formato::valor($cfg['valor_minimo']) ?> no período atual e participação <?= Formato::valor($cfg['variacao_minima']) ?>% maior (ou sem movimento antes)<?= $mostra($participacao) ?>.</p>
    <div class="tabela-wrap"><table class="tabela">
        <thead><tr><th>Produto</th><th class="num">Valor anterior</th><th class="num">Valor atual</th><th class="num">Participação anterior</th><th class="num">Participação atual</th><th class="num">Pontos percentuais</th></tr></thead>
        <tbody>
        <?php foreach ($participacao['linhas'] as $l): ?>
            <tr><td class="texto-mono"><?= View::e($l['produto']) ?><?= $l['descricao'] ? '<small>' . View::e(mb_strimwidth($l['descricao'], 0, 60, '…')) . '</small>' : '' ?></td>
                <td class="num">R$ <?= Formato::valor($l['anterior']) ?></td><td class="num">R$ <?= Formato::valor($l['atual']) ?></td>
                <td class="num"><?= Formato::valor($l['part_anterior']) ?>%</td><td class="num"><?= Formato::valor($l['part_atual']) ?>%</td><td class="num"><span class="pct-acima">+<?= Formato::valor($l['pontos']) ?></span></td></tr>
        <?php endforeach; ?>
        <?php if ($participacao['linhas'] === []): ?><tr><td colspan="6" class="vazio-texto">Nenhum produto pelos critérios.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>

<section class="cartao">
    <h2>Alterações no preço médio praticado</h2>
    <p class="sub">Preço médio ponderado = soma do Total sem IPI ÷ soma da quantidade, por produto e unidade, em cada período (<?= $base === 'faturamento' ? 'notas' : 'pedidos' ?>).
        Entra com quantidade nos dois períodos, pelo menos R$ <?= Formato::valor($cfg['valor_minimo']) ?> no período de comparação e variação a partir de <?= Formato::valor($cfg['variacao_preco']) ?>%<?= $mostra($precos) ?>.
        A média reúne clientes, estados, alíquotas de ICMS e tipos de frete diferentes: uma mudança nessa composição também move a média. Para o preço contra a tabela, use a Análise de preços.</p>
    <div class="tabela-wrap"><table class="tabela">
        <thead><tr><th>Produto</th><th>Un.</th><th class="num">Qtd anterior</th><th class="num">Preço médio anterior</th><th class="num">Qtd atual</th><th class="num">Preço médio atual</th><th class="num">%</th></tr></thead>
        <tbody>
        <?php foreach ($precos['linhas'] as $l): ?>
            <tr><td class="texto-mono"><?= View::e($l['produto']) ?><?= $l['descricao'] ? '<small>' . View::e(mb_strimwidth($l['descricao'], 0, 60, '…')) . '</small>' : '' ?></td><td><?= $un($l['unidade']) ?></td>
                <td class="num"><?= Formato::valor($l['qtd_anterior'], 0) ?></td><td class="num">R$ <?= Formato::valor($l['preco_anterior'], 4) ?></td>
                <td class="num"><?= Formato::valor($l['qtd_atual'], 0) ?></td><td class="num">R$ <?= Formato::valor($l['preco_atual'], 4) ?></td><td class="num"><?= $pct($l['pct']) ?></td></tr>
        <?php endforeach; ?>
        <?php if ($precos['linhas'] === []): ?><tr><td colspan="7" class="vazio-texto">Nenhuma alteração de preço médio pelos critérios.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>

<section class="cartao">
    <h2>Pedidos x faturamento</h2>
    <p class="sub">Pedidos abertos no período atual (situações que contam) e o que deles consta nas notas importadas (NOPs que contam), em qualquer data.<?php if (!empty($coberturaNotas['de'])): ?> Notas importadas: <?= $dt($coberturaNotas['de']) ?> a <?= $dt($coberturaNotas['ate']) ?>.<?php endif; ?></p>
    <p><?= View::e(R::pedidosFaturados($pedidosFaturados)) ?></p>
    <?php if ($usuario->pode('comercial.faturamento')): ?><p><a class="btn btn-pequeno" href="<?= $b ?>/comercial/faturamento?<?= View::e(http_build_query(['de' => $p['atual'][0], 'ate' => $p['atual'][1]])) ?>">Ver pedidos com saldo</a></p><?php endif; ?>
</section>
