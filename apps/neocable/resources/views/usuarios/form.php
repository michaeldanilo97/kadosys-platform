<?php
use Neo\Core\Permissoes;
use Neo\Core\View;

$base = $config['base_path'] ?? '';
$editando = $editado !== null;
$valores = $editando ? $editado->cadastro() : [];
$perfil = $editando ? $editado->perfil : 'usuario';
?>
<form class="cartao" method="post" action="<?= $base ?>/usuarios<?= $editando ? '/' . $editado->id : '' ?>" data-perfil="<?= View::e($perfil) ?>" data-form-usuario data-setores="<?= View::e(json_encode(\Neo\Core\Setores::config(), JSON_UNESCAPED_UNICODE)) ?>">
    <?= $csrf ?>
    <h2><?= $editando ? 'Editar ' . View::e($editado->nome) : 'Novo usuário' ?></h2>
    <p class="sub">Toda alteração fica registrada no log de operações.</p>

    <p class="secao-form">Dados cadastrais</p>
    <?php require __DIR__ . '/../partes/campos-cadastro.php'; ?>

    <p class="secao-form">Acesso</p>
    <div class="campos-2">
        <div class="campo">
            <label for="perfil">Perfil</label>
            <select id="perfil" name="perfil" data-perfil-select>
                <option value="usuario"<?= $perfil === 'usuario' ? ' selected' : '' ?>>Usuário (acesso por permissão)</option>
                <option value="gestor"<?= $perfil === 'gestor' ? ' selected' : '' ?>>Gestor (acesso total)</option>
            </select>
        </div>
        <?php if ($editando): ?>
            <div class="campo">
                <label for="ativo">Situação</label>
                <select id="ativo" name="ativo">
                    <option value="1"<?= $editado->ativo ? ' selected' : '' ?>>Ativo</option>
                    <option value="0"<?= !$editado->ativo ? ' selected' : '' ?>>Desativado (não consegue entrar)</option>
                </select>
            </div>
        <?php endif; ?>
    </div>
    <div class="campos-2">
        <div class="campo">
            <label for="senha"><?= $editando ? 'Nova senha (deixe em branco para manter)' : 'Senha inicial' ?></label>
            <input id="senha" name="senha" type="password" autocomplete="new-password" minlength="8"<?= $editando ? '' : ' required' ?>>
            <small>Mínimo de 8 caracteres, com letras e números.</small>
        </div>
        <div class="campo">
            <label for="senha_confirmacao">Confirme a senha</label>
            <input id="senha_confirmacao" name="senha_confirmacao" type="password" autocomplete="new-password" minlength="8"<?= $editando ? '' : ' required' ?>>
        </div>
    </div>

    <p class="secao-form">Permissões</p>
    <div class="alerta alerta-info aviso-gestor">O gestor tem acesso a tudo, inclusive usuários e log. As permissões abaixo valem só para o perfil Usuário.</div>
    <div class="setor-acesso" data-setor-info>
        <p><strong data-setor-nome>Escolha o setor</strong> <span class="sub" data-setor-resumo>para ver o que pode ser liberado.</span></p>
        <button type="button" class="btn btn-pequeno" data-setor-pacote>Marcar o pacote padrão do setor</button>
        <a class="btn btn-pequeno" href="<?= $base ?>/usuarios/setores">Ajustar acessos dos setores</a>
    </div>
    <div class="permissoes">
        <?php foreach (Permissoes::CATALOGO as $grupo => $itens): ?>
            <fieldset>
                <legend><?= View::e($grupo) ?></legend>
                <?php foreach ($itens as $chave => $descricao): ?>
                    <label class="check" data-permissao="<?= View::e($chave) ?>">
                        <input type="checkbox" name="permissoes[]" value="<?= View::e($chave) ?>"<?= in_array($chave, $permissoesMarcadas, true) ? ' checked' : '' ?>>
                        <span><?= View::e($descricao) ?></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
        <?php endforeach; ?>
    </div>

    <div class="form-acoes">
        <a class="btn" href="<?= $base ?>/usuarios">Cancelar</a>
        <button type="submit" class="btn btn-primario"><?= $editando ? 'Salvar alterações' : 'Criar usuário' ?></button>
    </div>
</form>
