<?php
use Neo\Core\Formato;
use Neo\Core\View;
use Neo\Models\Cliente;

$base = $config['base_path'] ?? '';
$editando = $cliente !== null;
$v = static fn (string $c): string => View::e($valores[$c] ?? '');
$frete = isset($valores['percentual_frete']) && $valores['percentual_frete'] !== null ? Formato::numero((string) $valores['percentual_frete']) : '';
$cnpj = isset($valores['cnpj']) && $valores['cnpj'] ? Formato::cnpj((string) $valores['cnpj']) : '';
$aliquota = isset($valores['aliquota_contingencia']) && $valores['aliquota_contingencia'] !== null ? Formato::numero((string) $valores['aliquota_contingencia']) : '';
?>
<p><a href="<?= $base ?>/comercial/clientes<?= $editando ? '/' . (int) $cliente['id'] : '' ?>">‹ Voltar</a></p>
<form class="cartao" method="post" action="<?= $base ?>/comercial/clientes<?= $editando ? '/' . (int) $cliente['id'] : '' ?>">
    <?= $csrf ?>
    <h2><?= $editando ? 'Editar ' . View::e($cliente['razao_social']) : 'Novo cliente' ?></h2>
    <p class="sub">O cadastro fica <strong>completo</strong> quando tem CNPJ, grupo econômico e % de frete. Toda alteração fica no histórico.</p>

    <p class="secao-form">Identificação</p>
    <div class="campos-2">
        <div class="campo"><label for="codigo_uno">Código UNO</label><input id="codigo_uno" name="codigo_uno" value="<?= $v('codigo_uno') ?>" maxlength="30" required>
            <small>Igual ao "Cod Cliente" dos relatórios do UNO.</small></div>
        <div class="campo"><label for="cnpj">CNPJ</label><input id="cnpj" name="cnpj" value="<?= View::e($cnpj) ?>" maxlength="18" inputmode="numeric" placeholder="00.000.000/0000-00" data-mascara-cnpj></div>
    </div>
    <div class="campos-2">
        <div class="campo"><label for="razao_social">Razão social</label><input id="razao_social" name="razao_social" value="<?= $v('razao_social') ?>" maxlength="190" required></div>
        <div class="campo"><label for="nome_fantasia">Nome fantasia</label><input id="nome_fantasia" name="nome_fantasia" value="<?= $v('nome_fantasia') ?>" maxlength="190"></div>
    </div>
    <div class="campos-2">
        <div class="campo"><label for="cidade">Cidade</label><input id="cidade" name="cidade" value="<?= $v('cidade') ?>" maxlength="120"></div>
        <div class="campo"><label for="uf">Estado</label>
            <select id="uf" name="uf"><option value="">—</option>
                <?php foreach (Formato::UFS as $uf): ?><option value="<?= $uf ?>"<?= ($valores['uf'] ?? '') === $uf ? ' selected' : '' ?>><?= $uf === 'EX' ? 'EX (exterior)' : $uf ?></option><?php endforeach; ?>
            </select></div>
    </div>

    <p class="secao-form">Comercial</p>
    <div class="campos-2">
        <div class="campo"><label for="grupo_economico_id">Grupo econômico</label>
            <select id="grupo_economico_id" name="grupo_economico_id"><option value="">Sem grupo</option>
                <?php foreach ($grupos as $g): ?>
                    <?php if ($g['ativo'] || (string) ($valores['grupo_economico_id'] ?? '') === (string) $g['id']): ?>
                        <option value="<?= (int) $g['id'] ?>"<?= (string) ($valores['grupo_economico_id'] ?? '') === (string) $g['id'] ? ' selected' : '' ?>><?= View::e($g['nome']) ?><?= $g['ativo'] ? '' : ' (inativo)' ?></option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
            <small>Trocar o grupo não altera o grupo gravado nos documentos já importados.</small></div>
        <div class="campo"><label for="percentual_frete">Percentual de frete (%)</label><input id="percentual_frete" name="percentual_frete" value="<?= View::e($frete) ?>" inputmode="decimal" placeholder="Ex.: 5 ou 5,25">
            <small>Vazio = não informado. Como o frete entra na comparação de preços (CIF/FOB) será definido antes da Fase 4.</small></div>
    </div>
    <div class="campos-2">
        <div class="campo"><label for="aliquota_contingencia">Alíquota padrão de contingência</label>
            <select id="aliquota_contingencia" name="aliquota_contingencia"><option value="">Não configurada</option>
                <?php foreach (Cliente::ALIQUOTAS as $a): ?><option value="<?= $a ?>"<?= $aliquota === $a ? ' selected' : '' ?>><?= $a ?>%</option><?php endforeach; ?>
            </select>
            <small>Guardada para uso futuro. Quando (e se) ela substitui a alíquota identificada será definido na Fase 4.</small></div>
        <?php if ($editando): ?>
            <div class="campo"><label for="ativo">Situação</label>
                <select id="ativo" name="ativo"><option value="1"<?= !empty($valores['ativo']) ? ' selected' : '' ?>>Ativo</option><option value="0"<?= empty($valores['ativo']) ? ' selected' : '' ?>>Inativo</option></select></div>
        <?php endif; ?>
    </div>

    <div class="form-acoes">
        <a class="btn" href="<?= $base ?>/comercial/clientes<?= $editando ? '/' . (int) $cliente['id'] : '' ?>">Cancelar</a>
        <button type="submit" class="btn btn-primario"><?= $editando ? 'Salvar alterações' : 'Cadastrar cliente' ?></button>
    </div>
</form>
