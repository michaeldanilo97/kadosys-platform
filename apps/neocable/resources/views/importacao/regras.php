<?php
use Neo\Core\Formato;
use Neo\Core\View;
use Neo\Models\RegraIndicador;

$base = $config['base_path'] ?? '';
?>
<p><a href="<?= $base ?>/comercial/importacao">‹ Importação de dados</a></p>
<section class="cartao">
    <h2>O que conta nos indicadores</h2>
    <p class="sub">Pedidos e notas são sempre gravados. Aqui você escolhe quais situações de pedido entram na Análise de vendas e quais NOPs entram na Análise de faturamento (Fase 5).
        Os valores aparecem aqui quando vêm em uma importação, sempre <strong>sem contar</strong> até você marcar. Pedidos e faturamento são independentes.</p>
</section>
<?php foreach (RegraIndicador::TIPOS as $tipo => $titulo): ?>
    <section class="cartao">
        <h2><?= View::e($titulo) ?></h2>
        <?php if ($regras[$tipo] === []): ?>
            <p class="vazio-texto">Nenhum<?= $tipo === 'nop' ? 'a nota importada' : ' pedido importado' ?> ainda. <a href="<?= $base ?>/comercial/importacao">Importe o relatório de <?= $tipo === 'nop' ? 'notas' : 'vendas' ?></a>; as situações e NOPs aparecem aqui para você marcar.</p>
        <?php else: ?>
            <form method="post" action="<?= $base ?>/comercial/regras">
                <?= $csrf ?><input type="hidden" name="tipo" value="<?= $tipo ?>">
                <div class="tabela-wrap"><table class="tabela">
                    <thead><tr><th>Conta?</th><th><?= $tipo === 'nop' ? 'NOP' : 'Situação' ?></th><th class="num"><?= $tipo === 'nop' ? 'Notas' : 'Pedidos' ?> gravados</th><th>Última alteração</th></tr></thead>
                    <tbody>
                    <?php foreach ($regras[$tipo] as $r): ?>
                        <tr>
                            <td><input type="checkbox" name="conta[]" value="<?= (int) $r['id'] ?>" aria-label="Conta <?= View::e($r['valor']) ?>"<?= $r['conta_nos_indicadores'] ? ' checked' : '' ?>></td>
                            <td><?= View::e($r['valor']) ?></td>
                            <td class="num"><?= number_format((int) $r['documentos'], 0, ',', '.') ?></td>
                            <td><?= $r['atualizado_por_nome'] ? View::e($r['atualizado_por_nome'] . ' · ' . Formato::dataHora($r['updated_at'])) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <div class="form-acoes"><button type="submit" class="btn btn-primario">Salvar</button></div>
            </form>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
