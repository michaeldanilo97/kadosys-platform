<?php

use Alelupi\App;
use Alelupi\Sessao;
?>
<section class="secao porta">
    <div class="porta-caixa admin-caixa">
        <h1 class="titulo-secao"><?= App::arcoiris('Painel do canal') ?></h1>
        <?php if (!empty($erro)): ?><p class="erro-balao" role="alert"><?= App::e($erro) ?></p><?php endif; ?>
        <form method="post" action="/admin/entrar" class="form-contato">
            <?= Sessao::campoCsrf() ?>
            <div class="campo"><label for="a-senha">Senha</label><input id="a-senha" name="senha" type="password" autocomplete="current-password" required autofocus></div>
            <button class="botao botao-grande botao-roxo" type="submit">Entrar</button>
        </form>
    </div>
</section>
