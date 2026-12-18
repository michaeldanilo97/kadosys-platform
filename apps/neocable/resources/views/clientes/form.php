<?php
use Neo\Core\Formato;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Cliente;

$base = $config['base_path'] ?? '';
$editando = $cliente !== null;
$v = static fn (string $c): string => View::e($valores[$c] ?? '');
$frete = isset($valores['percentual_frete']) && $valores['percentual_frete'] !== null ? Formato::numero((string) $valores['percentual_frete']) : '';
$cnpj = isset($valores['cnpj']) && $valores['cnpj'] ? Formato::cnpj((string) $valores['cnpj']) : '';
$cep = isset($valores['cep']) && $valores['cep'] ? substr((string) $valores['cep'], 0, 5) . '-' . substr((string) $valores['cep'], 5) : '';
$aliquota = isset($valores['aliquota_contingencia']) && $valores['aliquota_contingencia'] !== null ? Formato::numero((string) $valores['aliquota_contingencia']) : '';
?>
<p><a href="<?= $base ?>/comercial/clientes<?= $editando ? '/' . (int) $cliente['id'] : '' ?>">‹ Voltar</a></p>
<form class="cartao" data-cliente-form method="post" action="<?= $base ?>/comercial/clientes<?= $editando ? '/' . (int) $cliente['id'] : '' ?>">
    <?= $csrf ?>
    <h2><?= $editando ? 'Editar ' . View::e($cliente['razao_social']) : 'Novo cliente' ?></h2>
    <p class="sub">O cadastro fica <strong>completo</strong> quando tem CNPJ, grupo econômico e % de frete. Toda alteração fica no histórico.</p>

    <p class="secao-form">Identificação</p>
    <div class="campos-2">
        <div class="campo"><label for="codigo_uno">Código UNO</label><input id="codigo_uno" name="codigo_uno" value="<?= $v('codigo_uno') ?>" maxlength="30" required>
            <small>Igual ao "Cod Cliente" dos relatórios do UNO.</small></div>
        <div class="campo"><label for="cnpj">CNPJ</label>
            <div class="campo-acao">
                <input id="cnpj" name="cnpj" value="<?= View::e($cnpj) ?>" maxlength="18" inputmode="numeric" placeholder="00.000.000/0000-00" data-mascara-cnpj data-cnpj>
                <button type="button" class="btn" data-buscar-cnpj><?= Icone::svg('busca') ?> Buscar na Receita</button>
            </div>
            <small data-cnpj-status>Digite o CNPJ: razão social, endereço, cidade, estado e ICMS são preenchidos sozinhos (dados públicos da Receita Federal).</small></div>
    </div>
    <div class="campos-2">
        <div class="campo"><label for="razao_social">Razão social</label><input id="razao_social" name="razao_social" value="<?= $v('razao_social') ?>" maxlength="190" required></div>
        <div class="campo"><label for="nome_fantasia">Nome fantasia</label><input id="nome_fantasia" name="nome_fantasia" value="<?= $v('nome_fantasia') ?>" maxlength="190"></div>
    </div>
    <p class="secao-form">Endereço</p>
    <div class="campos-endereco">
        <div class="campo"><label for="cep">CEP</label><input id="cep" name="cep" value="<?= View::e($cep) ?>" maxlength="9" inputmode="numeric" placeholder="00000-000"></div>
        <div class="campo"><label for="logradouro">Logradouro</label><input id="logradouro" name="logradouro" value="<?= $v('logradouro') ?>" maxlength="190"></div>
        <div class="campo"><label for="numero">Número</label><input id="numero" name="numero" value="<?= $v('numero') ?>" maxlength="20"></div>
    </div>
    <div class="campos-2">
        <div class="campo"><label for="complemento">Complemento</label><input id="complemento" name="complemento" value="<?= $v('complemento') ?>" maxlength="120"></div>
        <div class="campo"><label for="bairro">Bairro</label><input id="bairro" name="bairro" value="<?= $v('bairro') ?>" maxlength="120"></div>
    </div>
    <div class="campos-2">
        <div class="campo"><label for="cidade">Cidade</label><input id="cidade" name="cidade" value="<?= $v('cidade') ?>" maxlength="120"></div>
        <div class="campo"><label for="uf">Estado</label>
            <select id="uf" name="uf" data-uf-cliente><option value="">—</option>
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
        <div class="campo"><label for="aliquota_contingencia">ICMS do cliente</label>
            <select id="aliquota_contingencia" name="aliquota_contingencia" data-icms-cliente data-icms-uf='<?= View::e(json_encode(Cliente::ICMS_POR_UF)) ?>'><option value="">Não configurado</option>
                <?php foreach (Cliente::ALIQUOTAS as $a): ?><option value="<?= $a ?>"<?= $aliquota === $a ? ' selected' : '' ?>><?= $a ?>%</option><?php endforeach; ?>
            </select>
            <small data-icms-dica>Preenchido pelo estado, saindo de SP: SP 18%; Sul e Sudeste (menos ES) 12%; demais estados e ES 7%; exterior 0%. Pode trocar (ex.: 4% para importado).</small></div>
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
