<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Concessionaria;

$b = $config['base_path'] ?? '';
?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/guia.css?v=<?= View::assetVersion('assets/css/guia.css') ?>">
<section class="cartao">
    <div class="cartao-cabecalho">
        <div>
            <h2>Padrões das concessionárias</h2>
            <p class="sub">Normas e especificações de cabos de cada distribuidora de energia, cadastradas pela equipe a partir dos documentos oficiais de cada uma.</p>
        </div>
        <?php if ($podeEditar): ?><a class="btn btn-primario" href="<?= $b ?>/comercial/concessionarias/nova"><?= Icone::svg('mais') ?> Nova concessionária</a><?php endif; ?>
    </div>
    <form method="get" action="<?= $b ?>/comercial/concessionarias" class="guia-filtro" role="search">
        <label class="sr-only" for="cq">Buscar concessionária</label>
        <input id="cq" type="search" name="q" value="<?= View::e($q) ?>" placeholder="Nome, sigla ou UF…">
        <button class="btn" type="submit">Buscar</button>
    </form>
    <?php if ($lista === []): ?>
        <p class="vazio"><?= $q !== '' ? 'Nenhuma concessionária encontrada.' : 'Nenhuma concessionária cadastrada ainda.' . ($podeEditar ? ' Cadastre a primeira e anexe o PDF da norma de cada padrão.' : ' O gestor cadastra as normas de cada distribuidora.') ?></p>
    <?php else: ?>
        <ul class="conc-lista">
            <?php foreach ($lista as $c): ?>
                <li class="<?= $c['ativo'] ? '' : 'inativa' ?>"><a href="<?= $b ?>/comercial/concessionarias/<?= (int) $c['id'] ?>">
                    <strong><?= View::e($c['nome']) ?><?= $c['sigla'] ? ' <small>(' . View::e($c['sigla']) . ')</small>' : '' ?></strong>
                    <span class="sub"><?= $c['ufs'] ? View::e($c['ufs']) : 'UF não informada' ?> · <?= (int) $c['padroes'] ?> padrão(ões)<?= $c['ativo'] ? '' : ' · inativa' ?></span>
                    <span class="conc-hom conc-hom-<?= View::e($c['homologacao']) ?>"><?= View::e(Concessionaria::HOMOLOGACAO[$c['homologacao']] ?? '') ?></span>
                </a></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
