<?php
use Neo\Core\Avatar;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Lembrete;
use Neo\Models\Tarefa;

$base = $config['base_path'] ?? '';
$v = static fn (string $campo) => View::e($form[$campo] ?? $usuario->{$campo} ?? '');
$abertas = Tarefa::contarAbertas($usuario->id);
$proximos = Lembrete::proximos($usuario->id, 3);
?>
<section class="perfil-hero">
    <div class="perfil-foto">
        <?= Avatar::html($base, $usuario->nome, $usuario->foto, 'avatar avatar-xl') ?>
        <form method="post" action="<?= $base ?>/perfil/foto" enctype="multipart/form-data" class="perfil-foto-form">
            <?= $csrf ?>
            <label class="perfil-foto-trocar" title="Trocar foto"><?= Icone::svg('editar') ?><span class="sr-only">Trocar foto</span>
                <input type="file" name="foto" accept="image/jpeg,image/png,image/webp" data-enviar-ao-mudar hidden></label>
            <noscript><button class="btn btn-pequeno" type="submit">Enviar</button></noscript>
        </form>
    </div>
    <div class="perfil-identidade">
        <span class="sobretitulo"><?= $usuario->ehGestor() ? 'Gestor' : 'Usuário' ?></span>
        <h2><?= View::e($usuario->nome) ?></h2>
        <p><?= View::e(implode(' · ', array_filter([$usuario->cargo, $usuario->setor]))) ?: 'Complete seu cargo abaixo' ?></p>
        <div class="perfil-chips">
            <span class="chip"><?= Icone::svg('usuarios') ?> <?= View::e($usuario->login) ?></span>
            <span class="chip"><?= Icone::svg('nota') ?> <?= View::e($usuario->email) ?></span>
            <?php if ($usuario->ramal): ?><span class="chip"><?= Icone::svg('info') ?> Ramal <?= View::e($usuario->ramal) ?></span><?php endif; ?>
        </div>
        <?php if ($usuario->foto): ?>
            <form method="post" action="<?= $base ?>/perfil/foto/remover" class="perfil-remover"><?= $csrf ?><button class="btn-texto" type="submit">Remover foto</button></form>
        <?php endif; ?>
    </div>
    <div class="perfil-resumo">
        <a href="<?= $base ?>/equipe/tarefas" class="perfil-num"><strong><?= $abertas ?></strong><span>tarefa<?= $abertas === 1 ? '' : 's' ?> em aberto</span></a>
        <a href="<?= $base ?>/equipe/calendario" class="perfil-num"><strong><?= count($proximos) ?></strong><span>próximo<?= count($proximos) === 1 ? '' : 's' ?> lembrete<?= count($proximos) === 1 ? '' : 's' ?></span></a>
    </div>
</section>

<div class="duas-colunas perfil-colunas">
    <section class="cartao">
        <h2>Dados de trabalho</h2>
        <p class="sub">Aparecem para a equipe no bate-papo e na lista de pessoas. Nome, usuário, e-mail e setor são alterados pelo gestor.</p>
        <form method="post" action="<?= $base ?>/perfil">
            <?= $csrf ?>
            <div class="campos-2">
                <div class="campo"><label>Setor</label><input value="<?= View::e($usuario->setor ?? 'Sem setor') ?>" disabled title="O setor define os seus acessos: só o gestor altera"><small>Definido pelo gestor (controla os seus acessos).</small></div>
                <div class="campo"><label for="cargo">Cargo</label><input id="cargo" name="cargo" maxlength="80" value="<?= $v('cargo') ?>"></div>
            </div>
            <div class="campos-2">
                <div class="campo"><label for="telefone">Telefone de trabalho</label><input id="telefone" name="telefone" maxlength="30" value="<?= $v('telefone') ?>" inputmode="tel"></div>
                <div class="campo"><label for="ramal">Ramal</label><input id="ramal" name="ramal" maxlength="20" value="<?= $v('ramal') ?>"></div>
            </div>
            <div class="campo"><label for="sobre">Sobre mim</label><textarea id="sobre" name="sobre" maxlength="500" rows="3" placeholder="O que você faz, carteira que atende, horários…"><?= $v('sobre') ?></textarea></div>
            <label class="check"><input type="hidden" name="email_lembretes" value="0"><input type="checkbox" name="email_lembretes" value="1"<?= $usuario->emailLembretes ? ' checked' : '' ?>> <span>Receber por e-mail as tarefas que chegarem para mim, os lembretes na hora marcada e os prazos que estão vencendo</span></label>
            <div class="form-acoes"><button type="submit" class="btn btn-primario"><?= Icone::svg('check') ?> Salvar perfil</button></div>
        </form>
    </section>

    <div>
        <section class="cartao">
            <h2>Próximos lembretes</h2>
            <?php if ($proximos === []): ?>
                <p class="vazio-texto">Nenhum lembrete agendado. <a href="<?= $base ?>/equipe/calendario">Abrir o calendário</a></p>
            <?php else: ?>
                <ul class="lista-lembretes">
                    <?php foreach ($proximos as $l): ?>
                        <li><span class="lembrete-quando"><?= View::e(date('d/m H:i', strtotime($l['quando']))) ?></span><span><?= View::e($l['titulo']) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="cartao">
            <h2>Trocar senha</h2>
            <form method="post" action="<?= $base ?>/perfil/senha">
                <?= $csrf ?>
                <div class="campo"><label for="senha_atual">Senha atual</label><input id="senha_atual" name="senha_atual" type="password" autocomplete="current-password" required></div>
                <div class="campos-2">
                    <div class="campo"><label for="senha">Nova senha</label><input id="senha" name="senha" type="password" autocomplete="new-password" minlength="8" required></div>
                    <div class="campo"><label for="senha_confirmacao">Confirme</label><input id="senha_confirmacao" name="senha_confirmacao" type="password" autocomplete="new-password" minlength="8" required></div>
                </div>
                <div class="form-acoes"><button type="submit" class="btn">Trocar senha</button></div>
            </form>
        </section>
    </div>
</div>
