<?php

use Alelupi\App;
use Alelupi\Youtube;

$videos = App::conteudo('videos');
$icones = App::conteudo('icones');
$total = count($videos);
// Trilha em curva: cada parada fica em (x%, y px); o desenho do caminho usa os mesmos pontos.
$passo = 170;
$ponto = static fn (int $i): array => [round(50 + 33 * sin($i * 0.95), 2), 100 + $i * $passo];
$altura = 100 + ($total + 1) * $passo;
$d = '';

for ($i = 0; $i <= $total; $i++) {
    [$x, $y] = $ponto($i);

    if ($i === 0) {
        $d = "M $x $y";
        continue;
    }

    [$xa, $ya] = $ponto($i - 1);
    $m = ($y + $ya) / 2;
    $d .= " C $xa $m $x $m $x $y";
}
?>
<section class="secao cabeca">
    <h1 class="titulo-secao"><?= App::arcoiris('O caminho das histórias') ?></h1>
    <p class="secao-sub">Você já passou por <b data-mapa-conta>0</b> de <?= $total ?> histórias. Assista ou acerte o quiz para andar!</p>
    <p><button type="button" class="botao botao-grande botao-verde" data-mapa-ir><span aria-hidden="true">🏃</span> Continuar o caminho</button></p>
</section>
<section class="secao">
    <div class="mapa" data-mapa style="height:<?= $altura ?>px">
        <svg class="mapa-trilha" viewBox="0 0 100 <?= $altura ?>" preserveAspectRatio="none" aria-hidden="true"><path class="t1" d="<?= $d ?>"/><path class="t2" d="<?= $d ?>"/><path class="t3" d="<?= $d ?>"/></svg>
        <?php $i = 0; foreach ($videos as $n => $v): [$x, $y] = $ponto($i); $i++; $est = (int) ($conquistas['quiz:' . $n] ?? 0);
            $info = ['n' => $n, 'nome' => $v['historia'], 'musica' => $v['musica'], 'biblia' => $v['biblia'], 'img' => '/assets/img/videos/' . $v['imagem'],
                'video' => $ids[$n]['id'] ?? null, 'titulo' => $ids[$n]['titulo'] ?? $v['musica'], 'busca' => Youtube::urlCanal() . '/search?query=' . rawurlencode($v['musica']),
                'quiz' => isset(App::conteudo('quizzes')[$n]) ? '/cantinho/quiz/' . $n : null]; ?>
            <button type="button" class="parada" style="left:<?= $x ?>%;top:<?= $y ?>px" data-parada="<?= $n ?>" data-estrelas="<?= $est ?>" data-info="<?= App::e(json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
                <span class="parada-foto"><img src="/assets/img/videos/<?= App::e($v['imagem']) ?>" alt="" loading="lazy" width="640" height="360"></span>
                <span class="parada-num"><?= $n ?></span>
                <span class="parada-certo" aria-hidden="true">✔</span>
                <span class="parada-nome"><?= App::e($v['historia']) ?><?php if ($est): ?> <span aria-label="<?= $est ?> estrelas"><?= str_repeat('⭐', $est) ?></span><?php endif; ?></span>
            </button>
            <span class="mapa-enfeite" style="left:<?= $x > 50 ? 12 : 88 ?>%;top:<?= $y + 20 ?>px;--d:<?= $i % 5 ?>s" aria-hidden="true"><?= $icones[$n] ?? '⭐' ?></span>
        <?php endforeach; [$x, $y] = $ponto($total); ?>
        <span class="parada parada-final" data-mapa-final style="left:<?= $x ?>%;top:<?= $y ?>px"><span class="parada-foto" aria-hidden="true">🎁</span><span class="parada-nome">Em breve: história nova!</span></span>
        <img class="mapa-eu" data-mapa-eu hidden src="/assets/img/turma/<?= App::e(App::conteudo('turma')[$perfilAtual['avatar'] ?? 'alelupi']['img'] ?? 'alelupi') ?>-acenando.webp" alt="Você está aqui" width="110" height="90">
    </div>
</section>
<dialog class="player mapa-ficha" data-mapa-ficha aria-label="História">
    <div class="player-caixa">
        <button type="button" class="player-fechar" data-f-fechar aria-label="Fechar">✕</button>
        <img data-f-img src="/assets/img/videos/video-1.webp" alt="" width="640" height="360">
        <h2 data-f-nome></h2>
        <p data-f-musica></p>
        <p class="selo-biblia" data-f-biblia></p>
        <div class="botoes centro">
            <button type="button" class="botao botao-grande botao-vermelho" data-f-video data-short="0">▶ Assistir</button>
            <a class="botao botao-grande botao-yt" data-f-link data-ver target="_blank" rel="noopener" href="#">▶ Ver no YouTube</a>
            <a class="botao botao-grande botao-verde" data-f-quiz href="#">❓ Fazer o quiz</a>
        </div>
    </div>
</dialog>
