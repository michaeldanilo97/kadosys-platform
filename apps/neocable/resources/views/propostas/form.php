<?php
/** @var ?array $p @var ?array $tabela @var array $cab @var array $linhas @var array $clientes */
use Neo\Core\Formato;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\TabelaPreco;

$base = $config['base_path'] ?? '';
$acao = $base . '/comercial/propostas' . ($p !== null ? '/' . (int) $p['id'] : '');
$linhaHtml = static function (array $l) use ($base): string {
    $campo = static fn (string $nome, string $valor, string $extra = ''): string => '<input name="' . $nome . '[]" value="' . View::e($valor) . '" ' . $extra . '>';

    return '<tr class="linha-proposta" data-linha>'
        . '<td class="col-n" data-n></td>'
        . '<td class="col-codigo">' . $campo('codigo', $l['codigo'], 'data-campo="codigo" autocomplete="off" spellcheck="false" placeholder="Código" aria-label="Código"') . '</td>'
        . '<td class="col-desc"><span data-descricao class="desc-texto"></span></td>'
        . '<td class="col-un" data-unidade>—</td>'
        . '<td class="col-num">' . $campo('quantidade', $l['quantidade'], 'data-campo="quantidade" inputmode="decimal" placeholder="0" aria-label="Quantidade"') . '</td>'
        . '<td class="num" data-preco-tabela>—</td>'
        . '<td class="col-pct">' . $campo('desconto', $l['desconto'], 'data-campo="desconto" inputmode="decimal" placeholder="0" aria-label="Desconto %"') . '</td>'
        . '<td class="col-pct">' . $campo('frete', $l['frete'], 'data-campo="frete" inputmode="decimal" placeholder="0" aria-label="Frete %"') . '</td>'
        . '<td class="num destaque" data-preco-final>—</td>'
        . '<td class="col-num">' . $campo('target', $l['target'], 'data-campo="target" inputmode="decimal" placeholder="—" aria-label="Preço target"') . '</td>'
        . '<td class="num" data-dif>—</td>'
        . '<td class="num destaque" data-total>—</td>'
        . '<td class="col-acao"><button type="button" class="botao-icone botao-mini" data-remover title="Excluir linha" aria-label="Excluir linha">' . \Neo\Core\Icone::svg('lixeira') . '</button></td>'
        . '</tr>';
};
?>
<form method="post" action="<?= $acao ?>" class="proposta" data-proposta-form data-consulta="<?= $base ?>/comercial/precos/consulta" data-tabela="<?= $tabela['id'] ?? '' ?>" novalidate>
    <?= $csrf ?>

    <?php if ($tabela === null): ?>
        <div class="alerta alerta-erro">Nenhuma tabela de preços vigente importada. Importe a tabela do mês em Tabelas de preços para montar propostas.</div>
    <?php endif; ?>

    <section class="cartao proposta-cab">
        <div class="cartao-cabecalho">
            <div><h2><?= Icone::svg('proposta') ?> <?= $p === null ? 'Nova proposta' : 'Proposta nº ' . View::e(\Neo\Models\Proposta::numero((int) $p['id'])) ?></h2>
                <p class="sub">Preços da tabela <?= $tabela ? '<b>' . View::e(TabelaPreco::competenciaTexto($tabela['competencia'])) . '</b>' : '—' ?>, sem IPI, por unidade (MT ou KG). Preço final = tabela × (1 − desconto%) × (1 + frete%), com 4 casas.<?= $p !== null ? ' Na edição a proposta continua com a mesma tabela.' : '' ?></p></div>
        </div>
        <div class="grade-cab">
            <div class="campo largo">
                <label for="cliente">Cliente</label>
                <input id="cliente" name="cliente" list="clientes-lista" value="<?= View::e($cab['cliente']) ?>" placeholder="Código UNO ou nome do cliente" autocomplete="off" required data-cliente>
                <small data-cliente-info>Escolha da lista para ligar ao cadastro, ou digite o nome.</small>
            </div>
            <div class="campo">
                <label for="coluna">Coluna de ICMS</label>
                <select id="coluna" name="coluna" required data-coluna>
                    <option value="">Escolha…</option>
                    <?php foreach (TabelaPreco::COLUNAS as $c => $rot): ?><option value="<?= $c ?>"<?= $cab['coluna'] === (string) $c ? ' selected' : '' ?>><?= $rot ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="campo"><label for="validade">Validade</label><input type="date" id="validade" name="validade" value="<?= View::e($cab['validade']) ?>"></div>
            <div class="campo"><label for="condicao">Condição de pagamento</label><input id="condicao" name="condicao" value="<?= View::e($cab['condicao']) ?>" maxlength="160" placeholder="Ex.: 28 dias"></div>
        </div>
        <div class="padroes">
            <div class="campo"><label for="desc-padrao">Desconto padrão %</label><input id="desc-padrao" inputmode="decimal" placeholder="0" data-padrao="desconto"></div>
            <div class="campo"><label for="frete-padrao">Frete %</label><input id="frete-padrao" inputmode="decimal" placeholder="0" data-padrao="frete"></div>
            <button type="button" class="btn" data-aplicar-padrao>Aplicar a todas as linhas</button>
            <small class="padroes-dica">Linhas novas já entram com esses percentuais. Cada linha pode ter o seu.</small>
        </div>
    </section>

    <section class="cartao">
        <div class="icms-linhas" data-icms-barra>
            <span class="icms-rotulo">ICMS dos preços</span>
            <div class="segmentado" role="group" aria-label="Coluna de ICMS da tabela">
                <?php foreach (TabelaPreco::COLUNAS as $c => $rot): ?><button type="button" data-icms="<?= $c ?>" aria-pressed="false"><?= $rot ?></button><?php endforeach; ?>
            </div>
            <small class="icms-aviso" data-icms-aviso>Escolha o ICMS para puxar os preços da tabela.</small>
        </div>
        <div class="alerta alerta-icms" role="alert" data-icms-alerta hidden><?= Icone::svg('alerta') ?> <span><b>Escolha o ICMS antes de lançar os itens.</b> Sem a coluna de ICMS (18%, 12%, 7%, 4% ou EXP) o preço da tabela não é puxado.</span></div>
        <div class="tabela-wrap">
            <table class="tabela tabela-proposta">
                <thead><tr>
                    <th class="col-n">#</th><th>Código</th><th>Descrição</th><th>Un.</th><th class="num">Qtd.</th><th class="num">Preço tabela</th>
                    <th class="num">Desc. %</th><th class="num">Frete %</th><th class="num">Preço final</th><th class="num">Target</th><th class="num" title="Preço final comparado ao target do cliente">Dif. target</th><th class="num">Total</th><th></th>
                </tr></thead>
                <tbody data-linhas>
                    <?php foreach ($linhas as $l): ?><?= $linhaHtml($l) ?><?php endforeach; ?>
                </tbody>
                <tfoot><tr><td colspan="11" class="num">Total da proposta</td><td class="num total-geral" data-total-geral>—</td><td></td></tr></tfoot>
            </table>
        </div>
        <div class="linha-acoes proposta-rodape">
            <button type="button" class="btn" data-adicionar><?= Icone::svg('mais') ?> Incluir linha</button>
            <small>Dica: tecle <kbd>/</kbd> para pesquisar um código no topo e use "Adicionar à proposta". Enter no código busca o preço.</small>
        </div>
    </section>

    <section class="cartao">
        <div class="campo" style="margin:0"><label for="observacoes">Observações</label>
            <textarea id="observacoes" name="observacoes" rows="3" maxlength="2000" placeholder="Saem no PDF da proposta"><?= View::e($cab['observacoes']) ?></textarea></div>
    </section>

    <div class="form-acoes barra-salvar">
        <span class="resumo-salvar" data-resumo></span>
        <a class="btn" href="<?= $base ?>/comercial/propostas<?= $p !== null ? '/' . (int) $p['id'] : '' ?>">Cancelar</a>
        <button type="submit" class="btn btn-primario"<?= $tabela === null ? ' disabled' : '' ?>>Salvar proposta</button>
    </div>
</form>

<template id="linha-modelo"><?= $linhaHtml(['codigo' => '', 'quantidade' => '', 'desconto' => '', 'frete' => '', 'target' => '']) ?></template>

<datalist id="clientes-lista">
    <?php foreach ($clientes as $cli): ?><option value="<?= View::e($cli['codigo_uno'] . ' · ' . $cli['razao_social']) ?>" data-frete="<?= View::e(Formato::numero($cli['percentual_frete'])) ?>"></option><?php endforeach; ?>
</datalist>
