<?php
use Neo\Core\Formato;
use Neo\Core\View;
use Neo\Models\Pendencia;

$base = $config['base_path'] ?? '';
$link = static fn (array $f): string => $base . '/comercial/pendencias?' . http_build_query($f);
$abertas = static fn (string $tipo): int => ($contagem[$tipo]['pendente'] ?? 0) + ($contagem[$tipo]['em_analise'] ?? 0);
$totalAbertas = array_sum(array_map($abertas, array_keys(Pendencia::TIPOS)));
?>
<div class="kpis">
    <a class="kpi<?= $totalAbertas > 0 ? ' atencao' : '' ?>" href="<?= $link(['status' => 'abertas']) ?>"><span>Em aberto</span><strong><?= number_format($totalAbertas, 0, ',', '.') ?></strong><small>pendentes + em análise</small></a>
    <?php foreach (Pendencia::TIPOS as $tipo => $rotulo): ?>
        <?php if (isset($contagem[$tipo])): ?>
            <a class="kpi<?= $abertas($tipo) > 0 ? ' atencao' : '' ?>" href="<?= $link(['tipo' => $tipo, 'status' => 'abertas']) ?>"><span><?= View::e($rotulo) ?></span><strong><?= number_format($abertas($tipo), 0, ',', '.') ?></strong><small>em aberto · <?= number_format(array_sum($contagem[$tipo]), 0, ',', '.') ?> no total</small></a>
        <?php endif; ?>
    <?php endforeach; ?>
</div>

<section class="cartao">
    <h2>Central de pendências</h2>
    <p class="sub">Geradas pelas importações. Uma pendência resolvida ou descartada não reabre ao reimportar o mesmo arquivo.</p>
    <form class="filtros" method="get" action="<?= $base ?>/comercial/pendencias">
        <div class="campo largo"><label for="q">Buscar</label><input id="q" name="q" value="<?= View::e($filtros['q']) ?>" placeholder="Pedido/nota, código do produto ou cliente, texto"></div>
        <div class="campo"><label for="tipo">Tipo</label><select id="tipo" name="tipo"><option value="">Todos</option><?php foreach (Pendencia::TIPOS as $v => $r): ?><option value="<?= $v ?>"<?= $filtros['tipo'] === $v ? ' selected' : '' ?>><?= View::e($r) ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="status">Status</label><select id="status" name="status">
            <?php foreach (['abertas' => 'Em aberto', '' => 'Todos'] + Pendencia::STATUS as $v => $r): ?><option value="<?= $v ?>"<?= $filtros['status'] === $v ? ' selected' : '' ?>><?= View::e($r) ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="responsavel">Responsável</label><select id="responsavel" name="responsavel"><option value="">Todos</option><?php foreach ($usuarios as $id => $nome): ?><option value="<?= $id ?>"<?= $filtros['responsavel'] === (string) $id ? ' selected' : '' ?>><?= View::e($nome) ?></option><?php endforeach; ?></select></div>
        <?php if ($filtros['importacao'] !== ''): ?><input type="hidden" name="importacao" value="<?= View::e($filtros['importacao']) ?>"><?php endif; ?>
        <button type="submit" class="btn">Filtrar</button>
    </form>
    <?php if ($filtros['importacao'] !== ''): ?><p class="sub">Somente da importação #<?= View::e($filtros['importacao']) ?>. <a href="<?= $link(['status' => $filtros['status']]) ?>">Ver todas</a></p><?php endif; ?>

    <?php if ($resultado['itens'] === []): ?>
        <p class="vazio-texto">Nenhuma pendência com esses filtros.</p>
    <?php else: ?>
        <div class="tabela-wrap"><table class="tabela lista-pendencias">
            <thead><tr><th>#</th><th>Tipo</th><th>Descrição</th><th>Documento</th><th>Status</th><th>Responsável</th><th>Criada</th></tr></thead>
            <tbody>
            <?php foreach ($resultado['itens'] as $p): ?>
                <tr>
                    <td><a href="<?= $base ?>/comercial/pendencias/<?= (int) $p['id'] ?>"><?= (int) $p['id'] ?></a></td>
                    <td><?= View::e(Pendencia::TIPOS[$p['tipo']] ?? $p['tipo']) ?></td>
                    <td><a href="<?= $base ?>/comercial/pendencias/<?= (int) $p['id'] ?>"><?= View::e(mb_strimwidth($p['descricao'], 0, 160, '…')) ?></a>
                        <?php if ($p['cliente_codigo']): ?><small>Cliente <?= View::e($p['cliente_codigo'] . ' · ' . $p['cliente_nome']) ?></small><?php endif; ?></td>
                    <td><?= View::e($p['documento'] ?? '—') ?></td>
                    <td><span class="etiqueta status-<?= $p['status'] ?>"><?= Pendencia::STATUS[$p['status']] ?></span></td>
                    <td><?= View::e($p['responsavel_nome'] ?? '—') ?></td>
                    <td><?= View::e(Formato::dataHora($p['created_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
    <?php $total = $resultado['total']; $urlBase = $base . '/comercial/pendencias'; require __DIR__ . '/../partes/paginacao.php'; ?>
</section>
