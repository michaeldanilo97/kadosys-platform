<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\MktCampanha;

$b = $config['base_path'] ?? '';
$f = $form ?? [];
$v = static fn (string $k, $padrao = '') => View::e((string) ($f[$k] ?? $padrao));
$novo = $c === null;
$famSel = array_map('intval', (array) ($f['familias'] ?? []));
$cor = strtoupper((string) ($f['cor'] ?? '#0D9488'));
?>
<div class="mkt mkt-editor">
<form method="post" action="<?= $b ?>/marketing/campanhas<?= $novo ? '' : '/' . $c['id'] ?>" enctype="multipart/form-data" class="mkt-editor-grade" data-mkt-campanha-editor>
    <?= $csrf ?>
    <section class="cartao">
        <div class="cartao-cabecalho">
            <div><h2><?= $novo ? 'Nova campanha' : 'Editar campanha' ?></h2><p class="sub">Escreva como se fosse explicar para o vendedor em 1 minuto.</p></div>
            <?php if (!$novo): ?><a class="btn btn-pequeno" href="<?= $b ?>/comercial/vitrine/campanhas/<?= $c['id'] ?>"><?= Icone::svg('olho') ?> Ver como o comercial</a><?php endif; ?>
        </div>
        <div class="campo"><label for="c-titulo">Nome da campanha</label><input id="c-titulo" name="titulo" maxlength="120" required value="<?= $v('titulo') ?>" placeholder="Ex.: Verão Solar 2027" data-mkt-c="titulo"></div>
        <div class="campo"><label for="c-slogan">Slogan / chamada</label><input id="c-slogan" name="slogan" maxlength="160" value="<?= $v('slogan') ?>" placeholder="Ex.: Energia limpa começa no cabo certo" data-mkt-c="slogan"></div>
        <div class="campos-2">
            <div class="campo"><label for="c-ini">Início</label><input type="date" id="c-ini" name="inicio" required value="<?= $v('inicio') ?>" data-mkt-c="inicio"></div>
            <div class="campo"><label for="c-fim">Fim</label><input type="date" id="c-fim" name="fim" required value="<?= $v('fim') ?>" data-mkt-c="fim"></div>
        </div>
        <div class="campo"><label for="c-publico">Para quem vender</label><input id="c-publico" name="publico" maxlength="160" value="<?= $v('publico') ?>" placeholder="Ex.: integradores solares e distribuidoras do Nordeste"></div>
        <div class="campo"><label for="c-brief">Briefing</label><textarea id="c-brief" name="briefing" rows="5" maxlength="6000" placeholder="Objetivo, condição comercial, o que mudou, prazos…"><?= $v('briefing') ?></textarea></div>
        <div class="campo"><label for="c-arg">Argumentos de venda <span class="sub">(um por linha)</span></label><textarea id="c-arg" name="argumentos" rows="5" maxlength="4000" placeholder="Homologado nas principais concessionárias&#10;Entrega em 72h para o Nordeste&#10;Garantia de 10 anos"><?= $v('argumentos') ?></textarea></div>
        <div class="campo"><label>Cor da campanha</label>
            <div class="mkt-cores"><?php foreach (MktCampanha::CORES as $hex => $nome): ?><label title="<?= $nome ?>" style="--c: <?= $hex ?>"><input type="radio" name="cor" value="<?= $hex ?>"<?= $cor === $hex ? ' checked' : '' ?> data-mkt-c="cor"><span></span></label><?php endforeach; ?></div></div>
        <div class="campo"><label for="c-banner">Banner <span class="sub">(JPG/PNG/WEBP, ideal 1920×600)</span></label><input type="file" id="c-banner" name="banner" accept=".jpg,.jpeg,.png,.webp" data-mkt-c-banner>
            <?php if (!$novo && $c['banner_arquivo']): ?><label class="check"><input type="checkbox" name="remover_banner" value="1"> Remover o banner atual</label><?php endif; ?>
            <small class="sub">Sem banner? Faça um no <a href="<?= $b ?>/marketing/criador">Criador de artes</a>.</small></div>
        <div class="campo"><label>Cabos da campanha <span class="sub">(o resultado nas vendas usa estas famílias)</span></label>
            <label class="busca-campo"><?= Icone::svg('busca') ?><input type="search" placeholder="Filtrar famílias" data-filtrar-linhas=".mkt-familias-escolha label"></label>
            <div class="mkt-familias-escolha"><?php foreach ($familias as $id => $nome): ?><label class="check"><input type="checkbox" name="familias[]" value="<?= $id ?>"<?= in_array($id, $famSel, true) ? ' checked' : '' ?>> <?= View::e($nome) ?></label><?php endforeach; ?></div></div>
        <div class="campos-2">
            <div class="campo"><label for="c-sit">Situação</label><select id="c-sit" name="situacao"><?php foreach (MktCampanha::SITUACOES as $k => $r): ?><option value="<?= $k ?>"<?= ($f['situacao'] ?? 'rascunho') === $k ? ' selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></div>
            <label class="check mkt-check-alto"><input type="checkbox" name="destaque" value="1"<?= !empty($f['destaque']) ? ' checked' : '' ?>> Mostrar o banner na tela inicial do comercial</label>
        </div>
        <div class="form-acoes">
            <?php if (!$novo): ?><button class="btn btn-perigo" type="submit" form="excluir-campanha"><?= Icone::svg('lixeira') ?> Excluir</button><?php endif; ?>
            <a class="btn" href="<?= $b ?>/marketing/campanhas">Cancelar</a>
            <button class="btn btn-primario btn-energia" type="submit"><?= Icone::svg('check') ?> Salvar campanha</button>
        </div>
    </section>
    <aside class="mkt-previa-lateral">
        <div class="mkt-previa-rotulo">Prévia do banner na vitrine</div>
        <div class="mkt-slide ativo mkt-previa-banner" style="--c: <?= View::e($cor) ?>" data-mkt-c-previa>
            <?php if (!$novo && $c['banner_arquivo']): ?><img src="<?= $b ?>/marketing/campanhas/<?= $c['id'] ?>/banner" alt="" data-mkt-c-img><?php else: ?><img alt="" hidden data-mkt-c-img><?php endif; ?>
            <span class="mkt-slide-veu"></span>
            <span class="mkt-slide-texto"><span class="mkt-slide-selo"><?= Icone::svg('megafone') ?> Campanha</span><strong data-mkt-c-titulo><?= $v('titulo', 'Nome da campanha') ?></strong><em data-mkt-c-slogan><?= $v('slogan') ?></em><span class="mkt-slide-rodape"><span class="mkt-contagem" data-mkt-c-prazo></span></span></span>
        </div>
        <?php if ($prontidao !== null): ?>
            <div class="cartao mkt-prontidao">
                <h2>🎯 Prontidão do time</h2>
                <?php $pct = $prontidao['total'] > 0 ? (int) floor($prontidao['viram'] * 100 / $prontidao['total']) : 0; ?>
                <div class="mkt-anel" style="--p: <?= $pct ?>"><span><?= $prontidao['viram'] ?>/<?= $prontidao['total'] ?></span></div>
                <ul class="mkt-pessoas"><?php foreach ($prontidao['pessoas'] as $p): ?><li class="<?= $p['lido_em'] ? 'viu' : '' ?>"><?= View::e($p['nome']) ?><small><?= $p['lido_em'] ? date('d/m H:i', (int) strtotime($p['lido_em'])) : 'ainda não viu' ?></small></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>
    </aside>
</form>
<?php if (!$novo): ?><form id="excluir-campanha" method="post" action="<?= $b ?>/marketing/campanhas/<?= $c['id'] ?>/excluir" data-confirmar="Excluir a campanha “<?= View::e($c['titulo']) ?>”? Os materiais continuam na biblioteca."><?= $csrf ?></form><?php endif; ?>
</div>
