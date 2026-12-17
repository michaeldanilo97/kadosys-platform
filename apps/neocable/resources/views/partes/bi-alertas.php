<?php /** Aviso quando nenhuma regra conta nos indicadores. */ ?>
<?php foreach (['vendas' => 'situação de pedido', 'faturamento' => 'NOP de nota'] as $b => $oque): ?>
    <?php if (empty($regras[$b]) && in_array($b, $basesUsadas ?? ['vendas', 'faturamento'], true)): ?>
        <div class="alerta alerta-info">Nenhuma <?= $oque ?> está marcada para contar nos indicadores, então <?= $b === 'vendas' ? 'as vendas' : 'o faturamento' ?> aparece<?= $b === 'vendas' ? 'm' : '' ?> zerado<?= $b === 'vendas' ? 's' : '' ?>.
            <?= $usuario->ehGestor() ? '<a href="' . ($config['base_path'] ?? '') . '/comercial/regras">Marque em Regras dos indicadores</a>.' : 'Peça ao gestor para marcar em Regras dos indicadores.' ?></div>
    <?php endif; ?>
<?php endforeach; ?>
