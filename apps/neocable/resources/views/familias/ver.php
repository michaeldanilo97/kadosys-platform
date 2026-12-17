<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Familia;

$base = $config['base_path'] ?? '';
$editar = $usuario->pode('comercial.produtos.editar');
$f = $familia;
$niveis = [
    'familia' => ['Esta família', Familia::nome(['nome_exibicao' => null] + $f)],
    'subgrupo_02' => ['Todo o Subgrupo 02', $f['subgrupo'] . ' › ' . $f['subgrupo_02']],
    'subgrupo' => ['Todo o Subgrupo', $f['subgrupo']],
];
?>
<p><a href="<?= $base ?>/comercial/familias">‹ Famílias</a></p>

<section class="cartao">
    <div class="duas-colunas">
        <div>
            <h2><?= View::e(Familia::nome($f)) ?></h2>
            <dl class="dados" style="margin-top:1rem">
                <?php if ($f['secao'] !== ''): ?><div><dt>Seção</dt><dd><?= View::e($f['secao']) ?></dd></div><?php endif; ?>
                <div><dt>Subgrupo</dt><dd><a href="<?= $base ?>/comercial/produtos?<?= http_build_query(['subgrupo' => $f['subgrupo']]) ?>"><?= View::e($f['subgrupo']) ?></a></dd></div>
                <div><dt>Subgrupo 02</dt><dd><a href="<?= $base ?>/comercial/produtos?<?= http_build_query(['subgrupo' => $f['subgrupo'], 'subgrupo_02' => $f['subgrupo_02']]) ?>"><?= View::e($f['subgrupo_02']) ?></a></dd></div>
                <div><dt>Produtos</dt><dd><?= count($produtos) ?></dd></div>
            </dl>
            <?php if ($editar): ?>
                <form class="form-inline" style="margin-top:1.4rem" method="post" action="<?= $base ?>/comercial/familias/<?= (int) $f['id'] ?>">
                    <?= $csrf ?>
                    <div class="campo"><label for="nome_exibicao">Nome de exibição (opcional)</label>
                        <input id="nome_exibicao" name="nome_exibicao" value="<?= View::e($f['nome_exibicao'] ?? '') ?>" maxlength="160" placeholder="<?= View::e(Familia::nome(['nome_exibicao' => null] + $f)) ?>"></div>
                    <button type="submit" class="btn">Salvar nome</button>
                </form>
            <?php endif; ?>
        </div>
        <div class="foto foto-grande<?= $foto ? '' : ' foto-vazia' ?>"<?= $foto ? ' style="background-image:url(\'' . $base . '/uploads/familias/' . View::e($foto) . '\')"' : '' ?> role="img" aria-label="Foto da família">
            <?= $foto ? '' : Icone::svg('cabo') ?>
        </div>
    </div>
</section>

<?php if ($editar): ?>
    <section class="cartao">
        <h2>Fotos</h2>
        <p class="sub">Envie fotos próprias da Neocable (JPG, PNG ou WEBP, até 5 MB). Uma foto do Subgrupo vale para todas as famílias dele, a não ser que a família tenha a sua.</p>
        <div class="tabela-wrap"><table class="tabela">
            <thead><tr><th>Nível</th><th>Foto atual</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($niveis as $nivel => [$rotulo, $alvo]): ?>
                <?php $atual = $fotos[$nivel][Familia::chaveFoto($nivel, $f)] ?? null; ?>
                <tr>
                    <td><?= View::e($rotulo) ?><small><?= View::e($alvo) ?></small></td>
                    <td><?= $atual ? '<img src="' . $base . '/uploads/familias/' . View::e($atual) . '" alt="" style="height:48px;border-radius:8px">' : '<span class="vazio-texto">Sem foto</span>' ?></td>
                    <td>
                        <div class="linha-acoes">
                            <form class="linha-acoes" method="post" action="<?= $base ?>/comercial/familias/<?= (int) $f['id'] ?>/foto" enctype="multipart/form-data">
                                <?= $csrf ?><input type="hidden" name="nivel" value="<?= $nivel ?>">
                                <input type="file" name="foto" accept="image/jpeg,image/png,image/webp" required>
                                <button type="submit" class="btn btn-pequeno"><?= Icone::svg('upload') ?> Enviar</button>
                            </form>
                            <?php if ($atual): ?>
                                <form method="post" action="<?= $base ?>/comercial/familias/<?= (int) $f['id'] ?>/foto/remover" data-confirmar="Remover esta foto?">
                                    <?= $csrf ?><input type="hidden" name="nivel" value="<?= $nivel ?>">
                                    <button type="submit" class="btn btn-pequeno btn-perigo">Remover</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
<?php endif; ?>

<section class="cartao">
    <h2>Produtos da família</h2>
    <div class="tabela-wrap"><table class="tabela">
        <thead><tr><th>Código UNO</th><th>Descrição técnica</th><th>Un.</th></tr></thead>
        <tbody>
        <?php foreach ($produtos as $p): ?>
            <tr><td class="texto-mono"><a href="<?= $base ?>/comercial/produtos/<?= (int) $p['id'] ?>"><?= View::e($p['codigo_uno']) ?></a></td>
                <td><?= View::e($p['descricao_tecnica'] ?? '—') ?></td><td><?= View::e($p['unidade'] ?? '—') ?></td></tr>
        <?php endforeach; ?>
        <?php if ($produtos === []): ?><tr><td colspan="3">Nenhum produto ativo.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
