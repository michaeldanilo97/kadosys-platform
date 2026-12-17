<?php
use Neo\Core\Icone;
use Neo\Core\View;

$base = $config['base_path'] ?? '';
$editar = $usuario->pode('comercial.grupos.editar');
?>
<?php if ($editar): ?>
    <section class="cartao">
        <h2>Novo grupo econômico</h2>
        <p class="sub">Ex.: Grupo Equatorial, Grupo Energisa. Depois de criar, associe as distribuidoras (clientes) ao grupo.</p>
        <form class="form-inline" method="post" action="<?= $base ?>/comercial/grupos">
            <?= $csrf ?>
            <div class="campo">
                <label for="nome">Nome do grupo</label>
                <input id="nome" name="nome" maxlength="120" required>
            </div>
            <button type="submit" class="btn btn-primario"><?= Icone::svg('mais') ?> Criar grupo</button>
        </form>
    </section>
<?php endif; ?>

<section class="cartao">
    <h2>Grupos econômicos</h2>
    <p class="sub">A análise consolidada por grupo (vendas e faturamento) entra na Fase 5, com os dados importados.</p>
    <?php if ($grupos === []): ?>
        <p class="vazio-texto">Nenhum grupo cadastrado ainda.</p>
    <?php else: ?>
        <div class="tabela-wrap">
            <table class="tabela">
                <thead><tr><th>Grupo</th><th>Clientes</th><th>Situação</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($grupos as $g): ?>
                    <tr>
                        <td><a href="<?= $base ?>/comercial/grupos/<?= (int) $g['id'] ?>"><?= View::e($g['nome']) ?></a></td>
                        <td><?= (int) $g['clientes'] ?><?php if ((int) $g['clientes'] !== (int) $g['clientes_ativos']): ?><small><?= (int) $g['clientes_ativos'] ?> ativos</small><?php endif; ?></td>
                        <td><span class="etiqueta <?= $g['ativo'] ? 'etiqueta-ok' : 'etiqueta-off' ?>"><?= $g['ativo'] ? 'Ativo' : 'Inativo' ?></span></td>
                        <td><a class="btn btn-pequeno" href="<?= $base ?>/comercial/grupos/<?= (int) $g['id'] ?>">Abrir</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
