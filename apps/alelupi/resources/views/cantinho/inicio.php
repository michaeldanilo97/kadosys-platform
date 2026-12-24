<?php

use Alelupi\App;
use Alelupi\Sessao;

$amigo = App::conteudo('turma')[$perfil['avatar']] ?? App::conteudo('turma')['alelupi'];
// 3 estrelas por quiz, desenho, brincadeira e nivel de memoria e quebra-cabeca.
$maxEstrelas = (count(App::conteudo('quizzes')) + count(App::conteudo('desenhos')) + count(App::conteudo('brincadeiras')) + count(App::conteudo('amiguinho')['cuidados']) + 4) * 3;
?>
<section class="secao cantinho">
    <?php if ($novo): ?>
        <div class="confete" data-confete aria-hidden="true"></div>
        <p class="oba" role="status">Oba! Seu cantinho está pronto! <span aria-hidden="true">🎉</span></p>
    <?php endif; ?>
    <div class="cantinho-ola" style="--cor:<?= $amigo['cor'] ?>">
        <img class="pula" src="/assets/img/turma/<?= $amigo['img'] ?>-acenando.webp" alt="<?= App::e($amigo['nome']) ?>" width="200" height="240">
        <div>
            <h1 class="titulo-secao"><?= App::arcoiris('Oi, ' . $perfil['apelido'] . '!') ?></h1>
            <p class="secao-sub">Você tem <b><?= (int) $perfil['estrelas'] ?></b> de <?= $maxEstrelas ?> estrelas <span aria-hidden="true">⭐</span></p>
            <div class="barra-estrelas" role="progressbar" aria-valuemin="0" aria-valuemax="<?= $maxEstrelas ?>" aria-valuenow="<?= (int) $perfil['estrelas'] ?>"><span style="width:<?= min(100, round($perfil['estrelas'] / $maxEstrelas * 100)) ?>%"></span></div>
        </div>
    </div>

    <a class="ami-convite" href="/cantinho/amiguinho">
        <?php if ($amiguinho): $menor = min($amiguinho['comida'], $amiguinho['banho'], $amiguinho['sono'], $amiguinho['alegria']); ?>
            <span class="ami-convite-pet" data-ami-mini="<?= App::e(json_encode($amiguinho, JSON_UNESCAPED_UNICODE)) ?>"></span>
            <span><b><?= App::e($amiguinho['nome']) ?></b><span><?= $menor < 45 ? 'Quer um carinho seu! Vamos cuidar?' : 'Está feliz e quer brincar com você!' ?></span><span class="botao botao-verde">🐾 Visitar</span></span>
        <?php else: ?>
            <span class="ami-convite-pet" data-ami-mini="<?= App::e(json_encode(['especie' => 'cachorro', 'cor' => 0, 'roupa' => ['cabeca' => ['festa', 1], 'corpo' => ['camiseta', 4]]])) ?>"></span>
            <span><b>Escolha o seu amiguinho!</b><span>Dê um nome, vista, dê comidinha e banho.</span><span class="botao botao-verde">🐾 Quero o meu!</span></span>
        <?php endif; ?>
    </a>

    <h2 class="sub-secao centro">Do que vamos brincar?</h2>
    <div class="grade-jogos">
        <a class="jogo" href="/mapa" style="--cor:#19BFBF">
            <span class="jogo-emoji" aria-hidden="true">🗺️</span>
            <span class="jogo-nome">Mapa das histórias</span>
        </a>
        <?php foreach (App::conteudo('jogos') as $k => $j): ?>
            <?php if ($j['pronto']): ?>
                <a class="jogo" href="<?= App::e($j['url']) ?>" style="--cor:<?= $j['cor'] ?>">
                    <span class="jogo-emoji" aria-hidden="true"><?= $j['emoji'] ?></span>
                    <span class="jogo-nome"><?= App::e($j['nome']) ?></span>
                </a>
            <?php else: ?>
                <div class="jogo jogo-breve" style="--cor:<?= $j['cor'] ?>">
                    <span class="jogo-emoji" aria-hidden="true"><?= $j['emoji'] ?></span>
                    <span class="jogo-nome"><?= App::e($j['nome']) ?></span>
                    <span class="jogo-selo">Em breve!</span>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php foreach (App::conteudo('brincadeiras') as $k => $b): ?>
            <a class="jogo" href="/brincar/<?= $k ?>" style="--cor:<?= $b['cor'] ?>">
                <span class="jogo-emoji" aria-hidden="true"><?= $b['emoji'] ?></span>
                <span class="jogo-nome"><?= App::e($b['nome']) ?></span>
                <?php if (!empty($conquistas['brincar:' . $k])): ?><span class="jogo-selo"><?= str_repeat('⭐', (int) $conquistas['brincar:' . $k]) ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
        <a class="jogo" href="/videos" style="--cor:#A24BFF">
            <span class="jogo-emoji" aria-hidden="true">🎬</span>
            <span class="jogo-nome">Assistir vídeos</span>
        </a>
    </div>

    <div class="cantinho-sair">
        <form method="post" action="/sair"><?= Sessao::campoCsrf() ?><button class="botao botao-branco" type="submit"><span aria-hidden="true">👋</span> Sair</button></form>
        <details class="apagar">
            <summary>Para adultos: apagar este cantinho</summary>
            <form method="post" action="/cantinho/apagar">
                <?= Sessao::campoCsrf() ?>
                <p>Apaga o apelido, o amiguinho e todas as estrelas. Para confirmar, digite <b>APAGAR</b>.</p>
                <input name="confirmar" autocomplete="off" pattern="APAGAR" required aria-label="Digite APAGAR para confirmar">
                <button class="botao botao-vermelho" type="submit">Apagar meu cantinho</button>
            </form>
        </details>
    </div>
</section>
