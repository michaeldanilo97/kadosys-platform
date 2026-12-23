<?php

use Alelupi\App;
use Alelupi\Sessao;

$v = ($v ?? []) + ['apelido' => '', 'avatar' => 'alelupi'];
?>
<section class="secao porta">
    <div class="porta-caixa porta-larga">
        <h1 class="titulo-secao"><?= App::arcoiris('Criar meu cantinho') ?></h1>
        <p class="secao-sub">Escolha um amigo, um apelido e uma senha de figurinhas.</p>
        <?php if (!empty($erro)): ?><p class="erro-balao" role="alert"><span aria-hidden="true">🙈</span> <?= App::e($erro) ?></p><?php endif; ?>
        <form method="post" action="/criar" class="form-crianca" data-form-senha>
            <?= Sessao::campoCsrf() ?>
            <fieldset class="escolha-amigo">
                <legend><span class="passo-num">1</span> Quem vai ser o seu amigo?</legend>
                <div class="amigos-opcoes">
                    <?php foreach (App::conteudo('turma') as $k => $t): ?>
                        <label class="amigo-opcao" style="--cor:<?= $t['cor'] ?>">
                            <input type="radio" name="avatar" value="<?= $k ?>"<?= $v['avatar'] === $k ? ' checked' : '' ?> data-nome="<?= App::e($t['nome']) ?>">
                            <img src="/assets/img/turma/<?= $t['img'] ?>-alegre.webp" alt="" loading="lazy">
                            <span><?= App::e($t['nome']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div class="campo-grande">
                <label for="apelido"><span class="passo-num">2</span> Invente um apelido</label>
                <input id="apelido" name="apelido" maxlength="20" minlength="3" autocomplete="off" autocapitalize="words" required value="<?= App::e($v['apelido']) ?>" placeholder="Ex.: Estrelinha">
                <small>Não use o seu nome completo. De 3 a 20 letras ou números.</small>
            </div>
            <?= str_replace('passo-num">2', 'passo-num">3', \Alelupi\View::parcial('_senha', ['rotulo' => 'Escolha 4 figurinhas para a sua senha'])) ?>
            <p class="dica">Peça para um adulto anotar a sua senha de figurinhas! <span aria-hidden="true">📝</span></p>
            <label class="check-adulto">
                <input type="checkbox" name="responsavel" value="1" required>
                <span>Sou pai, mãe ou responsável e autorizo a criança a usar o site. Li a <a href="/privacidade" target="_blank">política de privacidade</a>.</span>
            </label>
            <button class="botao botao-grande botao-verde botao-largo" type="submit" data-enviar disabled><span aria-hidden="true">🎉</span> Criar meu cantinho!</button>
        </form>
        <p class="porta-outra">Já tem cantinho? <a class="botao botao-azul" href="/entrar">Entrar</a></p>
    </div>
</section>
