<?php use Neo\Core\View; $base = $config['base_path'] ?? ''; $valores = $dados; ?>
<h2>Instalação</h2>
<p class="sub">Cria as tabelas no banco e o primeiro <strong>gestor</strong>. Esta tela some depois de usada.</p>

<?php if (!empty($erro)): ?><div class="alerta alerta-erro" role="alert"><?= View::e($erro) ?></div><?php endif; ?>

<form method="post" action="<?= $base ?>/instalacao">
    <?= $csrf ?>
    <div class="campo">
        <label for="token">Token de instalação</label>
        <input id="token" name="token" type="password" autocomplete="off" required>
        <small>O mesmo definido em config/app.local.php no servidor.</small>
    </div>
    <p class="secao-form">Primeiro gestor</p>
    <?php require __DIR__ . '/../partes/campos-cadastro.php'; ?>
    <div class="campos-2">
        <div class="campo">
            <label for="senha">Senha</label>
            <input id="senha" name="senha" type="password" autocomplete="new-password" minlength="8" required>
        </div>
        <div class="campo">
            <label for="senha_confirmacao">Confirme a senha</label>
            <input id="senha_confirmacao" name="senha_confirmacao" type="password" autocomplete="new-password" minlength="8" required>
        </div>
    </div>
    <button type="submit" class="btn btn-primario btn-bloco">Instalar e entrar</button>
</form>
