<?php
use Neo\Core\GuiaCategorias;
use Neo\Core\Icone;
use Neo\Core\View;

$b = $config['base_path'] ?? '';
$pendentes = count(array_filter($familias, static fn ($f) => $f['categoria'] === null && $f['sugestao'] !== null));
?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/guia.css?v=<?= View::assetVersion('assets/css/guia.css') ?>">
<section class="cartao">
    <div class="guia-secao-topo" style="margin:0 0 .6rem">
        <div>
            <h2 style="margin:0">Categoria de aplicação de cada família</h2>
            <p class="sub" style="margin:.3rem 0 0">A categoria diz onde o cabo é usado (ex.: multiplexado grosso → rede secundária; multiplexado fino → ramal de ligação). A sugestão vem só do nome da família: confira antes de salvar. A observação aparece para o vendedor junto do produto.</p>
        </div>
        <a class="btn" href="<?= $b ?>/comercial/guia">← Voltar ao guia</a>
    </div>
    <?php if ($familias === []): ?>
        <p class="sub">Nenhuma família cadastrada ainda. Importe a tabela de produtos primeiro.</p>
    <?php else: ?>
        <form method="post" action="<?= $b ?>/comercial/guia/familias" data-guia-vinculos>
            <?= $csrf ?>
            <?php if ($pendentes > 0): ?>
                <p class="guia-sugestao-aviso"><button type="button" class="btn" data-preencher-sugestoes>✨ Preencher <?= $pendentes ?> sugestão(ões)</button> <span class="sub">Preenche só as que estão vazias. Nada é gravado até você salvar.</span></p>
            <?php endif; ?>
            <div class="tabela-wrap">
                <table class="tabela">
                    <thead><tr><th>Família</th><th class="num">Produtos</th><th>Categoria</th><th>Observação para o vendedor</th></tr></thead>
                    <tbody>
                        <?php foreach ($familias as $f): ?>
                            <tr>
                                <td><strong><?= View::e($f['nome']) ?></strong><?php if ($f['sugestao'] !== null && $f['categoria'] === null): ?><br><small class="sub">Sugestão: <?= View::e(GuiaCategorias::CATEGORIAS[$f['sugestao']]['curto']) ?></small><?php endif; ?></td>
                                <td class="num"><?= (int) $f['produtos'] ?></td>
                                <td>
                                    <label class="sr-only" for="gf-<?= $f['id'] ?>">Categoria de <?= View::e($f['nome']) ?></label>
                                    <select id="gf-<?= $f['id'] ?>" name="familia[<?= $f['id'] ?>][categoria]" data-sugestao="<?= View::e((string) $f['sugestao']) ?>">
                                        <option value="">— sem categoria —</option>
                                        <?php foreach (GuiaCategorias::CATEGORIAS as $cid => $c): ?><option value="<?= $cid ?>"<?= $f['categoria'] === $cid ? ' selected' : '' ?>><?= $c['icone'] ?> <?= View::e($c['curto']) ?></option><?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="text" name="familia[<?= $f['id'] ?>][observacao]" maxlength="500" value="<?= View::e((string) $f['observacao']) ?>" placeholder="Opcional" aria-label="Observação de <?= View::e($f['nome']) ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="form-acoes"><button class="btn btn-primario btn-energia" type="submit"><?= Icone::svg('check') ?> Salvar categorias</button></div>
        </form>
    <?php endif; ?>
</section>
<script src="<?= $b ?>/assets/js/guia.js?v=<?= View::assetVersion('assets/js/guia.js') ?>" defer></script>
