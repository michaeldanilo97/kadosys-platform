<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\MktCampanha;

$b = $config['base_path'] ?? '';
$formatos = ['post' => ['Post quadrado', 1080, 1080], 'story' => ['Story / status', 1080, 1920], 'banner' => ['Banner de campanha', 1920, 600], 'linkedin' => ['Capa LinkedIn', 1584, 396], 'paisagem' => ['Post paisagem', 1200, 628]];
$modelos = ['energia' => 'Energia', 'cobre' => 'Cobre', 'minimo' => 'Minimalista', 'foto' => 'Foto'];
?>
<div class="mkt mkt-criador" data-mkt-criador data-logo="<?= $b ?>/assets/img/neocable.svg">
    <section class="cartao mkt-criador-painel">
        <span class="mkt-slide-selo"><?= Icone::svg('estrela') ?> Criador de artes</span>
        <h2>Arte pronta em segundos</h2>
        <p class="sub">Tudo é desenhado no seu navegador com a identidade NeoCable. Baixe em PNG ou salve direto na biblioteca.</p>

        <div class="campo"><label>Formato</label>
            <div class="mkt-chips-escolha"><?php foreach ($formatos as $k => [$r, $w, $h]): ?><label><input type="radio" name="formato" value="<?= $k ?>" data-w="<?= $w ?>" data-h="<?= $h ?>"<?= $k === 'post' ? ' checked' : '' ?>><span><?= $r ?><small><?= $w ?>×<?= $h ?></small></span></label><?php endforeach; ?></div></div>
        <div class="campo"><label>Modelo</label>
            <div class="mkt-chips-escolha"><?php foreach ($modelos as $k => $r): ?><label><input type="radio" name="modelo" value="<?= $k ?>"<?= $k === 'energia' ? ' checked' : '' ?>><span><?= $r ?></span></label><?php endforeach; ?></div></div>
        <div class="campo"><label for="cr-selo">Selo</label><input id="cr-selo" name="selo" maxlength="30" value="Lançamento" data-cr></div>
        <div class="campo"><label for="cr-titulo">Título</label><textarea id="cr-titulo" name="titulo" rows="2" maxlength="90" data-cr>Cabos que levam energia mais longe</textarea></div>
        <div class="campo"><label for="cr-sub">Texto de apoio</label><textarea id="cr-sub" name="sub" rows="2" maxlength="160" data-cr>Linha completa homologada nas principais concessionárias.</textarea></div>
        <div class="campos-2">
            <div class="campo"><label for="cr-cta">Chamada</label><input id="cr-cta" name="cta" maxlength="34" value="Fale com seu consultor" data-cr></div>
            <div class="campo"><label for="cr-rodape">Rodapé</label><input id="cr-rodape" name="rodape" maxlength="50" value="NeoCable" data-cr></div>
        </div>
        <div class="campo"><label>Cor</label>
            <div class="mkt-cores"><?php foreach (MktCampanha::CORES as $hex => $nome): ?><label title="<?= $nome ?>" style="--c: <?= $hex ?>"><input type="radio" name="cor" value="<?= $hex ?>"<?= $hex === '#0D9488' ? ' checked' : '' ?>><span></span></label><?php endforeach; ?></div></div>
        <div class="campo"><label for="cr-foto">Foto <span class="sub">(opcional; fica só no seu navegador até salvar)</span></label><input type="file" id="cr-foto" accept="image/*" data-cr-foto></div>
    </section>

    <section class="mkt-criador-palco">
        <div class="mkt-criador-tela"><canvas data-cr-canvas width="1080" height="1080" aria-label="Prévia da arte"></canvas></div>
        <form class="cartao mkt-criador-salvar" method="post" action="<?= $b ?>/marketing/materiais" enctype="multipart/form-data" data-cr-salvar>
            <?= $csrf ?>
            <input type="file" name="arquivo" hidden data-cr-arquivo>
            <input type="hidden" name="tipo" value="post" data-cr-tipo>
            <input type="hidden" name="compartilhavel" value="1">
            <div class="campo"><label for="cr-nome">Nome na biblioteca</label><input id="cr-nome" name="titulo" maxlength="150" required data-cr-nome></div>
            <div class="campo"><label for="cr-camp">Campanha</label><select id="cr-camp" name="campanha_id"><option value="">Nenhuma</option><?php foreach ($campanhas as $c): ?><option value="<?= $c['id'] ?>"><?= View::e($c['titulo']) ?></option><?php endforeach; ?></select></div>
            <div class="campo"><label for="cr-sit">Publicar</label><select id="cr-sit" name="situacao"><option value="publicado">Já na vitrine</option><option value="rascunho">Rascunho</option></select></div>
            <div class="form-acoes">
                <button type="button" class="btn" data-cr-baixar><?= Icone::svg('download') ?> Baixar PNG</button>
                <button class="btn btn-primario btn-energia" type="submit"><?= Icone::svg('upload') ?> Salvar na biblioteca</button>
            </div>
        </form>
    </section>
</div>
