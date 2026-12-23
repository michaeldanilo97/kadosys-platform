<?php

use Alelupi\App;
use Alelupi\Sessao;

$assuntos = App::conteudo('assuntos');
?>
<section class="secao">
    <div class="secao-topo">
        <h1 class="titulo-secao"><?= App::arcoiris('Mensagens') ?></h1>
        <form method="post" action="/admin/sair"><?= Sessao::campoCsrf() ?><button class="botao botao-branco" type="submit">Sair</button></form>
    </div>
    <p class="secao-sub"><?= count($mensagens) ?> mensagem(ns) · <b><?= $naoLidas ?></b> nova(s)</p>
    <?php if (!$mensagens): ?>
        <div class="caixa centro">Nenhuma mensagem ainda. Quando alguém usar a página <a href="/contato">Contato</a>, ela aparece aqui.</div>
    <?php endif; ?>
    <div class="lista-mensagens">
        <?php foreach ($mensagens as $m): $nova = $m['lida_em'] === null; ?>
            <article class="mensagem<?= $nova ? ' nova' : '' ?>" id="m<?= (int) $m['id'] ?>">
                <header>
                    <span class="selo-biblia"><?= App::e($assuntos[$m['assunto']] ?? $m['assunto']) ?></span>
                    <?php if ($nova): ?><span class="selo-nova">Nova</span><?php endif; ?>
                    <time datetime="<?= App::e($m['criado_em']) ?>"><?= App::e(date('d/m/Y H:i', strtotime($m['criado_em']))) ?></time>
                </header>
                <h2><?= App::e($m['nome']) ?><?= $m['empresa'] ? ' · ' . App::e($m['empresa']) : '' ?></h2>
                <p class="mensagem-contatos">
                    <a href="mailto:<?= App::e($m['email']) ?>?subject=<?= rawurlencode('Re: contato Alelupi') ?>">✉️ <?= App::e($m['email']) ?></a>
                    <?php if ($m['telefone']): $wa = preg_replace('/\D+/', '', $m['telefone']); ?>
                        · <a href="https://wa.me/<?= strlen($wa) <= 11 ? '55' . $wa : $wa ?>" target="_blank" rel="noopener">💬 <?= App::e($m['telefone']) ?></a>
                    <?php endif; ?>
                </p>
                <p class="mensagem-texto"><?= nl2br(App::e($m['mensagem'])) ?></p>
                <div class="botoes">
                    <form method="post" action="/admin/mensagem"><?= Sessao::campoCsrf() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                        <button class="botao botao-azul" name="acao" value="<?= $nova ? 'lida' : 'nao_lida' ?>"><?= $nova ? '✔ Marcar como lida' : 'Marcar como nova' ?></button></form>
                    <form method="post" action="/admin/mensagem" data-confirmar="Apagar esta mensagem?"><?= Sessao::campoCsrf() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                        <button class="botao botao-vermelho" name="acao" value="apagar">🗑 Apagar</button></form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>
