<?php
/**
 * Cartao de material. Espera: $m, $b, $modo ('vitrine'|'estudio'), $visita (?string).
 */
use Neo\Core\Icone;
use Neo\Core\MktArquivos;
use Neo\Core\View;
use Neo\Models\MktMaterial;

[$tipoRot, $tipoIc, $tipoCor] = MktMaterial::TIPOS[$m['tipo']] ?? MktMaterial::TIPOS['outro'];
$estudio = ($modo ?? 'vitrine') === 'estudio';
$link = $estudio ? $b . '/marketing/materiais/' . $m['id'] : $b . '/comercial/vitrine/' . $m['id'];
$previa = $m['previa'] !== null ? ($estudio ? $b . '/marketing/materiais/' . $m['id'] . '/arquivo?previa=1' : $b . '/comercial/vitrine/' . $m['id'] . '/previa') : null;
$yt = null;
if ($previa === null && $m['link_externo'] !== null && preg_match('~(?:v=|youtu\.be/|shorts/|embed/)([A-Za-z0-9_-]{11})~', (string) $m['link_externo'], $x)) {
    $yt = 'https://i.ytimg.com/vi/' . $x[1] . '/hqdefault.jpg';
}
$ext = $m['nome_original'] !== null ? strtoupper(pathinfo((string) $m['nome_original'], PATHINFO_EXTENSION)) : ($m['link_externo'] !== null ? 'LINK' : '');
$novo = !$estudio && ($visita ?? null) !== null && $m['publicado_em'] !== null && $m['publicado_em'] > $visita;
$validade = MktMaterial::validadeTexto($m['validade']);
?>
<article class="mkt-card<?= $m['destaque'] ? ' destaque' : '' ?><?= $m['vencido'] ? ' vencido' : '' ?>" style="--tipo: <?= View::e($tipoCor) ?>" data-filtro-texto="<?= View::e(mb_strtolower($m['titulo'] . ' ' . $tipoRot . ' ' . ($m['campanha'] ?? '') . ' ' . implode(' ', $m['familias'] ?? []))) ?>">
    <a class="mkt-thumb" href="<?= View::e($link) ?>">
        <?php if ($previa !== null || $yt !== null): ?>
            <img src="<?= View::e($previa ?? $yt) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
        <?php else: ?>
            <span class="mkt-thumb-arte" aria-hidden="true"><span class="mkt-thumb-ic"><?= $tipoIc ?></span><span class="mkt-thumb-ext"><?= View::e($ext) ?></span></span>
        <?php endif; ?>
        <?php if ($m['link_externo'] !== null && $m['tipo'] === 'video'): ?><span class="mkt-play" aria-hidden="true">▶</span><?php endif; ?>
        <span class="mkt-tipo"><?= $tipoIc ?> <?= View::e($tipoRot) ?></span>
        <?php if ($novo): ?><span class="mkt-novo">Novo</span><?php endif; ?>
        <?php if ($estudio && $m['situacao'] !== 'publicado'): ?><span class="mkt-situacao s-<?= View::e($m['situacao']) ?>"><?= View::e(MktMaterial::SITUACOES[$m['situacao']]) ?></span><?php endif; ?>
    </a>
    <div class="mkt-card-corpo">
        <?php if ($m['campanha'] !== null): ?><span class="mkt-campanha-tag" style="--c: <?= View::e($m['campanha_cor'] ?? '#0D9488') ?>"><?= View::e($m['campanha']) ?></span><?php endif; ?>
        <h3><a href="<?= View::e($link) ?>"><?= View::e($m['titulo']) ?></a></h3>
        <p class="mkt-meta">
            <?php if ($m['versao'] > 1): ?><span title="Versão">v<?= (int) $m['versao'] ?></span><?php endif; ?>
            <?php if ($m['tamanho']): ?><span><?= MktArquivos::tamanhoTexto($m['tamanho']) ?></span><?php endif; ?>
            <?php if ($validade !== null): ?><span class="<?= $m['vencido'] ? 'ruim' : (str_starts_with($validade, 'Vence') ? 'atencao' : '') ?>"><?= View::e($validade) ?></span><?php endif; ?>
            <?php if (!$m['compartilhavel']): ?><span title="Não pode ser enviado ao cliente">🔒 Interno</span><?php endif; ?>
        </p>
        <?php if (!empty($m['familias'])): ?>
            <p class="mkt-familias"><?php foreach (array_slice($m['familias'], 0, 3, true) as $fn): ?><span><?= View::e($fn) ?></span><?php endforeach; ?><?= count($m['familias']) > 3 ? '<span>+' . (count($m['familias']) - 3) . '</span>' : '' ?></p>
        <?php endif; ?>
    </div>
    <footer class="mkt-card-acoes">
        <?php if ($estudio): ?>
            <span class="mkt-numeros" title="Downloads · envios a clientes"><?= Icone::svg('download') ?> <?= (int) ($m['downloads'] ?? 0) ?> <?= Icone::svg('compartilhar') ?> <?= (int) ($m['envios'] ?? 0) ?></span>
            <a class="btn btn-pequeno" href="<?= View::e($link) ?>"><?= Icone::svg('editar') ?> Editar</a>
        <?php else: ?>
            <button type="button" class="botao-icone mkt-fav<?= !empty($m['favorito']) ? ' ativo' : '' ?>" data-mkt-favorito="<?= $b ?>/comercial/vitrine/<?= $m['id'] ?>/favorito" aria-pressed="<?= !empty($m['favorito']) ? 'true' : 'false' ?>" title="Favorito"><?= Icone::svg('estrela') ?></button>
            <?php if ($m['arquivo'] !== null): ?><a class="botao-icone" href="<?= $b ?>/comercial/vitrine/<?= $m['id'] ?>/arquivo" title="Baixar"><?= Icone::svg('download') ?></a><?php endif; ?>
            <?php if (MktMaterial::compartilhavel($m)): ?>
                <button type="button" class="btn btn-primario btn-pequeno" data-mkt-enviar="<?= $m['id'] ?>" data-titulo="<?= View::e($m['titulo']) ?>"><?= Icone::svg('compartilhar') ?> Enviar</button>
            <?php else: ?>
                <a class="btn btn-pequeno" href="<?= View::e($link) ?>"><?= Icone::svg('olho') ?> Ver</a>
            <?php endif; ?>
        <?php endif; ?>
    </footer>
</article>
