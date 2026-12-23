<?php

use Alelupi\App;
use Alelupi\Youtube;

$c = App::config('contato');
$wa = preg_replace('/\D+/', '', (string) $c['whatsapp']);
?>
<section class="secao cabeca">
    <h1 class="titulo-secao"><?= App::arcoiris('Para pais e igrejas') ?></h1>
    <p class="secao-sub"><?= App::e(App::config('slogan')) ?></p>
</section>

<section class="secao secao-branca texto-corrido">
    <div class="colunas">
        <article class="caixa">
            <h2><span aria-hidden="true">🎵</span> O que é o Alelupi</h2>
            <p>Um canal infantil no YouTube que conta as histórias da Bíblia, na ordem, com uma música e uma animação para cada história. Os vídeos são coloridos, com músicas fáceis de cantar, a letra na tela e gestos para a criança imitar.</p>
        </article>
        <article class="caixa">
            <h2><span aria-hidden="true">⛪</span> Para igrejas e escolas dominicais</h2>
            <p>Cada vídeo é uma história completa, com a referência bíblica. Dá para usar na abertura da aula, cantar junto e, depois, conversar com as crianças com as perguntas do quiz.</p>
        </article>
        <article class="caixa">
            <h2><span aria-hidden="true">🎮</span> Área das crianças</h2>
            <p>As crianças criam um cantinho só com um apelido, um personagem e uma senha de figurinhas. Não pedimos nome, e-mail, idade nem foto. Um adulto autoriza na criação e pode apagar o cantinho quando quiser.</p>
        </article>
    </div>

    <h2 class="sub-secao">Histórias do canal</h2>
    <ol class="lista-historias">
        <?php foreach (App::conteudo('videos') as $n => $v): ?>
            <li><b><?= App::e($v['historia']) ?></b> · música “<?= App::e($v['musica']) ?>” <span class="selo-biblia">📖 <?= App::e($v['biblia']) ?></span></li>
        <?php endforeach; ?>
    </ol>

    <h2 class="sub-secao">Fale com a gente</h2>
    <p>Igrejas, escolas, empresas e imprensa: use a página <a href="/contato">Contato e parcerias</a>.</p>
    <div class="botoes">
        <a class="botao botao-verde" href="/contato">🤝 Contato e parcerias</a>
        <a class="botao botao-yt" href="<?= App::e(Youtube::urlCanal()) ?>" target="_blank" rel="noopener">▶ YouTube</a>
        <?php if ($c['email'] !== ''): ?><a class="botao botao-roxo" href="mailto:<?= App::e($c['email']) ?>">✉️ <?= App::e($c['email']) ?></a><?php endif; ?>
        <?php if ($wa !== ''): ?><a class="botao botao-verde" href="https://wa.me/<?= $wa ?>" target="_blank" rel="noopener">💬 WhatsApp</a><?php endif; ?>
        <?php if ($c['instagram'] !== ''): ?><a class="botao botao-rosa" href="<?= App::e($c['instagram']) ?>" target="_blank" rel="noopener">📸 Instagram</a><?php endif; ?>
        <?php if ($c['tiktok'] !== ''): ?><a class="botao botao-azul" href="<?= App::e($c['tiktok']) ?>" target="_blank" rel="noopener">🎵 TikTok</a><?php endif; ?>
    </div>
</section>
