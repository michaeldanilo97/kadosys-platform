<?php
/** @var int $total @var int $paginaAtual @var array $filtros @var string $urlBase @var int $porPagina */
$porPagina ??= 50;
$paginas = max(1, (int) ceil($total / $porPagina));
$url = static fn (int $p): string => $urlBase . '?' . http_build_query(array_filter($filtros, static fn ($v) => $v !== '') + ['pagina' => $p]);
?>
<?php if ($paginas > 1): ?>
    <nav class="paginacao" aria-label="Páginas">
        <?php if ($paginaAtual > 1): ?><a class="btn" href="<?= \Neo\Core\View::e($url($paginaAtual - 1)) ?>">‹ Anterior</a><?php endif; ?>
        <span>Página <?= $paginaAtual ?> de <?= $paginas ?> · <?= number_format($total, 0, ',', '.') ?> registros</span>
        <?php if ($paginaAtual < $paginas): ?><a class="btn" href="<?= \Neo\Core\View::e($url($paginaAtual + 1)) ?>">Próxima ›</a><?php endif; ?>
    </nav>
<?php else: ?>
    <p class="contagem"><?= number_format($total, 0, ',', '.') ?> registro<?= $total === 1 ? '' : 's' ?></p>
<?php endif; ?>
