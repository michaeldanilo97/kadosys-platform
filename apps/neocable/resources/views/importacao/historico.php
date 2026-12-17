<?php
use Neo\Core\View;
use Neo\Models\Importacao;

$base = $config['base_path'] ?? '';
?>
<section class="cartao">
    <div class="cabecalho-acoes">
        <div><h2>Histórico de importações</h2><p class="sub" style="margin:0">Todas as importações, com o arquivo (nome e impressão digital SHA-256), quem importou e o resultado.</p></div>
        <?php if ($usuario->pode('comercial.importar')): ?><a class="btn btn-primario" href="<?= $base ?>/comercial/importacao">Nova importação</a><?php endif; ?>
    </div>
    <form class="filtros" method="get" action="<?= $base ?>/comercial/importacoes">
        <div class="campo"><label for="tipo">Tipo</label>
            <select id="tipo" name="tipo"><option value="">Todos</option><?php foreach (Importacao::TIPOS as $v => $r): ?><option value="<?= $v ?>"<?= $filtros['tipo'] === $v ? ' selected' : '' ?>><?= View::e($r) ?></option><?php endforeach; ?></select></div>
        <button type="submit" class="btn">Filtrar</button>
    </form>
    <?php if ($resultado['itens'] === []): ?>
        <p class="vazio-texto">Nenhuma importação encontrada.</p>
    <?php else: ?>
        <?php $lista = $resultado['itens']; require __DIR__ . '/lista.php'; ?>
    <?php endif; ?>
    <?php $total = $resultado['total']; $urlBase = $base . '/comercial/importacoes'; $porPagina = 30; require __DIR__ . '/../partes/paginacao.php'; ?>
</section>
