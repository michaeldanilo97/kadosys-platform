<?php

use Alelupi\App;
use Alelupi\View;

$c = App::conteudo('amiguinho');
$dados = ['pet' => $amiguinho, 'estrelas' => (int) $perfil['estrelas'], 'especies' => $c['especies'], 'cores' => $c['cores'], 'roupas' => $c['roupas']];
?>
<section class="secao">
    <?= View::parcial('cantinho/_topo', ['perfil' => $perfil, 'voltar' => '/cantinho']) ?>
    <h1 class="titulo-secao centro"><?= App::arcoiris('Meu amiguinho') ?></h1>
    <div class="ami" data-ami="<?= App::e(json_encode($dados, JSON_UNESCAPED_UNICODE)) ?>"></div>
    <noscript><p class="aviso-leve">Para cuidar do amiguinho, ative o JavaScript do navegador.</p></noscript>
</section>
