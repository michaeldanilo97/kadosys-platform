<?php use Neo\Core\View; $base = $config['base_path'] ?? ''; ?>
<span class="auth-saudacao" data-saudacao>Bem-vindo</span>
<h2>Entrar</h2>
<p class="sub">Acesse com seu usuário ou e-mail.</p>

<?php if (!empty($erro)): ?><div class="alerta alerta-erro" role="alert"><?= View::e($erro) ?></div><?php endif; ?>
<?php if (!empty($sucesso)): ?><div class="alerta alerta-ok" role="status"><?= View::e($sucesso) ?></div><?php endif; ?>

<form method="post" action="<?= $base ?>/login" novalidate data-auth-form data-conectar>
    <?= $csrf ?>
    <div class="campo">
        <label for="identificador">Usuário ou e-mail</label>
        <input id="identificador" name="identificador" value="<?= View::e($identificador) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
    </div>
    <div class="campo">
        <label for="senha">Senha</label>
        <div class="campo-senha">
            <input id="senha" name="senha" type="password" autocomplete="current-password" required>
            <button type="button" class="ver-senha" data-ver-senha aria-label="Mostrar senha" aria-pressed="false">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path class="risco" d="M4 4l16 16"/></svg>
            </button>
        </div>
        <small class="aviso-caps" data-aviso-caps hidden>Caps Lock ligado</small>
    </div>
    <label class="check manter-conectado"><input type="checkbox" name="manter_conectado" value="1"<?= !empty($manterConectado) ? ' checked' : '' ?>> <span>Manter conectado neste aparelho <small>(30 dias; não use em computador compartilhado)</small></span></label>
    <button type="submit" class="btn btn-primario btn-bloco btn-energia"><span>Entrar</span></button>
</form>
<a class="link-auth" href="<?= $base ?>/esqueci-senha">Esqueci minha senha</a>
