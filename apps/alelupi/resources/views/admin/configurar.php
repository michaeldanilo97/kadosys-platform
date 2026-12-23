<?php

use Alelupi\App;
use Alelupi\Sessao;
?>
<section class="secao porta">
    <div class="porta-caixa porta-larga admin-caixa">
        <h1 class="titulo-secao"><?= App::arcoiris('Painel do canal') ?></h1>
        <?php if ($hashNovo !== null): ?>
            <p><b>Quase pronto!</b> No cPanel, abra o Gerenciador de Arquivos, vá em <code>public_html/apps/alelupi/config</code> e crie o arquivo <code>app.local.php</code> com este conteúdo:</p>
            <pre class="codigo" data-copiar><?= App::e("<?php\nreturn [\n    'admin' => ['senha_hash' => '" . $hashNovo . "'],\n];\n") ?></pre>
            <p class="dica">Se o arquivo já existir, acrescente só a linha <code>'admin' => [...]</code> dentro do <code>return [ ... ]</code>. A senha em si não fica guardada em lugar nenhum: só esta versão cifrada.</p>
            <p><a class="botao botao-roxo" href="/admin">Já criei, entrar</a></p>
        <?php else: ?>
            <p>Para ler as mensagens de contato, crie a senha do painel. O site mostra uma linha cifrada para você colar no servidor.</p>
            <?php if (!empty($erro)): ?><p class="erro-balao" role="alert"><?= App::e($erro) ?></p><?php endif; ?>
            <form method="post" action="/admin/configurar" class="form-contato">
                <?= Sessao::campoCsrf() ?>
                <div class="campo"><label for="a-senha">Nova senha (mínimo 10 caracteres)</label><input id="a-senha" name="senha" type="password" minlength="10" autocomplete="new-password" required></div>
                <div class="campo"><label for="a-conf">Repita a senha</label><input id="a-conf" name="confirmar" type="password" minlength="10" autocomplete="new-password" required></div>
                <button class="botao botao-grande botao-verde" type="submit">Gerar linha de configuração</button>
            </form>
        <?php endif; ?>
    </div>
</section>
