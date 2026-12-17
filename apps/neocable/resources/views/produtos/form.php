<?php
use Neo\Core\View;
use Neo\Models\Familia;
use Neo\Models\Produto;

$base = $config['base_path'] ?? '';
$editando = $produto !== null;
$v = static fn (string $c): string => View::e($valores[$c] ?? '');
?>
<p><a href="<?= $base ?>/comercial/produtos<?= $editando ? '/' . (int) $produto['id'] : '' ?>">‹ Voltar</a></p>
<form class="cartao" method="post" action="<?= $base ?>/comercial/produtos<?= $editando ? '/' . (int) $produto['id'] : '' ?>">
    <?= $csrf ?>
    <h2><?= $editando ? 'Editar ' . View::e($produto['codigo_uno']) : 'Novo produto' ?></h2>
    <p class="sub">Para cadastrar muitos produtos de uma vez, use "Importar cadastro" com a planilha da tabela de produtos.</p>

    <div class="campos-2">
        <div class="campo"><label for="codigo_uno">Código UNO</label><input id="codigo_uno" name="codigo_uno" value="<?= $v('codigo_uno') ?>" maxlength="40" required></div>
        <div class="campo"><label for="unidade">Unidade de medida</label>
            <select id="unidade" name="unidade" required><option value="">Escolha…</option>
                <?php foreach (Produto::UNIDADES as $u => $r): ?><option value="<?= $u ?>"<?= ($valores['unidade'] ?? '') === $u ? ' selected' : '' ?>><?= $r ?></option><?php endforeach; ?>
            </select>
            <?php if ($editando): ?><small>Atenção: a unidade é usada para validar as quantidades dos relatórios.</small><?php endif; ?></div>
    </div>
    <div class="campo"><label for="descricao_tecnica">Descrição técnica</label><input id="descricao_tecnica" name="descricao_tecnica" value="<?= $v('descricao_tecnica') ?>" maxlength="500"></div>
    <div class="campo"><label for="descricao_comercial">Descrição comercial</label><input id="descricao_comercial" name="descricao_comercial" value="<?= $v('descricao_comercial') ?>" maxlength="500"></div>
    <div class="campos-2">
        <div class="campo"><label for="tabela_preco_grupo">Agrupamento da tabela de preços</label><input id="tabela_preco_grupo" name="tabela_preco_grupo" value="<?= $v('tabela_preco_grupo') ?>" maxlength="160">
            <small>Coluna "TABELA PRECO" da planilha.</small></div>
        <div class="campo"><label for="familia_id">Família</label>
            <select id="familia_id" name="familia_id"><option value="">Sem família</option>
                <?php foreach ($familias as $f): ?><option value="<?= (int) $f['id'] ?>"<?= (string) ($valores['familia_id'] ?? '') === (string) $f['id'] ? ' selected' : '' ?>><?= View::e(Familia::nome($f)) ?></option><?php endforeach; ?>
            </select>
            <small>Novas famílias surgem pela importação do cadastro.</small></div>
    </div>
    <div class="campo"><label for="secao">Seção (bitola)</label><input id="secao" name="secao" value="<?= $v('secao') ?>" maxlength="60">
        <small>Coluna "SECAO" da planilha.</small></div>
    <?php if ($editando): ?>
        <div class="campo" style="max-width:260px"><label for="ativo">Situação</label>
            <select id="ativo" name="ativo"><option value="1"<?= !empty($valores['ativo']) ? ' selected' : '' ?>>Ativo</option><option value="0"<?= empty($valores['ativo']) ? ' selected' : '' ?>>Inativo</option></select></div>
    <?php endif; ?>

    <div class="form-acoes">
        <a class="btn" href="<?= $base ?>/comercial/produtos<?= $editando ? '/' . (int) $produto['id'] : '' ?>">Cancelar</a>
        <button type="submit" class="btn btn-primario"><?= $editando ? 'Salvar alterações' : 'Cadastrar produto' ?></button>
    </div>
</form>
