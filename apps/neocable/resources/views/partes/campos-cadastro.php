<?php
use Neo\Core\View;
/** @var array<string, string> $valores nome, login, email, setor, cargo, telefone */
$v = static fn (string $c): string => View::e($valores[$c] ?? '');
?>
<div class="campo">
    <label for="nome">Nome completo</label>
    <input id="nome" name="nome" value="<?= $v('nome') ?>" maxlength="120" autocomplete="name" required>
</div>
<div class="campos-2">
    <div class="campo">
        <label for="login">Usuário de acesso</label>
        <input id="login" name="login" value="<?= $v('login') ?>" maxlength="60" pattern="[a-z0-9._\-]{3,60}" autocapitalize="none" spellcheck="false" autocomplete="username" required>
        <small>Letras minúsculas, números, ponto, hífen ou sublinhado.</small>
    </div>
    <div class="campo">
        <label for="email">E-mail</label>
        <input id="email" name="email" type="email" value="<?= $v('email') ?>" maxlength="190" autocomplete="email" required>
        <small>Usado para recuperar a senha.</small>
    </div>
</div>
<div class="campos-2">
    <div class="campo">
        <label for="setor">Setor</label>
        <select id="setor" name="setor" data-setor-select>
            <option value="">Escolha o setor</option>
            <?php foreach (\Neo\Core\Setores::LISTA as $s): ?><option value="<?= View::e($s) ?>"<?= ($valores['setor'] ?? '') === $s ? ' selected' : '' ?>><?= View::e($s) ?></option><?php endforeach; ?>
        </select>
        <small>O setor define quais acessos podem ser liberados.</small>
    </div>
    <div class="campo">
        <label for="cargo">Cargo</label>
        <input id="cargo" name="cargo" value="<?= $v('cargo') ?>" maxlength="80">
    </div>
</div>
<div class="campo">
    <label for="telefone">Telefone</label>
    <input id="telefone" name="telefone" type="tel" value="<?= $v('telefone') ?>" maxlength="30" autocomplete="tel">
</div>
