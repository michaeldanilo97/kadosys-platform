<?php
/** @var array $p @var array $itens */
use Neo\Core\Formato;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Proposta;
use Neo\Models\TabelaPreco;

$base = $config['base_path'] ?? '';
$url = $base . '/comercial/propostas/' . (int) $p['id'];
$pct = static fn (?string $v): string => $v === null ? '—' : Formato::numero($v) . '%';
?>
<section class="cartao">
    <div class="cabecalho-acoes">
        <div><h2><?= Icone::svg('proposta') ?> Proposta nº <?= Proposta::numero((int) $p['id']) ?></h2>
            <p class="sub" style="margin:0">Criada por <?= View::e((string) $p['usuario_nome']) ?> em <?= Formato::dataHora($p['created_at']) ?><?= $p['updated_at'] !== $p['created_at'] ? ' · atualizada em ' . Formato::dataHora($p['updated_at']) : '' ?></p></div>
        <div class="linha-acoes">
            <a class="btn" href="<?= $url ?>/editar"><?= Icone::svg('editar') ?> Editar</a>
            <a class="btn" href="<?= $base ?>/comercial/propostas/nova?duplicar=<?= (int) $p['id'] ?>" title="Nova proposta com as mesmas linhas, com os preços da tabela vigente"><?= Icone::svg('copiar') ?> Duplicar</a>
            <form method="post" action="<?= $url ?>/excluir" data-confirmar="Excluir a proposta nº <?= Proposta::numero((int) $p['id']) ?>? Esta ação não pode ser desfeita.">
                <?= $csrf ?><button class="btn btn-perigo" type="submit"><?= Icone::svg('lixeira') ?> Excluir</button></form>
        </div>
    </div>
    <dl class="dados">
        <div><dt>Cliente</dt><dd><?= View::e($p['cliente_nome']) ?><?= $p['cliente_codigo'] !== null ? ' <small class="texto-mono">(' . View::e($p['cliente_codigo']) . ')</small>' : '' ?></dd></div>
        <div><dt>Coluna de ICMS</dt><dd><?= View::e(TabelaPreco::COLUNAS[$p['coluna_icms']] ?? $p['coluna_icms']) ?></dd></div>
        <div><dt>Tabela de preços</dt><dd><?= View::e(TabelaPreco::competenciaTexto($p['tabela_competencia'])) ?></dd></div>
        <div><dt>Validade</dt><dd><?= $p['validade'] ? date('d/m/Y', strtotime($p['validade'])) : '—' ?></dd></div>
        <div><dt>Condição de pagamento</dt><dd><?= View::e((string) ($p['condicao_pagamento'] ?? '—')) ?></dd></div>
        <div><dt>Total</dt><dd><b>R$ <?= Formato::valor($p['total']) ?></b></dd></div>
    </dl>
</section>

<section class="cartao">
    <div class="tabela-wrap"><table class="tabela tabela-proposta-ver">
        <thead><tr><th>#</th><th>Código</th><th>Descrição</th><th>Un.</th><th class="num">Qtd.</th><th class="num">Preço tabela</th><th class="num">Desc.</th><th class="num">Frete</th><th class="num">Preço final</th><th class="num">Target</th><th class="num">Dif. target</th><th class="num">Total</th></tr></thead>
        <tbody>
        <?php foreach ($itens as $i): ?>
            <tr>
                <td class="pos"><?= (int) $i['ordem'] ?></td>
                <td class="texto-mono"><?= View::e($i['produto_codigo']) ?></td>
                <td><?= View::e((string) ($i['descricao'] ?? '—')) ?></td>
                <td><?= View::e((string) ($i['unidade'] ?? '—')) ?></td>
                <td class="num"><?= Formato::valor($i['quantidade'], 3) ?></td>
                <td class="num" title="<?= View::e(TabelaPreco::semZeros($i['preco_tabela'])) ?>">R$ <?= Formato::valor($i['preco_tabela'], 4) ?></td>
                <td class="num"><?= $pct($i['desconto']) ?></td>
                <td class="num"><?= $pct($i['frete']) ?></td>
                <td class="num"><b>R$ <?= Formato::valor($i['preco_final'], 4) ?></b></td>
                <td class="num"><?= $i['preco_target'] !== null ? 'R$ ' . Formato::valor($i['preco_target'], 4) : '—' ?></td>
                <td class="num"><?= $i['dif_target'] !== null ? '<span class="' . ((float) $i['dif_target'] > 0 ? 'pct-abaixo' : 'pct-acima') . '">' . ((float) $i['dif_target'] > 0 ? '+' : '') . Formato::valor($i['dif_target']) . '%</span>' : '—' ?></td>
                <td class="num"><b>R$ <?= Formato::valor($i['total']) ?></b></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td colspan="11" class="num"><b>Total da proposta</b></td><td class="num total-geral">R$ <?= Formato::valor($p['total']) ?></td></tr></tfoot>
    </table></div>
    <p class="sub" style="margin:0.8rem 0 0">Dif. target: quanto o preço final está acima (+) ou abaixo (−) do preço target do cliente.</p>
    <?php if (!empty($p['observacoes'])): ?><h3 class="secao-form">Observações</h3><p style="white-space:pre-line;margin:0"><?= View::e($p['observacoes']) ?></p><?php endif; ?>
</section>

<section class="cartao">
    <h2><?= Icone::svg('imprimir') ?> Gerar PDF</h2>
    <p class="sub">Abre a proposta formatada para A4. Na janela de impressão, escolha <b>Salvar como PDF</b>.</p>
    <form method="get" action="<?= $url ?>/imprimir" target="_blank" class="opcoes-pdf">
        <input type="hidden" name="auto" value="1">
        <input type="hidden" name="tabela" value="0"><label class="check"><input type="checkbox" name="tabela" value="1" checked> Mostrar preço de tabela e desconto</label>
        <input type="hidden" name="frete" value="0"><label class="check"><input type="checkbox" name="frete" value="1" checked> Mostrar frete</label>
        <input type="hidden" name="target" value="0"><label class="check"><input type="checkbox" name="target" value="1"> Mostrar preço target e diferença</label>
        <button class="btn btn-primario" type="submit"><?= Icone::svg('imprimir') ?> Gerar PDF</button>
    </form>
</section>

<?php if (!empty($materiaisMkt)): ?>
<section class="cartao mkt-na-proposta">
    <div class="cartao-cabecalho"><div><h2><?= Icone::svg('vitrine') ?> Materiais para enviar com esta proposta</h2><p class="sub">Catálogos e fichas do marketing para os cabos desta proposta. O link mostra quando o cliente abrir.</p></div></div>
    <div class="mkt-mini-grade">
        <?php foreach ($materiaisMkt as $mm): [$mr, $mi, $mc] = \Neo\Models\MktMaterial::TIPOS[$mm['tipo']] ?? \Neo\Models\MktMaterial::TIPOS['outro']; ?>
            <div class="mkt-mini" style="--tipo: <?= $mc ?>">
                <?php if ($mm['previa']): ?><img src="<?= ($config['base_path'] ?? '') ?>/comercial/vitrine/<?= (int) $mm['id'] ?>/previa" alt="" loading="lazy"><?php else: ?><span class="mkt-thumb-ic"><?= $mi ?></span><?php endif; ?>
                <span><small><?= View::e($mr) ?></small><a href="<?= ($config['base_path'] ?? '') ?>/comercial/vitrine/<?= (int) $mm['id'] ?>"><?= View::e($mm['titulo']) ?></a></span>
                <?php if ($mm['compartilhavel']): ?><button type="button" class="btn btn-primario btn-pequeno" data-mkt-enviar="<?= (int) $mm['id'] ?>" data-titulo="<?= View::e($mm['titulo']) ?>" data-para="<?= View::e((string) $p['cliente_nome']) ?>"><?= Icone::svg('compartilhar') ?> Enviar</button><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php $b = $config['base_path'] ?? ''; require __DIR__ . '/../marketing/partes-compartilhar.php'; ?>
<?php endif; ?>

