<?php

use Alelupi\App;

$amigo = App::conteudo('turma')[$perfil['avatar']] ?? App::conteudo('turma')['alelupi'];
?>
<div class="cantinho-topo" style="--cor:<?= $amigo['cor'] ?>">
    <?php if (!empty($voltar)): ?><a class="botao botao-branco voltar" href="<?= App::e($voltar) ?>"><span aria-hidden="true">⬅</span> Voltar</a><?php endif; ?>
    <img src="/assets/img/turma/<?= $amigo['img'] ?>-acenando.webp" alt="" width="90" height="110">
    <p>Oi, <b><?= App::e($perfil['apelido']) ?></b>!</p>
    <p class="placar" aria-label="<?= (int) $perfil['estrelas'] ?> estrelas"><span aria-hidden="true">⭐</span> <b data-total-estrelas><?= (int) $perfil['estrelas'] ?></b></p>
</div>
