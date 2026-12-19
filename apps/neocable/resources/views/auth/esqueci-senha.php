<?php use Neo\Core\View; $base = $config['base_path'] ?? ''; ?>
<h2>Recuperar senha</h2>
<p class="sub">Informe seu usuário ou e-mail. Enviaremos um link para o e-mail cadastrado.</p>

<?php if (!empty($status)): ?><div class="alerta alerta-info" role="status"><?= View::e($status) ?></div><?php endif; ?>

<form data-auth-form method="post" action="<?= $base ?>/esqueci-senha">
    <?= $csrf ?>
    <div class="campo">
        <label for="identificador">Usuário ou e-mail</label>
        <input id="identificador" name="identificador" autocomplete="username" autocapitalize="none" required autofocus>
    </div>
    <button type="submit" class="btn btn-primario btn-bloco btn-energia">Enviar link</button>
</form>
<a class="link-auth" href="<?= $base ?>/login">Voltar para o login</a>
