<?php
/**
 * Ficha de uma linha do catalogo Neocable (texto do site neocable.com.br).
 * Espera: $linha (array da linha), $b (base path). Opcional: $fichaCompacta (bool).
 */
use Neo\Core\View;

$fichaCompacta ??= false;
$lista = static function (string $titulo, array $itens): string {
    if ($itens === []) {
        return '';
    }
    $h = '<div class="guia-ficha-bloco"><h4>' . View::e($titulo) . '</h4><ul>';
    foreach ($itens as $i) {
        $h .= '<li>' . View::e(str_replace("\u{2028}", ' ', (string) $i)) . '</li>';
    }
    return $h . '</ul></div>';
};
?>
<div class="guia-ficha">
    <div class="guia-ficha-chips">
        <?php foreach ($linha['tensao'] ?? [] as $t): ?><span class="guia-chip-forte"><?= View::e($t) ?></span><?php endforeach; ?>
        <?php foreach ($linha['secoes'] ?? [] as $s): ?><span><?= View::e($s) ?></span><?php endforeach; ?>
    </div>
    <?php foreach ($linha['aplicacao'] ?? [] as $i => $par): if ($fichaCompacta && $i > 0) { break; } ?>
        <p><?= View::e($par) ?></p>
    <?php endforeach; ?>
    <div class="guia-ficha-grade">
        <?= $lista('Construção', $linha['construcao'] ?? []) ?>
        <?= $lista('Neutro', $linha['neutro'] ?? []) ?>
        <?= $lista('Identificação das fases', $linha['identificacao'] ?? []) ?>
        <?= $lista('Temperaturas do condutor', $linha['temperaturas'] ?? []) ?>
        <?php if (!$fichaCompacta): ?>
            <?= $lista('Onde usar', $linha['onde_usar'] ?? []) ?>
            <?= $lista('Normas', $linha['normas'] ?? []) ?>
        <?php endif; ?>
    </div>
    <?php if (!$fichaCompacta && ($linha['camadas'] ?? []) !== []): ?>
        <h4>Camadas do cabo</h4>
        <ol class="guia-camadas">
            <?php foreach ($linha['camadas'] as $c): ?><li><strong><?= View::e(str_replace("\u{2028}", ' ', $c['titulo'])) ?></strong><span><?= View::e($c['texto']) ?></span></li><?php endforeach; ?>
        </ol>
    <?php endif; ?>
    <?php if (!$fichaCompacta && ($linha['destaques'] ?? []) !== []): ?>
        <div class="guia-destaques">
            <?php foreach ($linha['destaques'] as $d): ?><div><strong><?= View::e($d['titulo']) ?></strong><p><?= View::e($d['texto']) ?></p></div><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <p class="guia-fonte">
        Fonte: <a href="<?= View::e($linha['url']) ?>" target="_blank" rel="noopener">página da linha no site Neocable</a>
        <?php foreach ($linha['pdfs'] ?? [] as $pdf): ?> · <a href="<?= View::e($pdf['url']) ?>" target="_blank" rel="noopener">PDF da linha</a><?php endforeach; ?>
    </p>
</div>
