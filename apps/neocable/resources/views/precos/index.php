<?php
use Neo\Core\Formato;
use Neo\Core\View;
use Neo\Models\AnalisePrecos;
use Neo\Models\Familia;
use Neo\Models\TabelaPreco;

$base = $config['base_path'] ?? '';
$n = static fn ($v): string => number_format((int) $v, 0, ',', '.');
$r = $analise['resumo'];
$vf = $aba === 'venda_faturamento';
$comuns = array_intersect_key($filtros, array_flip(['de', 'ate', 'q', 'grupo', 'familia', 'uf']));
$link = static fn (array $mudar): string => $base . '/comercial/precos?' . http_build_query(array_filter($mudar + $filtros, static fn ($v) => $v !== ''));
$pct = static function (?string $v): string {
    if ($v === null) {
        return '—';
    }

    $classe = str_starts_with($v, '-') ? 'pct-abaixo' : ((float) $v > 0 ? 'pct-acima' : '');

    return '<span class="' . $classe . '">' . ((float) $v > 0 ? '+' : '') . Formato::valor($v) . '%</span>';
};
$semComparacao = array_sum($analise['motivos']);
$rotuloSituacao = $aba === 'vendas' ? 'Situação do pedido' : 'NOP da nota';
$referencia = $vf ? 'Preço do pedido' : 'Referência';
?>
<nav class="abas">
    <?php foreach (AnalisePrecos::ABAS as $chave => $rotulo): ?>
        <a href="<?= $base ?>/comercial/precos?<?= http_build_query(array_filter(['aba' => $chave] + $comuns)) ?>"<?= $chave === $aba ? ' class="ativa"' : '' ?>><?= View::e($rotulo) ?></a>
    <?php endforeach; ?>
</nav>

<section class="cartao">
    <div class="linha-acoes" style="justify-content:space-between;margin-bottom:.6rem">
        <h2><?= View::e(AnalisePrecos::ABAS[$aba]) ?></h2>
        <?php if ($usuario->pode('comercial.importar')): ?>
            <form method="post" action="<?= $base ?>/comercial/precos/recalcular"><?= $csrf ?><button type="submit" class="btn btn-pequeno" title="Recalcula o ICMS herdado das notas e as pendências de preço (já é feito sozinho a cada importação)">Recalcular pendências</button></form>
        <?php endif; ?>
    </div>
    <details class="bloco"><summary>Como é calculado</summary>
        <ul class="regras-precos">
            <?php if ($vf): ?>
                <li>Compara o preço unitário da nota ("Preço Venda") com o preço unitário do mesmo produto no pedido da nota ("Preço Sem(IPI)"). Os dois são sem IPI.</li>
                <li>Diferença % = (preço da nota − preço do pedido) ÷ preço do pedido. Totais = quantidade da nota × preço.</li>
                <li>Se o produto aparece no pedido com mais de um preço, o item fica sem comparação (não dá para saber qual vale).</li>
            <?php else: ?>
                <li><strong>Tabela:</strong> a da competência do mês de abertura do pedido<?= $aba === 'faturamento' ? ' da nota' : '' ?> (se o mês tiver mais de uma versão, vale a última importada). Sem tabela do mês, o item fica sem comparação: a tabela atual nunca é usada para o histórico.</li>
                <li><strong>Coluna:</strong> pela alíquota de ICMS <?= $aba === 'vendas' ? 'identificada no pedido (Valor ICMS ÷ Total sem IPI)' : 'herdada do item do pedido e conferida com a coluna "Tabela de Preços" da nota' ?>. A coluna EXP vale para cliente de UF EX com ICMS 0%.</li>
                <li><strong>Frete:</strong> referência = preço da tabela × (1 + % de frete do cliente) quando o Tp Frete do pedido é CIF; no FOB, o preço da tabela sem frete. Vale o % vigente na abertura do pedido (antes do primeiro % registrado, vale o primeiro).</li>
                <?php if ($aba === 'faturamento'): ?><li><strong>PIS/COFINS:</strong> a tabela tem PIS/COFINS. Nota com NOP sem PIS/COFINS ("S PCI" ou "S PC") compara com a referência × (1 − <?= Formato::numero(AnalisePrecos::PIS_COFINS) ?>%). "S IPI" não muda nada (a tabela é sem IPI).</li><?php else: ?><li><strong>PIS/COFINS:</strong> a tabela tem PIS/COFINS. Item do pedido com Valor PIS e Valor COFINS zerados compara com a referência × (1 − <?= Formato::numero(AnalisePrecos::PIS_COFINS) ?>%). Sem esses valores no relatório, compara com a tabela cheia.</li><?php endif; ?>
                <li><strong>Praticado:</strong> preço unitário sem IPI <?= $aba === 'vendas' ? 'do pedido ("Preço Sem(IPI)")' : 'da nota ("Preço Venda")' ?>. Diferença % = (praticado − referência) ÷ referência. Os totais usam quantidade × preço.</li>
            <?php endif; ?>
            <li>Itens sem comparação não entram nos totais: aparecem abaixo com o motivo<?= $vf ? '' : ' e, quando cabe, viram pendência' ?>.</li>
        </ul>
    </details>

    <form class="filtros" method="get" action="<?= $base ?>/comercial/precos">
        <input type="hidden" name="aba" value="<?= $aba ?>">
        <div class="campo"><label for="de"><?= $aba === 'vendas' ? 'Abertura de' : 'Faturamento de' ?></label><input type="date" id="de" name="de" value="<?= View::e($filtros['de']) ?>"></div>
        <div class="campo"><label for="ate">até</label><input type="date" id="ate" name="ate" value="<?= View::e($filtros['ate']) ?>"></div>
        <div class="campo largo"><label for="q">Buscar</label><input id="q" name="q" value="<?= View::e($filtros['q']) ?>" placeholder="Cliente (código ou nome), <?= $aba === 'vendas' ? 'pedido' : 'nota ou pedido' ?>, código do produto"></div>
        <div class="campo"><label for="grupo">Grupo econômico</label><select id="grupo" name="grupo"><option value="">Todos</option><option value="sem"<?= $filtros['grupo'] === 'sem' ? ' selected' : '' ?>>Sem grupo</option>
            <?php foreach ($grupos as $g): ?><option value="<?= (int) $g['id'] ?>"<?= $filtros['grupo'] === (string) $g['id'] ? ' selected' : '' ?>><?= View::e($g['nome']) ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="familia">Família</label><select id="familia" name="familia"><option value="">Todas</option>
            <?php foreach ($familias as $f): ?><option value="<?= (int) $f['id'] ?>"<?= $filtros['familia'] === (string) $f['id'] ? ' selected' : '' ?>><?= View::e(Familia::nome($f)) ?></option><?php endforeach; ?></select></div>
        <div class="campo" style="min-width:80px"><label for="uf">UF</label><input id="uf" name="uf" value="<?= View::e($filtros['uf']) ?>" maxlength="2" style="text-transform:uppercase"></div>
        <div class="campo"><label for="situacao"><?= $rotuloSituacao ?></label><select id="situacao" name="situacao">
            <option value="contam"<?= $filtros['situacao'] === 'contam' ? ' selected' : '' ?>>As que contam nos indicadores</option>
            <option value="todas"<?= $filtros['situacao'] === 'todas' ? ' selected' : '' ?>>Todas</option>
            <?php foreach ($situacoes as $s): ?><option value="<?= View::e($s) ?>"<?= $filtros['situacao'] === $s ? ' selected' : '' ?>><?= View::e($s) ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="ordem">Ordem</label><select id="ordem" name="ordem"><?php foreach (AnalisePrecos::ORDENS as $v => $rot): ?><option value="<?= $v ?>"<?= $filtros['ordem'] === $v ? ' selected' : '' ?>><?= View::e($rot) ?></option><?php endforeach; ?></select></div>
        <?php if ($filtros['resultado'] !== ''): ?><input type="hidden" name="resultado" value="<?= View::e($filtros['resultado']) ?>"><?php endif; ?>
        <button type="submit" class="btn">Filtrar</button>
    </form>

    <?php if ($filtros['situacao'] === 'contam' && !$temRegra): ?>
        <div class="alerta alerta-info">Nenhuma <?= $aba === 'vendas' ? 'situação de pedido' : 'NOP' ?> está marcada para contar nos indicadores, então nada aparece com "As que contam".
            <?= $usuario->ehGestor() ? '<a href="' . $base . '/comercial/regras">Marque em Regras dos indicadores</a> ou escolha "Todas".' : 'Peça ao gestor para marcar em Regras dos indicadores, ou escolha "Todas".' ?></div>
    <?php elseif ($filtros['situacao'] === 'todas'): ?>
        <p class="sub">Mostrando todas as <?= $aba === 'vendas' ? 'situações de pedido (inclusive cotação perdida e cancelados, se houver)' : 'NOPs' ?>. <?= $temRegra ? '' : 'Nenhuma está marcada em Regras dos indicadores ainda.' ?></p>
    <?php endif; ?>

    <div class="previa-grade">
        <div class="kpi"><span>Itens comparados</span><strong><?= $n($r['itens']) ?></strong><small><?= $n($r['abaixo']) ?> abaixo · <?= $n($r['acima']) ?> acima · <?= $n($r['iguais']) ?> iguais</small></div>
        <div class="kpi"><span><?= $vf ? 'Valor faturado' : 'Valor praticado' ?></span><strong class="kpi-valor">R$ <?= Formato::valor($r['valor']) ?></strong><small>quantidade × preço, sem IPI</small></div>
        <div class="kpi"><span><?= $vf ? 'Pelo preço do pedido' : 'Pela referência' ?></span><strong class="kpi-valor">R$ <?= Formato::valor($r['valor_ref']) ?></strong><small><?= $vf ? 'mesma quantidade' : 'tabela + frete' ?></small></div>
        <div class="kpi<?= str_starts_with((string) $r['pct'], '-') ? ' atencao' : '' ?>"><span>Diferença</span><strong class="kpi-valor"><?= $pct($r['pct']) ?></strong><small>R$ <?= Formato::valor($r['dif']) ?></small></div>
        <a class="kpi<?= $semComparacao > 0 ? ' atencao' : '' ?>" href="<?= View::e($link(['resultado' => 'sem', 'pagina' => ''])) ?>"><span>Sem comparação</span><strong><?= $n($semComparacao) ?></strong><small>fora dos totais · ver itens</small></a>
    </div>

    <?php if ($analise['motivos'] !== []): ?>
        <div class="motivos">
            <?php foreach ($analise['motivos'] as $motivo => $qtd): ?>
                <a class="etiqueta etiqueta-cobre" href="<?= View::e($link(['resultado' => $motivo])) ?>"><?= View::e(AnalisePrecos::MOTIVOS[$motivo] ?? $motivo) ?>: <?= $n($qtd) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($analise['sem_tabela'] !== []): ?>
        <p class="sub">Meses sem tabela de preços importada (<?= count($analise['sem_tabela']) ?>):
            <?= implode(', ', array_map(static fn ($c) => View::e(TabelaPreco::competenciaTexto($c['competencia'])) . ' (' . $n($c['itens']) . ')', $analise['sem_tabela'])) ?>.
            <?php if ($usuario->pode('comercial.tabelas.importar')): ?><a href="<?= $base ?>/comercial/tabelas">Importar tabelas</a><?php endif; ?></p>
    <?php endif; ?>

    <?php if ((int) $r['total_diverge'] > 0): ?>
        <p class="sub"><a href="<?= View::e($link(['resultado' => 'total_diverge'])) ?>"><?= $n($r['total_diverge']) ?> item(ns) comparado(s)</a> têm o "Total (sem IPI)" do UNO diferente de Qtd × Preço: a comparação usa o preço unitário.</p>
    <?php endif; ?>
</section>

<?php if ((int) $r['itens'] > 0): ?>
    <section class="cartao">
        <h2>Por grupo, família e cliente</h2>
        <p class="sub">Só itens comparados. Diferença = valor <?= $vf ? 'faturado x pelo preço do pedido' : 'praticado x pela referência' ?>, ponderada pelo valor.</p>
        <?php foreach (['grupos' => ['Grupo econômico', 'grupo'], 'familias' => ['Família', 'familia'], 'clientes' => ['Cliente (15 maiores)', null]] as $chave => [$titulo, $filtro]): ?>
            <details class="bloco"<?= $chave === 'grupos' ? ' open' : '' ?>><summary><?= $titulo ?></summary>
                <div class="tabela-wrap"><table class="tabela">
                    <thead><tr><th><?= $titulo ?></th><th class="num">Itens</th><th class="num"><?= $vf ? 'Faturado' : 'Praticado' ?></th><th class="num"><?= $referencia ?></th><th class="num">Diferença</th></tr></thead>
                    <tbody><?php foreach ($analise[$chave] as $q): ?>
                        <?php $alvo = $filtro === null ? null : ($filtro === 'grupo' && (string) $q['chave'] === '0' ? 'sem' : ((string) $q['chave'] === '0' ? null : (string) $q['chave'])); ?>
                        <tr><td><?= $alvo !== null ? '<a href="' . View::e($link([$filtro => $alvo, 'pagina' => ''])) . '">' . View::e($q['nome']) . '</a>' : View::e($q['nome']) ?></td>
                            <td class="num"><?= $n($q['itens']) ?></td><td class="num">R$ <?= Formato::valor($q['valor']) ?></td><td class="num">R$ <?= Formato::valor($q['valor_ref']) ?></td>
                            <td class="num"><?= $pct($q['pct']) ?><small>R$ <?= Formato::valor($q['dif']) ?></small></td></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            </details>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<section class="cartao">
    <div class="linha-acoes" style="justify-content:space-between;margin-bottom:.6rem">
        <h2>Itens</h2>
        <div class="linha-acoes">
            <?php foreach (['' => 'Todos', 'comparados' => 'Comparados', 'sem' => 'Sem comparação'] as $v => $rot): ?>
                <a class="btn btn-pequeno<?= $filtros['resultado'] === $v ? ' btn-primario' : '' ?>" href="<?= View::e($link(['resultado' => $v, 'pagina' => ''])) ?>"><?= $rot ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if (isset(AnalisePrecos::MOTIVOS[$filtros['resultado']]) || $filtros['resultado'] === 'total_diverge'): ?>
        <p class="sub">Somente: <?= View::e(AnalisePrecos::MOTIVOS[$filtros['resultado']] ?? 'Total do UNO diferente de Qtd × Preço') ?>.</p>
    <?php endif; ?>

    <?php if ($analise['itens'] === []): ?>
        <p class="vazio-texto">Nenhum item com esses filtros.</p>
    <?php else: ?>
        <div class="tabela-wrap"><table class="tabela tabela-precos">
            <thead><tr>
                <th><?= $aba === 'vendas' ? 'Pedido' : 'Nota / pedido' ?></th><th>Cliente</th><th>Produto</th><th class="num">Qtd</th>
                <?php if (!$vf): ?><th>Tabela</th><th class="num">Preço tabela</th><th>Frete</th><?php endif; ?>
                <th class="num"><?= $referencia ?></th><th class="num"><?= $vf ? 'Preço da nota' : 'Praticado' ?></th><th class="num">Diferença</th>
            </tr></thead>
            <tbody>
            <?php foreach ($analise['itens'] as $i): ?>
                <tr>
                    <td class="texto-mono"><?= View::e($i['documento']) ?><?= $i['documento_2'] !== null ? '<small>pedido ' . View::e($i['documento_2']) . '</small>' : '' ?>
                        <small><?= $i['data_ref'] ? date('d/m/Y', strtotime($i['data_ref'])) : '—' ?> · <?= View::e((string) $i['situacao']) ?></small></td>
                    <td><a href="<?= $base ?>/comercial/clientes/<?= (int) $i['cliente_id'] ?>"><?= View::e($i['cliente_codigo']) ?></a><small><?= View::e((string) $i['cliente_nome']) ?><?= $i['uf'] !== '' ? ' · ' . View::e($i['uf']) : '' ?></small></td>
                    <td class="texto-mono"><?= $i['produto_id'] ? '<a href="' . $base . '/comercial/produtos/' . (int) $i['produto_id'] . '">' . View::e($i['produto_codigo']) . '</a>' : View::e($i['produto_codigo']) ?>
                        <small><?= View::e((string) ($i['descricao_tecnica'] ?? 'Fora do cadastro')) ?></small></td>
                    <td class="num"><?= Formato::valor($i['quantidade'], 3) ?><small><?= View::e((string) $i['unidade']) ?></small></td>
                    <?php if (!$vf): ?>
                        <td><?php if ($i['competencia']): ?><?= $i['tabela_id'] ? '<a href="' . $base . '/comercial/tabelas/' . (int) $i['tabela_id'] . '">' . View::e(TabelaPreco::competenciaTexto($i['competencia'])) . '</a>' : View::e(TabelaPreco::competenciaTexto($i['competencia'])) ?><?php else: ?>—<?php endif; ?>
                            <small>coluna <?= $i['coluna'] !== null ? View::e(TabelaPreco::COLUNAS[$i['coluna']] ?? $i['coluna']) : '—' ?></small></td>
                        <td class="num"><?= Formato::valor($i['preco_tabela'], 4) ?></td>
                        <td><?= View::e($i['modalidade'] ?? ($i['tipo_frete'] ?: '—')) ?><small><?= $i['modalidade'] === 'CIF' ? ($i['frete'] !== null ? '+' . Formato::numero($i['frete']) . '%' : 'sem %') : ($i['modalidade'] === 'FOB' ? 'sem frete' : '') ?></small><?= !empty($i['sem_pis_cofins']) ? '<small title="NOP sem PIS/COFINS: referência × (1 − ' . Formato::numero(AnalisePrecos::PIS_COFINS) . '%)">−' . Formato::numero(AnalisePrecos::PIS_COFINS) . '% PIS/COFINS</small>' : '' ?></td>
                    <?php endif; ?>
                    <td class="num"><?= Formato::valor($i['preco_ref'], 4) ?></td>
                    <td class="num"><?= Formato::valor($i['preco'], 4) ?><?= $i['total_diverge'] ? '<small title="Total (sem IPI) do UNO: R$ ' . Formato::valor($i['total_uno']) . '">total UNO difere</small>' : '' ?></td>
                    <td class="num"><?php if ($i['motivo'] === null): ?><?= $pct($i['pct']) ?><small>R$ <?= Formato::valor($i['dif']) ?></small>
                        <?php else: ?><span class="etiqueta etiqueta-cobre"><?= View::e(AnalisePrecos::MOTIVOS[$i['motivo']] ?? $i['motivo']) ?></span><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
    <?php $total = $analise['total']; $urlBase = $base . '/comercial/precos'; require __DIR__ . '/../partes/paginacao.php'; ?>
</section>
