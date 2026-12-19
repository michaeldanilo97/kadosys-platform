<?php use Neo\Core\View; $base = $config['base_path'] ?? ''; ?>
<h2>Criar nova senha</h2>
<p class="sub">Mínimo de 8 caracteres, com letras e números.</p>

<?php if (!empty($erro)): ?><div class="alerta alerta-erro" role="alert"><?= View::e($erro) ?></div><?php endif; ?>

<form data-auth-form method="post" action="<?= $base ?>/redefinir-senha/<?= View::e($token) ?>">
    <?= $csrf ?>
    <div class="campo">
        <label for="senha">Nova senha</label>
        <input id="senha" name="senha" type="password" autocomplete="new-password" minlength="8" required autofocus>
    </div>
    <div class="campo">
        <label for="senha_confirmacao">Confirme a nova senha</label>
        <input id="senha_confirmacao" name="senha_confirmacao" type="password" autocomplete="new-password" minlength="8" required>
    </div>
    <button type="submit" class="btn btn-primario btn-bloco btn-energia">Salvar nova senha</button>
</form>
