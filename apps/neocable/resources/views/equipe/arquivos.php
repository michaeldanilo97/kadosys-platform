<?php
use Neo\Core\Icone;
use Neo\Core\MktArquivos;
use Neo\Core\View;
use Neo\Models\MktMaterial;

$b = $config['base_path'] ?? '';
?>
<div class="arquivos-pagina">
<section class="avisos-topo">
    <div>
        <span class="mkt-enviar-selo"><?= Icone::svg('download') ?> Arquivos</span>
        <h2>Arquivos do marketing para o seu setor</h2>
        <p class="sub">Manuais, modelos, catálogos, vídeos e o que mais o marketing liberar para a sua equipe. Clique para ver ou baixar.</p>
    </div>
    <form method="get" action="<?= $b ?>/equipe/arquivos" class="form-acoes" style="margin:0">
        <label class="busca-campo"><?= Icone::svg('busca') ?><span class="sr-only">Buscar</span><input type="search" name="busca" value="<?= View::e($busca) ?>" placeholder="Buscar arquivo" data-filtrar-cartoes=".arquivos-grade .arq-card"></label>
    </form>
</section>

<?php if ($semSetor): ?>
    <section class="cartao vazio"><div class="ic"><?= Icone::svg('download') ?></div><h2>Seu usuário ainda não tem setor</h2><p>Os arquivos são liberados por setor. Peça ao gestor para definir o seu setor em Usuários.</p></section>
<?php elseif ($arquivos === []): ?>
    <section class="cartao vazio"><div class="ic"><?= Icone::svg('download') ?></div><h2><?= $busca !== '' ? 'Nada encontrado' : 'Nenhum arquivo por enquanto' ?></h2><p><?= $busca !== '' ? 'Tente outra palavra.' : 'Quando o marketing liberar um arquivo para o seu setor, ele aparece aqui.' ?></p></section>
<?php else: ?>
    <section class="arquivos-grade">
        <?php foreach ($arquivos as $m):
            [$tipoRot, $tipoIc, $tipoCor] = MktMaterial::TIPOS[$m['tipo']] ?? MktMaterial::TIPOS['outro'];
            $ext = $m['nome_original'] !== null ? strtoupper(pathinfo((string) $m['nome_original'], PATHINFO_EXTENSION)) : 'LINK';
            $url = $b . '/equipe/arquivos/' . $m['id'];
            $inline = $m['arquivo'] !== null && preg_match('~^(image/|video/|audio/|application/pdf$|text/plain$)~', (string) $m['mime']);
            ?>
            <article id="arquivo-<?= $m['id'] ?>" class="arq-card<?= $destaque === $m['id'] ? ' realce' : '' ?>" style="--tipo: <?= View::e($tipoCor) ?>" data-filtro-texto="<?= View::e(mb_strtolower($m['titulo'] . ' ' . $tipoRot . ' ' . (string) $m['descricao'])) ?>">
                <div class="arq-thumb">
                    <?php if ($m['previa'] !== null): ?>
                        <img src="<?= View::e($url) ?>/previa" alt="" loading="lazy">
                    <?php else: ?>
                        <span class="mkt-thumb-arte" aria-hidden="true"><span class="mkt-thumb-ic"><?= $tipoIc ?></span><span class="mkt-thumb-ext"><?= View::e($ext) ?></span></span>
                    <?php endif; ?>
                    <span class="mkt-tipo"><?= $tipoIc ?> <?= View::e($tipoRot) ?></span>
                </div>
                <div class="arq-corpo">
                    <h3><?= View::e($m['titulo']) ?></h3>
                    <?php if ((string) $m['descricao'] !== ''): ?><p class="arq-desc"><?= View::e(mb_strimwidth((string) $m['descricao'], 0, 180, '…')) ?></p><?php endif; ?>
                    <p class="mkt-meta">
                        <span><?= View::e($ext) ?></span>
                        <?php if ($m['tamanho']): ?><span><?= MktArquivos::tamanhoTexto($m['tamanho']) ?></span><?php endif; ?>
                        <?php if ($m['publicado_em'] !== null): ?><span><?= date('d/m/Y', (int) strtotime((string) $m['publicado_em'])) ?></span><?php endif; ?>
                        <?php if ($m['versao'] > 1): ?><span>v<?= (int) $m['versao'] ?></span><?php endif; ?>
                    </p>
                    <p class="arq-setores" title="Liberado para"><?php foreach ($m['setores'] as $s): ?><span><?= View::e($s) ?></span><?php endforeach; ?></p>
                </div>
                <footer class="mkt-card-acoes">
                    <?php if ($m['arquivo'] !== null): ?>
                        <?php if ($inline): ?><a class="btn btn-pequeno" href="<?= View::e($url) ?>/baixar?ver=1" target="_blank" rel="noopener"><?= Icone::svg('olho') ?> Ver</a><?php endif; ?>
                        <a class="btn btn-primario btn-pequeno" href="<?= View::e($url) ?>/baixar"><?= Icone::svg('download') ?> Baixar</a>
                    <?php else: ?>
                        <a class="btn btn-primario btn-pequeno" href="<?= View::e($url) ?>/baixar" target="_blank" rel="noopener noreferrer"><?= Icone::svg('olho') ?> Abrir link</a>
                    <?php endif; ?>
                </footer>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
</div>
