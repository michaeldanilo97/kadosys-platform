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
        </div>
        <div class="foto foto-grande<?= $foto ? '' : ' foto-vazia' ?>"<?= $foto ? ' style="background-image:url(\'' . $base . '/uploads/familias/' . View::e($foto) . '\')"' : '' ?> role="img" aria-label="Foto da família">
            <?= $foto ? '' : Icone::svg('cabo') ?>
        </div>
    </div>
</section>

<?php if ($editar): ?>
    <section class="cartao">
        <h2>Editar família</h2>
        <p class="sub">Regra: família = Subgrupo 02; no subgrupo NU, Subgrupo 02 + Seção. Se a planilha do cadastro ainda trouxer os valores antigos, a próxima importação vai criar de novo a família antiga e mostrar os produtos como alterados.</p>
        <form method="post" action="<?= $base ?>/comercial/familias/<?= (int) $f['id'] ?>">
            <?= $csrf ?>
            <div class="campos-2">
                <div class="campo"><label for="nome_exibicao">Nome de exibição (opcional)</label>
                    <input id="nome_exibicao" name="nome_exibicao" value="<?= View::e($f['nome_exibicao'] ?? '') ?>" maxlength="160" placeholder="<?= View::e(Familia::nome(['nome_exibicao' => null] + $f)) ?>"></div>
                <div class="campo"><label for="subgrupo">Subgrupo</label>
                    <input id="subgrupo" name="subgrupo" value="<?= View::e($f['subgrupo']) ?>" maxlength="120" required></div>
                <div class="campo"><label for="subgrupo_02">Subgrupo 02</label>
                    <input id="subgrupo_02" name="subgrupo_02" value="<?= View::e($f['subgrupo_02']) ?>" maxlength="120" required></div>
                <div class="campo"><label for="secao">Seção (só no subgrupo NU)</label>
                    <input id="secao" name="secao" value="<?= View::e($f['secao']) ?>" maxlength="60"></div>
            </div>
            <div class="form-acoes"><button type="submit" class="btn btn-primario">Salvar família</button></div>
        </form>
    </section>

    <section class="cartao">
        <h2>Excluir família</h2>
        <p class="sub">Os produtos não são excluídos: vão para a família escolhida (use isto para juntar duas famílias) ou ficam sem família. A foto própria desta família é apagada. Tudo fica no histórico.</p>
        <form class="form-inline" method="post" action="<?= $base ?>/comercial/familias/<?= (int) $f['id'] ?>/excluir" data-confirmar="Excluir a família <?= View::e(Familia::nome($f)) ?>?">
            <?= $csrf ?>
            <div class="campo"><label for="destino_id">Mover os <?= count($produtos) ?> produto(s) para</label>
                <select id="destino_id" name="destino_id">
                    <option value="">Deixar sem família</option>
                    <?php foreach ($outras as $o): ?>
                        <option value="<?= (int) $o['id'] ?>"><?= View::e(Familia::nome($o)) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <button type="submit" class="btn btn-perigo">Excluir família</button>
        </form>
    </section>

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
        <thead><tr><th>Código UNO</th><th>Descrição técnica</th><th>Un.</th><?php if ($editar): ?><th></th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($produtos as $p): ?>
            <tr><td class="texto-mono"><a href="<?= $base ?>/comercial/produtos/<?= (int) $p['id'] ?>"><?= View::e($p['codigo_uno']) ?></a></td>
                <td><?= View::e($p['descricao_tecnica'] ?? '—') ?></td><td><?= View::e($p['unidade'] ?? '—') ?></td>
                <?php if ($editar): ?>
                    <td><div class="linha-acoes">
                        <a class="btn btn-pequeno" href="<?= $base ?>/comercial/produtos/<?= (int) $p['id'] ?>/editar">Editar</a>
                        <?php if (isset($emUso[(int) $p['id']])): ?>
                            <span class="vazio-texto" title="Aparece em pedidos, notas ou tabelas de preços">em uso (desative na edição)</span>
                        <?php else: ?>
                            <form method="post" action="<?= $base ?>/comercial/produtos/<?= (int) $p['id'] ?>/excluir" data-confirmar="Excluir o produto <?= View::e($p['codigo_uno']) ?>?">
                                <?= $csrf ?><input type="hidden" name="voltar" value="/comercial/familias/<?= (int) $f['id'] ?>">
                                <button type="submit" class="btn btn-pequeno btn-perigo">Excluir</button>
                            </form>
                        <?php endif; ?>
                    </div></td>
                <?php endif; ?></tr>
        <?php endforeach; ?>
        <?php if ($produtos === []): ?><tr><td colspan="<?= $editar ? 4 : 3 ?>">Nenhum produto ativo.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
