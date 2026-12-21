<?php
/**
 * Tabela tecnica do catalogo. Espera: $tb (meta da tabela, com colunas/chave/nota/aviso),
 * $rows (linhas a mostrar) e opcional $destacar (lista de chaves em destaque).
 */
use Neo\Core\View;

$destacar ??= [];
$rotuloChave = ['formacao' => 'Formação', 'secao' => 'Seção (mm²)', 'codigo' => 'Seção'][$tb['chave']] ?? 'Chave';
$temCodigo = array_filter(array_column($rows, 'codigo')) !== [];
?>
<figure class="guia-tabela">
    <figcaption>
        <strong><?= View::e($tb['titulo']) ?></strong>
        <?php if (($tb['norma'] ?? '') !== ''): ?><small><?= View::e($tb['norma']) ?></small><?php endif; ?>
    </figcaption>
    <?php if (($tb['aviso'] ?? '') !== ''): ?><p class="guia-alerta">⚠️ <?= View::e($tb['aviso']) ?></p><?php endif; ?>
    <div class="tabela-wrap">
        <table class="tabela guia-tab">
            <thead><tr><th><?= $rotuloChave ?></th><?php if ($temCodigo): ?><th>Código</th><?php endif; ?><?php foreach ($tb['colunas'] as $c): ?><th class="num"><?= View::e($c) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr class="<?= in_array($r['chave'], $destacar, true) ? 'destaque' : '' ?>" data-linha-tabela>
                        <th scope="row"><?= View::e($r['chave']) ?></th>
                        <?php if ($temCodigo): ?><td><?= View::e((string) ($r['codigo'] ?? '')) ?></td><?php endif; ?>
                        <?php foreach ($r['valores'] as $v): ?><td class="num"><?= View::e($v) ?></td><?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (($tb['nota'] ?? '') !== ''): ?><p class="guia-nota"><?= View::e($tb['nota']) ?></p><?php endif; ?>
</figure>
