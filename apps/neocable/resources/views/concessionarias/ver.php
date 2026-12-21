<?php
use Neo\Core\CatalogoNeo;
use Neo\Core\GuiaCategorias;
use Neo\Core\Icone;
use Neo\Core\MktArquivos;
use Neo\Core\View;
use Neo\Models\Concessionaria;

$b = $config['base_path'] ?? '';
$url = $b . '/comercial/concessionarias/' . (int) $c['id'];
$f = $devolvido ?? $editarPadrao ?? [];
$fv = static fn (string $k) => View::e((string) ($f[$k] ?? ''));
$linhasSel = array_values(array_filter((array) ($f['linhas'] ?? []), 'is_string'));
$porGrupo = [];
foreach (CatalogoNeo::linhas() as $slug => $l) {
    $porGrupo[$l['grupo']][$slug] = $l['nome'];
}
?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/guia.css?v=<?= View::assetVersion('assets/css/guia.css') ?>">
<div class="guia-secao-topo" style="margin-top:0">
    <a class="btn" href="<?= $b ?>/comercial/concessionarias">← Concessionárias</a>
    <?php if ($podeEditar): ?><a class="btn" href="<?= $url ?>/editar"><?= Icone::svg('editar') ?> Editar dados</a><?php endif; ?>
</div>

<section class="cartao">
    <h2 style="margin:0"><?= View::e($c['nome']) ?><?= $c['sigla'] ? ' <small class="sub">(' . View::e($c['sigla']) . ')</small>' : '' ?></h2>
    <p class="sub"><?= $c['ufs'] ? 'Atende: ' . View::e($c['ufs']) : 'UF não informada' ?><?= $c['site'] ? ' · <a href="' . View::e($c['site']) . '" target="_blank" rel="noopener">site da distribuidora</a>' : '' ?><?= $c['ativo'] ? '' : ' · <strong>inativa</strong>' ?></p>
    <span class="conc-hom conc-hom-<?= View::e($c['homologacao']) ?>"><?= View::e(Concessionaria::HOMOLOGACAO[$c['homologacao']] ?? '') ?></span>
    <?php if ($c['observacao']): ?><p style="white-space:pre-line"><?= View::e($c['observacao']) ?></p><?php endif; ?>
</section>

<section class="cartao">
    <h2>Padrões e normas de cabos</h2>
    <?php if ($padroes === []): ?>
        <p class="vazio">Nenhum padrão cadastrado para esta concessionária.</p>
    <?php endif; ?>
    <div class="conc-padroes">
        <?php foreach ($padroes as $p): $cat = GuiaCategorias::existe($p['categoria']) ? GuiaCategorias::CATEGORIAS[$p['categoria']] : null; ?>
            <article class="conc-padrao" id="padrao-<?= (int) $p['id'] ?>">
                <header>
                    <strong><?= View::e($p['titulo']) ?></strong>
                    <small class="sub"><?= View::e(implode(' · ', array_filter([$p['documento'], $p['revisao'] ? 'rev. ' . $p['revisao'] : null, $p['publicado_em'] ? 'publicado em ' . date('d/m/Y', strtotime($p['publicado_em'])) : null]))) ?></small>
                </header>
                <div class="guia-prod-meta">
                    <?php if ($cat !== null): ?><a class="guia-pilula" style="--cena:<?= View::e($cat['cor']) ?>" href="<?= $b ?>/comercial/guia/<?= View::e($p['categoria']) ?>"><?= $cat['icone'] ?> <?= View::e($cat['curto']) ?></a><?php endif; ?>
                    <?php foreach ($p['linhas'] as $sl): ?><a class="guia-pilula" href="<?= $b ?>/comercial/guia/linha/<?= View::e($sl) ?>">📘 <?= View::e(CatalogoNeo::linha($sl)['nome']) ?></a><?php endforeach; ?>
                </div>
                <?php if ($p['especificacao']): ?><p class="conc-esp"><?= View::e($p['especificacao']) ?></p><?php endif; ?>
                <p class="conc-links">
                    <?php if ($p['arquivo']): ?><a class="btn" href="<?= $url ?>/padroes/<?= (int) $p['id'] ?>/arquivo?ver=1" target="_blank">📄 Abrir PDF</a> <a href="<?= $url ?>/padroes/<?= (int) $p['id'] ?>/arquivo"><?= View::e($p['arquivo_nome']) ?></a> <small class="sub"><?= MktArquivos::tamanhoTexto((int) $p['arquivo_tamanho']) ?></small><?php endif; ?>
                    <?php if ($p['link']): ?><a class="btn" href="<?= View::e($p['link']) ?>" target="_blank" rel="noopener">🔗 Documento no site da distribuidora</a><?php endif; ?>
                </p>
                <?php if ($podeEditar): ?>
                    <div class="conc-acoes">
                        <a class="btn btn-pequeno" href="<?= $url ?>?padrao=<?= (int) $p['id'] ?>#padrao-form">Editar</a>
                        <form method="post" action="<?= $url ?>/padroes/<?= (int) $p['id'] ?>/excluir" data-confirmar="Excluir o padrão &quot;<?= View::e($p['titulo']) ?>&quot;?"><?= $csrf ?><button class="btn btn-pequeno btn-perigo" type="submit">Excluir</button></form>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($podeEditar): $editando = $editarPadrao !== null; ?>
<section class="cartao" id="padrao-form">
    <div class="cartao-cabecalho">
        <h2><?= $editando ? 'Editar padrão' : 'Adicionar padrão' ?></h2>
        <?php if ($editando): ?><a class="btn" href="<?= $url ?>">Cancelar edição</a><?php endif; ?>
    </div>
    <p class="sub">Copie as informações do documento oficial da distribuidora. Anexe o PDF ou informe o link de onde ele foi obtido.</p>
    <form method="post" action="<?= $url ?>/padroes<?= $editando ? '/' . (int) $editarPadrao['id'] : '' ?>" enctype="multipart/form-data">
        <?= $csrf ?>
        <div class="campos-2">
            <div class="campo"><label for="p-titulo">Título</label><input id="p-titulo" name="titulo" maxlength="160" required value="<?= $fv('titulo') ?>" placeholder="Ex.: Rede secundária – cabos multiplexados"></div>
            <div class="campo"><label for="p-cat">Categoria de aplicação</label>
                <select id="p-cat" name="categoria"><option value="">— nenhuma —</option><?php foreach (GuiaCategorias::CATEGORIAS as $k => $cc): ?><option value="<?= $k ?>"<?= ($f['categoria'] ?? '') === $k ? ' selected' : '' ?>><?= $cc['icone'] ?> <?= View::e($cc['curto']) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="campos-3">
            <div class="campo"><label for="p-doc">Documento / código <span class="sub">(opcional)</span></label><input id="p-doc" name="documento" maxlength="80" value="<?= $fv('documento') ?>"></div>
            <div class="campo"><label for="p-rev">Revisão <span class="sub">(opcional)</span></label><input id="p-rev" name="revisao" maxlength="40" value="<?= $fv('revisao') ?>"></div>
            <div class="campo"><label for="p-data">Publicado em <span class="sub">(opcional)</span></label><input id="p-data" type="date" name="publicado_em" value="<?= $fv('publicado_em') ?>"></div>
        </div>
        <div class="campo"><label>Linhas Neocable que atendem este padrão</label>
            <div class="conc-linhas">
                <?php foreach ($porGrupo as $g => $ls): ?>
                    <fieldset><legend><?= View::e(CatalogoNeo::grupos()[$g] ?? $g) ?></legend>
                        <?php foreach ($ls as $sl => $nome): ?><label><input type="checkbox" name="linhas[]" value="<?= $sl ?>"<?= in_array($sl, $linhasSel, true) ? ' checked' : '' ?>> <?= View::e($nome) ?></label><?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="campo"><label for="p-esp">Especificação exigida <span class="sub">(bitolas, construção, identificação, ensaios… como está no documento)</span></label><textarea id="p-esp" name="especificacao" rows="6" maxlength="10000"><?= $fv('especificacao') ?></textarea></div>
        <div class="campos-2">
            <div class="campo"><label for="p-arq">PDF da norma <span class="sub">(até 40 MB)</span></label><input id="p-arq" type="file" name="arquivo" accept=".pdf,application/pdf">
                <?php if ($editando && $editarPadrao['arquivo']): ?><small class="sub">Atual: <?= View::e($editarPadrao['arquivo_nome']) ?> <label class="conc-check"><input type="checkbox" name="remover_arquivo" value="1"> remover o PDF atual</label></small><?php endif; ?></div>
            <div class="campo"><label for="p-link">Link do documento <span class="sub">(opcional)</span></label><input id="p-link" name="link" maxlength="500" value="<?= $fv('link') ?>" placeholder="https://…"></div>
        </div>
        <div class="form-acoes"><button class="btn btn-primario" type="submit"><?= Icone::svg('check') ?> Salvar padrão</button></div>
    </form>
</section>

<form method="post" action="<?= $url ?>/excluir" data-confirmar="Excluir <?= View::e($c['nome']) ?> e todos os padrões e PDFs dela?" style="margin-top:1.25rem"><?= $csrf ?><button class="btn btn-perigo" type="submit">Excluir concessionária</button></form>
<?php endif; ?>
