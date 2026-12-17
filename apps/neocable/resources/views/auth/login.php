<?php use Neo\Core\View; $base = $config['base_path'] ?? ''; ?>
<h2>Entrar</h2>
<p class="sub">Acesse com seu usuário ou e-mail.</p>

<?php if (!empty($erro)): ?><div class="alerta alerta-erro" role="alert"><?= View::e($erro) ?></div><?php endif; ?>
<?php if (!empty($sucesso)): ?><div class="alerta alerta-ok" role="status"><?= View::e($sucesso) ?></div><?php endif; ?>

<form method="post" action="<?= $base ?>/login" novalidate>
    <?= $csrf ?>
    <div class="campo">
        <label for="identificador">Usuário ou e-mail</label>
        <input id="identificador" name="identificador" value="<?= View::e($identificador) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
    </div>
    <div class="campo">
        <label for="senha">Senha</label>
        <input id="senha" name="senha" type="password" autocomplete="current-password" required>
    </div>
    <button type="submit" class="btn btn-primario btn-bloco">Entrar</button>
</form>
<a class="link-auth" href="<?= $base ?>/esqueci-senha">Esqueci minha senha</a>
