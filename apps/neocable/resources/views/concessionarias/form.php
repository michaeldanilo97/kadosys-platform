<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Concessionaria;

$b = $config['base_path'] ?? '';
$v = static fn (string $k) => View::e((string) ($c[$k] ?? ''));
?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/guia.css?v=<?= View::assetVersion('assets/css/guia.css') ?>">
<section class="cartao" style="max-width:52rem">
    <div class="cartao-cabecalho">
        <h2><?= $id === null ? 'Nova concessionária' : 'Editar concessionária' ?></h2>
        <a class="btn" href="<?= $b ?>/comercial/concessionarias<?= $id ? '/' . $id : '' ?>">Cancelar</a>
    </div>
    <form method="post" action="<?= $b ?>/comercial/concessionarias<?= $id ? '/' . $id : '' ?>">
        <?= $csrf ?>
        <div class="campos-2">
            <div class="campo"><label for="c-nome">Nome</label><input id="c-nome" name="nome" maxlength="120" required value="<?= $v('nome') ?>" placeholder="Nome da distribuidora"></div>
            <div class="campo"><label for="c-sigla">Sigla <span class="sub">(opcional)</span></label><input id="c-sigla" name="sigla" maxlength="30" value="<?= $v('sigla') ?>"></div>
        </div>
        <div class="campos-2">
            <div class="campo"><label for="c-ufs">UFs atendidas</label><input id="c-ufs" name="ufs" maxlength="120" value="<?= $v('ufs') ?>" placeholder="Ex.: SP, MG"></div>
            <div class="campo"><label for="c-site">Site <span class="sub">(opcional)</span></label><input id="c-site" name="site" maxlength="300" value="<?= $v('site') ?>" placeholder="https://…"></div>
        </div>
        <div class="campo"><label for="c-hom">Homologação da Neocable</label>
            <select id="c-hom" name="homologacao"><?php foreach (Concessionaria::HOMOLOGACAO as $k => $r): ?><option value="<?= $k ?>"<?= ($c['homologacao'] ?? 'nao_informado') === $k ? ' selected' : '' ?>><?= View::e($r) ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="c-obs">Observações para o comercial <span class="sub">(opcional)</span></label><textarea id="c-obs" name="observacao" rows="4" maxlength="5000"><?= $v('observacao') ?></textarea></div>
        <div class="campo"><label class="conc-check"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1"<?= !empty($c['ativo']) ? ' checked' : '' ?>> Ativa (aparece para o comercial)</label></div>
        <div class="form-acoes"><button class="btn btn-primario" type="submit"><?= Icone::svg('check') ?> Salvar</button></div>
    </form>
</section>
