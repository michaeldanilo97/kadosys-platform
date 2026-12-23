<?php

use Alelupi\App;
use Alelupi\Sessao;
?>
<section class="secao porta">
    <div class="porta-caixa">
        <img class="porta-mascote pula" src="/assets/img/turma/alelupi-acenando.webp" alt="" width="240" height="160">
        <h1 class="titulo-secao"><?= App::arcoiris('Meu cantinho') ?></h1>
        <p class="secao-sub">Entre para jogar e juntar estrelas!</p>
        <?php if (!empty($erro)): ?><p class="erro-balao" role="alert"><span aria-hidden="true">🙈</span> <?= App::e($erro) ?></p><?php endif; ?>
        <form method="post" action="/entrar" class="form-crianca" data-form-senha>
            <?= Sessao::campoCsrf() ?>
            <div class="campo-grande">
                <label for="apelido"><span class="passo-num">1</span> Qual é o seu apelido?</label>
                <input id="apelido" name="apelido" maxlength="20" autocomplete="username" autocapitalize="words" required value="<?= App::e($apelido ?? '') ?>" placeholder="Ex.: Leãozinho">
            </div>
            <?= \Alelupi\View::parcial('_senha', ['rotulo' => 'Toque nas suas 4 figurinhas']) ?>
            <button class="botao botao-grande botao-verde botao-largo" type="submit" data-enviar disabled><span aria-hidden="true">🚀</span> Entrar!</button>
        </form>
        <p class="porta-outra">Primeira vez aqui? <a class="botao botao-roxo" href="/criar"><span aria-hidden="true">✨</span> Criar meu cantinho</a></p>
    </div>
</section>
