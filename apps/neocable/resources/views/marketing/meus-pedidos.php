<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\MktMaterial;
use Neo\Models\MktPedido;

$b = $config['base_path'] ?? '';
$f = $form ?? [];
?>
<div class="mkt mkt-pedir">
<section class="cartao mkt-pedir-form">
    <span class="mkt-enviar-selo"><?= Icone::svg('pincel') ?> Fale com o marketing</span>
    <h2>O que você precisa?</h2>
    <p class="sub">Catálogo em outro idioma, ficha de um cabo, banner para feira, apresentação para um cliente… O marketing recebe na hora e você acompanha aqui.</p>
    <form method="post" action="<?= $b ?>/comercial/vitrine/pedidos">
        <?= $csrf ?>
        <div class="campo"><label for="p-titulo">Pedido</label><input id="p-titulo" name="titulo" maxlength="150" required value="<?= View::e($f['titulo'] ?? '') ?>" placeholder="Ex.: Catálogo de cabos multiplexados em espanhol"></div>
        <div class="campos-3">
            <div class="campo"><label for="p-tipo">Tipo</label><select id="p-tipo" name="tipo"><option value="">Qualquer</option><?php foreach (MktMaterial::TIPOS as $k => [$r, $i]): ?><option value="<?= $k ?>"<?= ($f['tipo'] ?? '') === $k ? ' selected' : '' ?>><?= $i ?> <?= View::e($r) ?></option><?php endforeach; ?></select></div>
            <div class="campo"><label for="p-quando">Para quando</label><input type="date" id="p-quando" name="para_quando" value="<?= View::e($f['para_quando'] ?? '') ?>"></div>
            <div class="campo"><label for="p-cliente">Cliente/oportunidade <span class="sub">(opcional)</span></label><input id="p-cliente" name="cliente_rotulo" maxlength="120" value="<?= View::e($f['cliente_rotulo'] ?? '') ?>"></div>
        </div>
        <div class="campo"><label for="p-det">Detalhes</label><textarea id="p-det" name="detalhes" rows="4" maxlength="4000" placeholder="Contexto, tamanho, onde vai ser usado, referência…"><?= View::e($f['detalhes'] ?? '') ?></textarea></div>
        <div class="form-acoes"><button class="btn btn-primario" type="submit"><?= Icone::svg('enviar') ?> Enviar pedido</button></div>
    </form>
</section>
<section class="cartao">
    <h2>Meus pedidos</h2>
    <?php if ($pedidos === []): ?><p class="vazio-texto">Você ainda não pediu nada ao marketing.</p><?php else: ?>
        <ul class="mkt-pedidos-lista">
            <?php foreach ($pedidos as $p): ?>
                <li class="s-<?= View::e($p['situacao']) ?>">
                    <div><strong><?= View::e($p['titulo']) ?></strong>
                        <small class="sub">pedido em <?= date('d/m/Y', (int) strtotime($p['created_at'])) ?><?= $p['para_quando'] ? ' · para ' . date('d/m', (int) strtotime($p['para_quando'])) : '' ?><?= $p['atendente'] ? ' · ' . View::e($p['atendente']) : '' ?></small>
                        <?php if ($p['resposta']): ?><p class="mkt-balao pequeno"><?= nl2br(View::e($p['resposta'])) ?></p><?php endif; ?>
                        <?php if ($p['material_id']): ?><a class="btn btn-pequeno" href="<?= $b ?>/comercial/vitrine/<?= (int) $p['material_id'] ?>">Abrir material entregue →</a><?php endif; ?>
                    </div>
                    <span class="mkt-etapa"><?= View::e(MktPedido::SITUACOES[$p['situacao']]) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
</div>
