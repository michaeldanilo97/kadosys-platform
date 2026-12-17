<?php
use Neo\Core\Icone;
use Neo\Core\View;

$base = $config['base_path'] ?? '';
?>
<section class="cartao">
    <div class="cabecalho-acoes">
        <div>
            <h2>Usuários</h2>
            <p class="sub" style="margin:0">O gestor tem acesso total. Cada usuário só vê o que for liberado para ele.</p>
        </div>
        <a class="btn btn-primario" href="<?= $base ?>/usuarios/novo"><?= Icone::svg('mais') ?> Novo usuário</a>
    </div>
    <div class="tabela-wrap">
        <table class="tabela">
            <thead><tr><th>Nome</th><th>Usuário</th><th>Setor / cargo</th><th>Perfil</th><th>Situação</th><th>Último acesso</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($usuarios as $u): ?>
                <tr>
                    <td><?= View::e($u->nome) ?><small><?= View::e($u->email) ?></small></td>
                    <td><?= View::e($u->login) ?></td>
                    <td><?= View::e($u->setor ?? '—') ?><small><?= View::e($u->cargo ?? '') ?></small></td>
                    <td><span class="etiqueta<?= $u->ehGestor() ? ' etiqueta-cobre' : '' ?>"><?= $u->ehGestor() ? 'Gestor' : 'Usuário' ?></span>
                        <?php if (!$u->ehGestor()): ?><small><?= count($u->permissoes()) ?> permissões</small><?php endif; ?></td>
                    <td><span class="etiqueta <?= $u->ativo ? 'etiqueta-ok' : 'etiqueta-off' ?>"><?= $u->ativo ? 'Ativo' : 'Desativado' ?></span></td>
                    <td><?= $u->ultimoAcessoEm ? View::e(date('d/m/Y H:i', strtotime($u->ultimoAcessoEm))) : '—' ?></td>
                    <td><a class="btn" href="<?= $base ?>/usuarios/<?= $u->id ?>"><?= Icone::svg('editar') ?> Editar</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
