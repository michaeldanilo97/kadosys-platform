<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\MktMaterial;
use Neo\Models\MktPedido;

$b = $config['base_path'] ?? '';
$colunas = array_fill_keys(array_keys(MktPedido::SITUACOES), []);
foreach ($pedidos as $p) {
    $colunas[$p['situacao']][] = $p;
}
$hoje = date('Y-m-d');
?>
<div class="mkt">
<section class="cartao">
    <div class="cartao-cabecalho"><div><h2>Pedidos do comercial</h2><p class="sub">Arraste o cartão para a próxima etapa (ou use o botão). Quem pediu é avisado na tela; ao entregar, ligue o material da biblioteca.</p></div></div>
</section>
<section class="mkt-quadro" data-mkt-quadro>
    <?php foreach (MktPedido::SITUACOES as $sit => $rot): ?>
        <div class="mkt-coluna s-<?= $sit ?>" data-coluna="<?= $sit ?>">
            <h3><?= View::e($rot) ?> <span><?= count($colunas[$sit]) ?></span></h3>
            <?php foreach ($colunas[$sit] as $p): $atrasado = $p['para_quando'] && $p['para_quando'] < $hoje && in_array($sit, ['novo', 'producao'], true); ?>
                <article class="mkt-pedido" draggable="true" data-pedido="<?= (int) $p['id'] ?>">
                    <strong><?= View::e($p['titulo']) ?></strong>
                    <small class="sub"><?= View::e($p['solicitante']) ?> · <?= date('d/m', (int) strtotime($p['created_at'])) ?><?= $p['tipo'] ? ' · ' . (MktMaterial::TIPOS[$p['tipo']][1] ?? '') . ' ' . View::e(MktMaterial::TIPOS[$p['tipo']][0] ?? '') : '' ?></small>
                    <?php if ($p['para_quando']): ?><span class="mkt-prazo<?= $atrasado ? ' atrasado' : '' ?>"><?= Icone::svg('relogio') ?> <?= date('d/m', (int) strtotime($p['para_quando'])) ?></span><?php endif; ?>
                    <?php if ($p['cliente_rotulo']): ?><small>Cliente: <?= View::e($p['cliente_rotulo']) ?></small><?php endif; ?>
                    <?php if ($p['detalhes']): ?><details><summary>Detalhes</summary><p><?= nl2br(View::e($p['detalhes'])) ?></p></details><?php endif; ?>
                    <?php if ($p['material']): ?><a class="sub" href="<?= $b ?>/marketing/materiais/<?= (int) $p['material_id'] ?>">📎 <?= View::e($p['material']) ?></a><?php endif; ?>
                    <details class="mkt-pedido-acao"><summary class="btn btn-pequeno">Mover / responder</summary>
                        <form method="post" action="<?= $b ?>/marketing/pedidos/<?= (int) $p['id'] ?>" data-mkt-pedido-form>
                            <?= $csrf ?>
                            <select name="situacao"><?php foreach (MktPedido::SITUACOES as $k => $r): ?><option value="<?= $k ?>"<?= $k === $sit ? ' selected' : '' ?>><?= View::e($r) ?></option><?php endforeach; ?></select>
                            <select name="material_id"><option value="">Material entregue (opcional)</option><?php foreach ($materiais as $mid => $mt): ?><option value="<?= $mid ?>"<?= (int) $p['material_id'] === (int) $mid ? ' selected' : '' ?>><?= View::e($mt) ?></option><?php endforeach; ?></select>
                            <textarea name="resposta" rows="2" maxlength="2000" placeholder="Resposta para quem pediu"></textarea>
                            <div class="form-acoes"><button class="btn btn-primario btn-pequeno">Salvar</button></div>
                        </form>
                        <form method="post" action="<?= $b ?>/marketing/pedidos/<?= (int) $p['id'] ?>/excluir" data-confirmar="Excluir este pedido?"><?= $csrf ?><button class="btn btn-perigo btn-pequeno"><?= Icone::svg('lixeira') ?></button></form>
                    </details>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</section>
</div>
