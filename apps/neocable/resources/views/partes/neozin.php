<?php
/*
 * Neozin: botao flutuante + painel de conversa + tutorial (neo.js).
 * As respostas vem de POST /assistente (JSON) e sao montadas no navegador
 * com textContent (nada de HTML vindo do servidor).
 */
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Assistente;

$nzSugestoes = (new Assistente($usuario))->sugestoesIniciais();
?>
<?php require __DIR__ . '/neozin-defs.php'; ?>
<div class="neozin" data-neozin data-url="<?= $base ?>/assistente" data-base="<?= $base ?>" data-usuario="<?= (int) $usuario->id ?>"
     data-nome="<?= View::e(explode(' ', trim($usuario->nome))[0]) ?>" data-sugestoes="<?= View::e(json_encode($nzSugestoes, JSON_UNESCAPED_UNICODE)) ?>">
    <button type="button" class="neozin-botao" data-neozin-abrir aria-label="Falar com o Neozin, o assistente" aria-expanded="false" title="Pergunte ao Neozin">
        <span class="neozin-aura" aria-hidden="true"></span>
        <?php $nzClasse = 'nz-grande'; require __DIR__ . '/neozin-robo.php'; ?>
        <span class="neozin-dica" data-neozin-dica hidden>Oi! Pergunte pra mim ⚡</span>
    </button>

    <section class="neozin-painel" data-neozin-painel role="dialog" aria-modal="false" aria-labelledby="neozin-titulo" hidden>
        <header class="neozin-topo">
            <span class="neozin-avatar"><?php $nzClasse = 'nz-pequeno'; require __DIR__ . '/neozin-robo.php'; ?></span>
            <div class="neozin-nome">
                <strong id="neozin-titulo">Neozin</strong>
                <small><i class="neozin-online" aria-hidden="true"></i> assistente da NeoCable</small>
            </div>
            <button type="button" class="botao-icone" data-neozin-tutorial title="Ver o tutorial do sistema" aria-label="Ver o tutorial do sistema"><?= Icone::svg('lampada') ?></button>
            <button type="button" class="botao-icone" data-neozin-limpar title="Nova conversa" aria-label="Nova conversa"><?= Icone::svg('recarregar') ?></button>
            <button type="button" class="botao-icone" data-neozin-fechar title="Fechar (Esc)" aria-label="Fechar"><?= Icone::svg('fechar') ?></button>
        </header>
        <div class="neozin-mensagens" data-neozin-mensagens aria-live="polite"></div>
        <div class="neozin-sugestoes" data-neozin-sugestoes></div>
        <form class="neozin-form" data-neozin-form autocomplete="off">
            <?= $csrf ?>
            <label class="sr-only" for="neozin-pergunta">Sua pergunta</label>
            <input id="neozin-pergunta" name="pergunta" maxlength="300" placeholder="Pergunte do seu jeito… ex.: maior cliente do mês" data-neozin-entrada>
            <button type="submit" class="neozin-enviar" aria-label="Enviar"><?= Icone::svg('enviar') ?></button>
        </form>
    </section>
</div>
