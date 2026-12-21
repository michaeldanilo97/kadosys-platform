<?php
use Neo\Core\CatalogoNeo;
use Neo\Core\View;

$b = $config['base_path'] ?? '';
$fonte = CatalogoNeo::fonte();
?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/guia.css?v=<?= View::assetVersion('assets/css/guia.css') ?>">

<div class="guia-secao-topo" style="margin-top:0">
    <div>
        <h2>Glossário do cabo</h2>
        <p class="sub" style="margin:.3rem 0 0">Os termos que aparecem nas descrições e nas fichas, explicados para o atendimento comercial.</p>
    </div>
    <a class="btn" href="<?= $b ?>/comercial/guia">← Voltar ao guia</a>
</div>
<div class="guia-filtro"><label class="sr-only" for="filtro-glo">Filtrar termos</label>
    <input id="filtro-glo" type="search" placeholder="Filtrar: XLPE, neutro, kV, AWG…" data-filtro="[data-termo]" autofocus><small data-filtro-total></small></div>
<dl class="guia-glossario">
    <?php foreach ($termos as $t): ?>
        <div data-termo>
            <dt><?= View::e($t['termo']) ?><?php if ($t['fonte'] === 'geral'): ?> <span class="guia-selo" title="Explicação geral do termo, não tirada do site Neocable">Conceito geral</span><?php endif; ?></dt>
            <dd><?= View::e($t['texto']) ?></dd>
        </div>
    <?php endforeach; ?>
</dl>
<p class="sub guia-aviso">Termos marcados como “Conceito geral” são definições técnicas comuns do setor; os demais usam o texto do site <a href="<?= View::e($fonte['site']) ?>" target="_blank" rel="noopener">neocable.com.br</a> e do <?= View::e($fonte['catalogo_versao']) ?>.</p>
<script src="<?= $b ?>/assets/js/guia.js?v=<?= View::assetVersion('assets/js/guia.js') ?>" defer></script>
