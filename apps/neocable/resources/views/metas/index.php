<?php
use Neo\Controllers\MetaController;
use Neo\Core\Formato;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Indicadores;
use Neo\Models\Meta;

$b = $config['base_path'] ?? '';
$url = static fn (array $mudar) => $b . '/comercial/metas?' . http_build_query(array_merge(['mes' => $competencia, 'base' => $base, 'ver' => $acumulado ? 'ano' : 'mes'], $mudar));
$periodo = $acumulado ? 'janeiro a ' . MetaController::mesTexto($competencia) : MetaController::mesTexto($competencia);
$reais = static fn (?string $v) => 'R$ ' . Formato::valor($v);
?>
<section class="cartao metas-topo">
    <div class="cartao-cabecalho">
        <div>
            <h2>Metas × realizado</h2>
            <p class="sub">Metas mensais em R$, separadas por grupo econômico e por família de cabos. O realizado é o mesmo do dashboard (só os pedidos e as notas que contam nos indicadores).</p>
        </div>
        <?php if ($podeEditar): ?>
            <a class="btn btn-primario" href="<?= View::e($b . '/comercial/metas/cadastro?' . http_build_query(['mes' => $competencia, 'base' => $base ?? 'vendas'])) ?>"><?= Icone::svg('editar') ?> Cadastrar metas</a>
        <?php endif; ?>
    </div>
    <form class="filtros metas-filtros" method="get" action="<?= $b ?>/comercial/metas">
        <div class="campo"><label for="mes">Mês</label><input type="month" id="mes" name="mes" value="<?= View::e($competencia) ?>" required data-enviar-ao-mudar></div>
        <input type="hidden" name="base" value="<?= View::e((string) $base) ?>"><input type="hidden" name="ver" value="<?= $acumulado ? 'ano' : 'mes' ?>">
        <?php if (count($bases) > 1): ?>
            <nav class="segmentado" aria-label="Base">
                <?php foreach ($bases as $chave => $rot): ?>
                    <a href="<?= View::e($url(['base' => $chave])) ?>"<?= $chave === $base ? ' class="ativo" aria-current="true"' : '' ?>><?= View::e($rot) ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <nav class="segmentado" aria-label="Período">
            <a href="<?= View::e($url(['ver' => 'mes'])) ?>"<?= !$acumulado ? ' class="ativo" aria-current="true"' : '' ?>>No mês</a>
            <a href="<?= View::e($url(['ver' => 'ano'])) ?>"<?= $acumulado ? ' class="ativo" aria-current="true"' : '' ?>>Acumulado no ano</a>
        </nav>
        <noscript><button class="btn" type="submit">Ver</button></noscript>
    </form>
</section>

<?php if ($base === null): ?>
    <section class="cartao vazio"><div class="ic"><?= Icone::svg('cadeado') ?></div><h2>Sem acesso aos números</h2><p>Para ver o realizado, peça ao gestor a permissão do dashboard ou da análise de vendas/faturamento.</p></section>
<?php else: ?>
    <?php if (!$temDocumentos): ?>
        <div class="alerta alerta-info"><?= Icone::svg('info') ?> Ainda não há <?= $base === 'faturamento' ? 'notas' : 'pedidos' ?> importados: o realizado aparece como zero até a importação.</div>
    <?php elseif (!$temRegra): ?>
        <div class="alerta alerta-info"><?= Icone::svg('info') ?> Nenhuma <?= $base === 'faturamento' ? 'NOP' : 'situação de pedido' ?> está marcada para contar nos indicadores: o realizado fica zero até o gestor marcar em Regras.</div>
    <?php endif; ?>

    <?php foreach (Meta::TIPOS as $tipo => $rotTipo): $d = $dados[$tipo]; $t = $d['total']; $batidas = count(array_filter($d['linhas'], static fn ($l) => $l['batida'])); ?>
        <section class="cartao metas-secao">
            <div class="cartao-cabecalho">
                <div>
                    <h2><?= Icone::svg($tipo === 'grupo' ? 'rede' : 'cabo') ?> Por <?= mb_strtolower($rotTipo) ?></h2>
                    <p class="sub"><?= View::e(Indicadores::BASES[$base]) ?> · <?= View::e($periodo) ?></p>
                </div>
                <?php if ($podeEditar): ?><a class="btn btn-pequeno" href="<?= View::e($b . '/comercial/metas/cadastro?' . http_build_query(['mes' => $competencia, 'base' => $base, 'tipo' => $tipo])) ?>">Editar metas</a><?php endif; ?>
            </div>
            <?php if ($d['linhas'] === []): ?>
                <p class="vazio-texto">Nenhuma meta por <?= mb_strtolower($rotTipo) ?> cadastrada para <?= View::e($periodo) ?>.</p>
            <?php else: ?>
                <div class="kpis metas-kpis">
                    <div class="kpi"><span>Meta</span><strong class="kpi-valor"><?= $reais($t['meta']) ?></strong></div>
                    <div class="kpi"><span>Realizado</span><strong class="kpi-valor"><?= $reais($t['realizado']) ?></strong><small>dos <?= count($d['linhas']) ?> com meta</small></div>
                    <div class="kpi<?= $t['batida'] ? ' batida' : '' ?>"><span>Atingido</span><strong><?= $t['pct'] === null ? '—' : Formato::valor($t['pct']) . '%' ?></strong>
                        <small><?= $t['batida'] ? 'superou em ' . $reais($t['diferenca']) : 'faltam ' . $reais($t['falta']) ?></small></div>
                    <div class="kpi"><span>Metas batidas</span><strong><?= $batidas ?> <small>de <?= count($d['linhas']) ?></small></strong></div>
                </div>
                <div class="tabela-wrap">
                    <table class="tabela metas-tabela">
                        <thead><tr><th><?= View::e($rotTipo) ?></th><th class="num">Meta</th><th class="num">Realizado</th><th class="metas-col-barra">Atingido</th><th class="num">Falta / superou</th></tr></thead>
                        <tbody>
                        <?php foreach ($d['linhas'] as $l): $largura = $l['pct'] === null ? 0 : max(0, min(100, (float) $l['pct'])); ?>
                            <tr>
                                <td><?= View::e($l['nome']) ?><?php if ($acumulado): ?><small><?= $l['meses'] ?> <?= $l['meses'] === 1 ? 'mês' : 'meses' ?> com meta</small><?php endif; ?></td>
                                <td class="num"><?= $reais($l['meta']) ?></td>
                                <td class="num"><?= $reais($l['realizado']) ?></td>
                                <td class="metas-col-barra">
                                    <div class="meta-progresso<?= $l['batida'] ? ' batida' : '' ?>" role="img" aria-label="<?= $l['pct'] === null ? 'sem percentual' : View::e(Formato::valor($l['pct'])) . '% da meta' ?>"><i style="width: <?= $largura ?>%"></i></div>
                                    <b><?= $l['pct'] === null ? '—' : Formato::valor($l['pct']) . '%' ?></b>
                                </td>
                                <td class="num"><?php if ($l['batida']): ?><span class="variacao-sobe">+ <?= $reais($l['diferenca']) ?></span><?php else: ?><span class="variacao-desce">− <?= $reais($l['falta']) ?></span><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <?php if ($d['sem_meta'] !== []): ?>
                <details class="metas-sem">
                    <summary><?= count($d['sem_meta']) ?> <?= $tipo === 'grupo' ? 'grupo(s)' : 'família(s)' ?> com <?= $base === 'faturamento' ? 'faturamento' : 'vendas' ?> no período e sem meta</summary>
                    <ul><?php foreach ($d['sem_meta'] as $s): ?><li><span><?= View::e($s['nome']) ?></span><span class="num"><?= $reais($s['valor']) ?></span></li><?php endforeach; ?></ul>
                </details>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
    <p class="metas-rodape">Total de <?= $base === 'faturamento' ? 'faturamento' : 'vendas' ?> em <?= View::e($periodo) ?> (todos, com e sem meta): <strong><?= $reais($dados['grupo']['realizado_base']) ?></strong></p>
<?php endif; ?>
