<?php use Neo\Core\View; $base = $config['base_path'] ?? ''; ?>
<section class="cartao" style="max-width:640px">
    <h2>Minha conta</h2>
    <p class="sub"><?= View::e($usuario->nome) ?> · usuário <strong><?= View::e($usuario->login) ?></strong><?= $usuario->setor ? ' · ' . View::e($usuario->setor) : '' ?></p>
    <form method="post" action="<?= $base ?>/perfil/senha">
        <?= $csrf ?>
        <div class="campo">
            <label for="senha_atual">Senha atual</label>
            <input id="senha_atual" name="senha_atual" type="password" autocomplete="current-password" required>
        </div>
        <div class="campos-2">
            <div class="campo">
                <label for="senha">Nova senha</label>
                <input id="senha" name="senha" type="password" autocomplete="new-password" minlength="8" required>
            </div>
            <div class="campo">
                <label for="senha_confirmacao">Confirme a nova senha</label>
                <input id="senha_confirmacao" name="senha_confirmacao" type="password" autocomplete="new-password" minlength="8" required>
            </div>
        </div>
        <div class="form-acoes"><button type="submit" class="btn btn-primario">Trocar senha</button></div>
    </form>
</section>
