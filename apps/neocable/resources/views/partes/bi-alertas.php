<?php /** Aviso quando a base esta vazia ou nenhuma regra conta nos indicadores. */
$baseUrl = $config['base_path'] ?? '';
?>
<?php foreach (['vendas' => ['situação de pedido', 'pedido', 'relatório de vendas'], 'faturamento' => ['NOP de nota', 'nota fiscal', 'relatório de notas (faturamento)']] as $b => [$oque, $doc, $relatorio]): ?>
    <?php if (empty($regras[$b]) && in_array($b, $basesUsadas ?? ['vendas', 'faturamento'], true)): ?>
        <?php if (!\Neo\Models\Indicadores::temDocumentos($b)): ?>
            <div class="alerta alerta-info">Nenhum<?= $b === 'faturamento' ? 'a' : '' ?> <?= $doc ?> importad<?= $b === 'faturamento' ? 'a' : 'o' ?> ainda, então <?= $b === 'vendas' ? 'as vendas aparecem zeradas' : 'o faturamento aparece zerado' ?>.
                <?= $usuario->pode('comercial.importar') || $usuario->ehGestor() ? '<a href="' . $baseUrl . '/comercial/importacao">Importe o ' . $relatorio . '</a>.' : '' ?></div>
        <?php else: ?>
            <div class="alerta alerta-info">Nenhuma <?= $oque ?> está marcada para contar nos indicadores, então <?= $b === 'vendas' ? 'as vendas aparecem zeradas' : 'o faturamento aparece zerado' ?>.
                <?= $usuario->ehGestor() ? '<a href="' . $baseUrl . '/comercial/regras">Marque em Regras dos indicadores</a>.' : 'Peça ao gestor para marcar em Regras dos indicadores.' ?></div>
        <?php endif; ?>
    <?php endif; ?>
<?php endforeach; ?>
