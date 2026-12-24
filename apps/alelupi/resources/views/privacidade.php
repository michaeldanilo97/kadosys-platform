<?php

use Alelupi\App;
?>
<section class="secao cabeca">
    <h1 class="titulo-secao"><?= App::arcoiris('Privacidade') ?></h1>
</section>
<section class="secao secao-branca texto-corrido">
    <div class="caixa caixa-larga">
        <p>O site do <?= App::e(App::config('nome')) ?> foi feito para crianças e respeita o Estatuto da Criança e do Adolescente e a Lei Geral de Proteção de Dados (LGPD).</p>
        <h2>O que guardamos</h2>
        <ul>
            <li>Na área das crianças: só o <b>apelido</b>, o <b>personagem escolhido</b>, a <b>senha de figurinhas</b> (guardada de forma cifrada) as <b>estrelas</b> ganhas nos jogos e o <b>amiguinho</b> (bichinho, nome dele, roupas e cuidados).</li>
            <li>Não pedimos nome completo, e-mail, telefone, endereço, idade, foto nem localização.</li>
            <li>Um cookie de sessão mantém a criança conectada enquanto joga. Não usamos cookies de propaganda nem rastreadores.</li>
            <li>O fundo, o ponteiro do mouse, o som e as estrelas escondidas que a criança escolhe ou acha ficam só no próprio aparelho. As histórias já assistidas e o desenho do Estúdio também. Os nomes digitados no Bolo de aniversário e no cartão não são enviados nem guardados.</li>
        </ul>
        <h2>Contato de adultos</h2>
        <p>Na página Contato e parcerias, pedimos nome, e-mail e, se quiser, empresa e telefone. Esses dados servem só para responder a mensagem e podem ser apagados a qualquer momento: basta pedir pelo mesmo canal.</p>
        <h2>Vídeos</h2>
        <p>Os vídeos tocam pelo modo de privacidade reforçada do YouTube (youtube-nocookie.com). O YouTube só é carregado quando alguém toca para assistir.</p>
        <h2>Autorização e exclusão</h2>
        <p>O cantinho só é criado com a autorização de um adulto responsável. No próprio cantinho há o botão “Apagar meu cantinho”, que apaga o apelido, o amiguinho e todas as estrelas na hora.</p>
        <p class="dica">Dica para os pais: escolham um apelido que não seja o nome completo da criança.</p>
    </div>
</section>
