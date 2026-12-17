<?php
use Neo\Core\Formato;
use Neo\Core\View;

$base = $config['base_path'] ?? '';
$editar = $usuario->pode('comercial.grupos.editar');
$verClientes = $usuario->pode('comercial.clientes.ver');
$rotulos = ['nome' => 'Nome', 'ativo' => 'Situação'];
$formatarValor = static fn (string $c, ?string $v): string => $c === 'ativo' ? ($v === '1' ? 'Ativo' : ($v === null ? '—' : 'Inativo')) : ($v ?? '—');
?>
<p><a href="<?= $base ?>/comercial/grupos">‹ Grupos econômicos</a></p>

<section class="cartao">
    <div class="cabecalho-acoes">
        <div>
            <h2><?= View::e($grupo['nome']) ?></h2>
            <p class="sub" style="margin:0"><?= count($clientes) ?> cliente<?= count($clientes) === 1 ? '' : 's' ?> associado<?= count($clientes) === 1 ? '' : 's' ?> ·
                <span class="etiqueta <?= $grupo['ativo'] ? 'etiqueta-ok' : 'etiqueta-off' ?>"><?= $grupo['ativo'] ? 'Ativo' : 'Inativo' ?></span></p>
        </div>
        <?php if ($usuario->pode('comercial.vendas')): ?><a class="btn" href="<?= $base ?>/comercial/grupos/<?= (int) $grupo['id'] ?>/consumo">Consolidado do grupo</a><?php endif; ?>
    </div>
    <?php if ($editar): ?>
        <form class="form-inline" method="post" action="<?= $base ?>/comercial/grupos/<?= (int) $grupo['id'] ?>">
            <?= $csrf ?>
            <div class="campo">
                <label for="nome">Nome</label>
                <input id="nome" name="nome" value="<?= View::e($grupo['nome']) ?>" maxlength="120" required>
            </div>
            <div class="campo" style="max-width:200px">
                <label for="ativo">Situação</label>
                <select id="ativo" name="ativo">
                    <option value="1"<?= $grupo['ativo'] ? ' selected' : '' ?>>Ativo</option>
                    <option value="0"<?= !$grupo['ativo'] ? ' selected' : '' ?>>Inativo</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primario">Salvar</button>
        </form>
    <?php endif; ?>
</section>

<section class="cartao">
    <h2>Clientes do grupo</h2>
    <p class="sub">Trocar o grupo de um cliente não muda os documentos já importados: eles guardam o grupo da época.</p>
    <?php if ($clientes === []): ?>
        <p class="vazio-texto">Nenhum cliente associado.</p>
    <?php else: ?>
        <div class="tabela-wrap">
            <table class="tabela">
                <thead><tr><th>Código UNO</th><th>Cliente</th><th>Cidade / UF</th><th>Frete</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($clientes as $c): ?>
                    <tr>
                        <td class="texto-mono"><?= View::e($c['codigo_uno']) ?></td>
                        <td><?php if ($verClientes): ?><a href="<?= $base ?>/comercial/clientes/<?= (int) $c['id'] ?>"><?= View::e($c['razao_social']) ?></a><?php else: ?><?= View::e($c['razao_social']) ?><?php endif; ?>
                            <?php if (!$c['ativo']): ?><span class="etiqueta etiqueta-off">Inativo</span><?php endif; ?></td>
                        <td><?= View::e(trim(($c['cidade'] ?? '') . ' / ' . ($c['uf'] ?? ''), ' /')) ?: '—' ?></td>
                        <td><?= $c['percentual_frete'] !== null ? View::e(Formato::numero($c['percentual_frete'])) . '%' : '<span class="etiqueta etiqueta-cobre">Sem frete</span>' ?></td>
                        <td>
                            <?php if ($editar): ?>
                                <form method="post" action="<?= $base ?>/comercial/grupos/<?= (int) $grupo['id'] ?>/desassociar" data-confirmar="Retirar <?= View::e($c['razao_social']) ?> deste grupo?">
                                    <?= $csrf ?><input type="hidden" name="cliente_id" value="<?= (int) $c['id'] ?>">
                                    <button type="submit" class="btn btn-pequeno">Retirar</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($editar && $grupo['ativo'] && ($semGrupo !== [] || $outros !== [])): ?>
        <form class="form-inline" style="margin-top:1.2rem" method="post" action="<?= $base ?>/comercial/grupos/<?= (int) $grupo['id'] ?>/associar">
            <?= $csrf ?>
            <div class="campo">
                <label for="cliente_id">Associar cliente</label>
                <select id="cliente_id" name="cliente_id" required>
                    <option value="">Escolha…</option>
                    <?php if ($semGrupo !== []): ?>
                        <optgroup label="Sem grupo">
                            <?php foreach ($semGrupo as $c): ?><option value="<?= (int) $c['id'] ?>"><?= View::e($c['codigo_uno'] . ' · ' . $c['razao_social']) ?></option><?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <?php if ($outros !== []): ?>
                        <optgroup label="Em outro grupo (será transferido)">
                            <?php foreach ($outros as $c): ?><option value="<?= (int) $c['id'] ?>"><?= View::e($c['codigo_uno'] . ' · ' . $c['razao_social'] . ' (' . $c['grupo_nome'] . ')') ?></option><?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primario">Associar</button>
        </form>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../partes/alteracoes.php'; ?>

<?php if ($editar && $podeExcluir): ?>
    <form method="post" action="<?= $base ?>/comercial/grupos/<?= (int) $grupo['id'] ?>/excluir" data-confirmar="Excluir o grupo <?= View::e($grupo['nome']) ?>?" style="margin-top:1.25rem">
        <?= $csrf ?><button type="submit" class="btn btn-perigo">Excluir grupo</button>
    </form>
<?php endif; ?>
