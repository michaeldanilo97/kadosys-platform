<?php
use Neo\Core\Icone;
use Neo\Core\MktArquivos;
use Neo\Core\View;
use Neo\Models\MktMaterial;

$b = $config['base_path'] ?? '';
$f = $form ?? [];
$v = static fn (string $k, $padrao = '') => View::e((string) ($f[$k] ?? $padrao));
$novo = $m === null;
$famSel = array_map('intval', (array) ($f['familias'] ?? []));
$paraComercial = !array_key_exists('para_comercial', $f) || !empty($f['para_comercial']);
$setSel = array_values(array_filter((array) ($f['setores'] ?? []), 'is_string'));
$acao = $novo ? $b . '/marketing/materiais' : $b . '/marketing/materiais/' . $m['id'];
$previaUrl = !$novo && $m['previa'] !== null ? $b . '/marketing/materiais/' . $m['id'] . '/arquivo?previa=1' : '';
?>
<div class="mkt mkt-editor">
<form method="post" action="<?= $acao ?>" enctype="multipart/form-data" class="mkt-editor-grade" data-mkt-editor>
    <?= $csrf ?>
    <section class="cartao">
        <div class="cartao-cabecalho">
            <div><h2><?= $novo ? 'Novo material' : 'Editar material' ?></h2>
                <p class="sub"><?= $novo ? 'Arquivo, texto pronto para o vendedor e para quais cabos ele serve.' : 'Mudanças aparecem na hora para o comercial e nos links já enviados.' ?></p></div>
            <?php if (!$novo && $m['situacao'] === 'publicado'): ?><a class="btn btn-pequeno" href="<?= $b ?>/comercial/vitrine/<?= $m['id'] ?>" target="_blank"><?= Icone::svg('olho') ?> Ver na vitrine</a><?php endif; ?>
        </div>

        <div class="mkt-tipos-escolha" role="radiogroup" aria-label="Tipo">
            <?php foreach (MktMaterial::TIPOS as $k => [$rot, $ic, $cor]): ?>
                <label style="--tipo: <?= $cor ?>"><input type="radio" name="tipo" value="<?= $k ?>"<?= ($f['tipo'] ?? '') === $k ? ' checked' : '' ?> required data-mkt-campo="tipo"><span><b><?= $ic ?></b><?= View::e($rot) ?></span></label>
            <?php endforeach; ?>
        </div>

        <div class="campo"><label for="m-titulo">Título</label><input id="m-titulo" name="titulo" maxlength="150" required value="<?= $v('titulo') ?>" placeholder="Ex.: Catálogo Cabos Multiplexados 2027" data-mkt-campo="titulo"></div>
        <div class="campo"><label for="m-desc">Descrição <span class="sub">(o que é e quando usar)</span></label><textarea id="m-desc" name="descricao" rows="3" maxlength="6000" data-mkt-campo="descricao"><?= $v('descricao') ?></textarea></div>

        <div class="mkt-upload">
            <div class="campo">
                <label for="m-arquivo"><?= $novo ? 'Arquivo' : 'Trocar arquivo (nova versão)' ?> <span class="sub">PDF, imagem, PowerPoint, Word, Excel, MP4, ZIP · até <?= intdiv(MktArquivos::MAXIMO, 1048576) ?> MB</span></label>
                <input type="file" id="m-arquivo" name="arquivo" accept="<?= MktArquivos::aceitos() ?>" data-mkt-arquivo>
                <?php if (!$novo && $m['arquivo'] !== null): ?><small class="sub">Atual: <a href="<?= $b ?>/marketing/materiais/<?= $m['id'] ?>/arquivo"><?= View::e($m['nome_original']) ?></a> · v<?= (int) $m['versao'] ?> · <?= MktArquivos::tamanhoTexto($m['tamanho']) ?></small><?php endif; ?>
            </div>
            <?php if (!$novo): ?><div class="campo"><label for="m-nota">O que mudou nesta versão <span class="sub">(opcional)</span></label><input id="m-nota" name="nota_versao" maxlength="255" placeholder="Ex.: preços de janeiro e novos cabos solares"></div><?php endif; ?>
            <div class="campo"><label for="m-capa">Capa <span class="sub">(imagem para a vitrine; útil para PDF, PowerPoint e vídeo)</span></label><input type="file" id="m-capa" name="capa" accept=".jpg,.jpeg,.png,.webp" data-mkt-capa></div>
            <div class="campo"><label for="m-link">Ou link de vídeo <span class="sub">(YouTube ou Vimeo)</span></label><input id="m-link" name="link_externo" type="url" maxlength="500" value="<?= $v('link_externo') ?>" placeholder="https://www.youtube.com/watch?v=…"></div>
        </div>

        <div class="campo"><label for="m-msg">Mensagem pronta para o vendedor enviar</label>
            <textarea id="m-msg" name="mensagem" rows="5" maxlength="3000" data-mkt-campo="mensagem" placeholder="Olá {cliente}! Segue o novo catálogo de cabos multiplexados da NeoCable, com a linha completa homologada: {link}&#10;&#10;{vendedor}"><?= $v('mensagem') ?></textarea>
            <small class="sub">Use <code>{cliente}</code>, <code>{vendedor}</code>, <code>{material}</code> e <code>{link}</code>: são preenchidos na hora do envio.</small></div>

        <div class="campos-3">
            <div class="campo"><label for="m-camp">Campanha</label><select id="m-camp" name="campanha_id"><option value="">Nenhuma</option><?php foreach ($campanhas as $c): ?><option value="<?= $c['id'] ?>"<?= (string) ($f['campanha_id'] ?? '') === (string) $c['id'] ? ' selected' : '' ?>><?= View::e($c['titulo']) ?></option><?php endforeach; ?></select></div>
            <div class="campo"><label for="m-val">Validade <span class="sub">(sai da vitrine depois)</span></label><input type="date" id="m-val" name="validade" value="<?= $v('validade') ?>"></div>
            <div class="campo"><label for="m-sit">Situação</label><select id="m-sit" name="situacao"><?php foreach (MktMaterial::SITUACOES as $k => $r): ?><option value="<?= $k ?>"<?= ($f['situacao'] ?? 'rascunho') === $k ? ' selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="campo mkt-publico-arquivo">
            <label>Quem pode ver e baixar</label>
            <div class="aviso-setores">
                <label><input type="hidden" name="para_comercial" value="0"><input type="checkbox" name="para_comercial" value="1"<?= $paraComercial ? ' checked' : '' ?>><span>🛍️ Vitrine do comercial<small>Materiais e campanhas, envio ao cliente</small></span></label>
                <?php foreach (\Neo\Core\Setores::LISTA as $st): ?>
                    <label><input type="checkbox" name="setores[]" value="<?= View::e($st) ?>"<?= in_array($st, $setSel, true) ? ' checked' : '' ?>><span><?= View::e($st) ?><small>tela Arquivos</small></span></label>
                <?php endforeach; ?>
            </div>
            <label class="check"><input type="checkbox" name="avisar_setores" value="1"> <span>Avisar os setores marcados (aparece na tela de cada pessoa, com o link para baixar)</span></label>
            <small class="sub">Os setores escolhidos baixam pela tela <b>Equipe › Arquivos</b>, mesmo sem acesso à vitrine.</small>
        </div>
        <div class="mkt-opcoes">
            <label class="check"><input type="checkbox" name="compartilhavel" value="1"<?= !empty($f['compartilhavel']) ? ' checked' : '' ?>> Pode ser enviado ao cliente</label>
            <label class="check"><input type="checkbox" name="destaque" value="1"<?= !empty($f['destaque']) ? ' checked' : '' ?>> Destacar no topo da vitrine</label>
        </div>

        <div class="campo">
            <label>Famílias de cabos <span class="sub">(o material aparece nas propostas e filtros destes cabos)</span></label>
            <label class="busca-campo"><?= Icone::svg('busca') ?><input type="search" placeholder="Filtrar famílias" data-filtrar-linhas=".mkt-familias-escolha label"></label>
            <div class="mkt-familias-escolha">
                <?php foreach ($familias as $id => $nome): ?><label class="check"><input type="checkbox" name="familias[]" value="<?= $id ?>"<?= in_array($id, $famSel, true) ? ' checked' : '' ?>> <?= View::e($nome) ?></label><?php endforeach; ?>
            </div>
        </div>

        <div class="form-acoes">
            <a class="btn" href="<?= $b ?>/marketing/estudio">Cancelar</a>
            <button class="btn btn-primario btn-energia" type="submit"><?= Icone::svg('check') ?> <?= $novo ? 'Salvar material' : 'Salvar alterações' ?></button>
        </div>
    </section>

    <aside class="mkt-previa-lateral">
        <div class="mkt-previa-rotulo">Como o comercial vê</div>
        <div class="mkt-card mkt-previa-card" data-mkt-previa-card>
            <div class="mkt-thumb"><img data-mkt-previa-img<?= $previaUrl !== '' ? ' src="' . $previaUrl . '"' : ' hidden' ?> alt=""><span class="mkt-thumb-arte" data-mkt-previa-arte<?= $previaUrl !== '' ? ' hidden' : '' ?>><span class="mkt-thumb-ic" data-mkt-previa-ic>📎</span></span><span class="mkt-tipo" data-mkt-previa-tipo>Material</span></div>
            <div class="mkt-card-corpo"><h3 data-mkt-previa-titulo>Título do material</h3><p class="mkt-meta"><span>Pronto para enviar</span></p></div>
        </div>
        <div class="mkt-previa-rotulo">Como chega no WhatsApp do cliente</div>
        <div class="mkt-zap">
            <div class="mkt-zap-balao">
                <div class="mkt-zap-og"><span class="mkt-zap-og-img" data-mkt-zap-img></span><span><b data-mkt-zap-titulo>NeoCable</b><small>Material enviado por <?= View::e(explode(' ', $usuario->nome)[0]) ?> · NeoCable</small></span></div>
                <p data-mkt-zap-texto>Olá! Segue o material da NeoCable.</p>
                <small class="mkt-zap-hora"><?= date('H:i') ?> ✓✓</small>
            </div>
        </div>
    </aside>
</form>

<?php if (!$novo): ?>
    <section class="mkt-editor-rodape">
        <div class="cartao">
            <h2>Versões</h2>
            <?php if ($versoes === []): ?><p class="vazio-texto">Sem arquivo (material com link).</p><?php else: ?>
                <ol class="mkt-versoes">
                    <?php foreach ($versoes as $ver): ?>
                        <li<?= (int) $ver['versao'] === (int) $m['versao'] ? ' class="atual"' : '' ?>><b>v<?= (int) $ver['versao'] ?></b>
                            <span><a href="<?= $b ?>/marketing/materiais/<?= $m['id'] ?>/versoes/<?= (int) $ver['id'] ?>"><?= View::e($ver['nome_original']) ?></a>
                            <small class="sub"><?= date('d/m/Y H:i', (int) strtotime($ver['created_at'])) ?> · <?= View::e((string) $ver['autor']) ?> · <?= MktArquivos::tamanhoTexto((int) $ver['tamanho']) ?><?= $ver['nota'] ? ' · ' . View::e($ver['nota']) : '' ?></small></span>
                            <?= (int) $ver['versao'] === (int) $m['versao'] ? '<span class="mkt-etapa">atual</span>' : '' ?></li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>
        <div class="cartao mkt-zona">
            <h2>Situação</h2>
            <div class="mkt-zona-acoes">
                <?php foreach (['publicado' => $m['para_comercial'] ? 'Publicar na vitrine' : 'Publicar', 'rascunho' => 'Voltar para rascunho', 'arquivado' => 'Arquivar'] as $s => $rot): if ($s === $m['situacao']) { continue; } ?>
                    <form method="post" action="<?= $b ?>/marketing/materiais/<?= $m['id'] ?>/situacao"><?= $csrf ?><input type="hidden" name="situacao" value="<?= $s ?>"><button class="btn<?= $s === 'publicado' ? ' btn-primario' : '' ?>"><?= $rot ?></button></form>
                <?php endforeach; ?>
                <form method="post" action="<?= $b ?>/marketing/materiais/<?= $m['id'] ?>/excluir" data-confirmar="Excluir “<?= View::e($m['titulo']) ?>”, todas as versões e os links já enviados?"><?= $csrf ?><button class="btn btn-perigo"><?= Icone::svg('lixeira') ?> Excluir</button></form>
            </div>
        </div>
    </section>
<?php endif; ?>
</div>
