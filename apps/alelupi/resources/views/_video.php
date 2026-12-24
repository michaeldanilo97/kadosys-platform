<?php

use Alelupi\App;

$c = $v['numero'] ? (App::conteudo('videos')[$v['numero']] ?? null) : null;
$thumb = $c && !$v['short'] ? '/assets/img/videos/' . $c['imagem'] : $v['thumb'];
$cor = ['#FF3B5C', '#FF8A00', '#2ECC52', '#1FA8FF', '#A24BFF', '#FF5CC0'][($v['numero'] ?? crc32((string) $v['titulo'])) % 6];
?>
<article class="video<?= $v['short'] ? ' video-short' : '' ?>" style="--cor:<?= $cor ?>" data-nome="<?= App::e(App::normalizar($v['titulo'] . ' ' . ($v['historia'] ?? ''))) ?>">
    <?php if ($v['id']): ?>
        <button type="button" class="video-capa" data-video="<?= App::e($v['id']) ?>" data-titulo="<?= App::e($v['titulo']) ?>" data-short="<?= $v['short'] ? '1' : '0' ?>"<?= $v['numero'] && !$v['short'] ? ' data-numero="' . (int) $v['numero'] . '"' : '' ?>>
    <?php else: ?>
        <a class="video-capa" href="<?= App::e($v['url']) ?>" target="_blank" rel="noopener">
    <?php endif; ?>
        <img src="<?= App::e($thumb) ?>" alt="" loading="lazy" width="640" height="360">
        <span class="video-play" aria-hidden="true">▶</span>
        <?php if ($v['duracao']): ?><span class="video-dur"><?= App::e($v['duracao']) ?></span><?php endif; ?>
        <?php if ($v['numero']): ?><span class="video-num" aria-hidden="true"><?= (int) $v['numero'] ?></span><?php endif; ?>
        <span class="sr">Assistir <?= App::e($v['titulo']) ?></span>
    <?= $v['id'] ? '</button>' : '</a>' ?>
    <div class="video-info">
        <h3><?= App::e($v['titulo']) ?></h3>
        <?php if ($v['historia']): ?>
            <p><?= App::e($v['historia']) ?> <span class="selo-biblia">📖 <?= App::e($v['biblia']) ?></span></p>
        <?php endif; ?>
    </div>
</article>
