<?php

use Alelupi\App;
use Alelupi\Perfil;
?>
<fieldset class="senha" data-senha data-tamanho="<?= Perfil::TAM_SENHA ?>">
    <legend><span class="passo-num">2</span> <?= App::e($rotulo) ?></legend>
    <div class="senha-casas" aria-live="polite">
        <?php for ($i = 0; $i < Perfil::TAM_SENHA; $i++): ?><span class="senha-casa" data-casa></span><?php endfor; ?>
        <button type="button" class="senha-apagar" data-senha-apagar aria-label="Apagar a última figurinha">⌫</button>
    </div>
    <div class="senha-figuras">
        <?php foreach (Perfil::FIGURAS as $k => [$emoji, $nomeFig]): ?>
            <button type="button" class="figura" data-figura="<?= $k ?>" data-nome="<?= App::e($nomeFig) ?>" aria-label="<?= App::e($nomeFig) ?>"><?= $emoji ?></button>
        <?php endforeach; ?>
    </div>
    <input type="hidden" name="senha" value="" data-senha-valor>
</fieldset>
