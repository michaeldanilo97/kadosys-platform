<?php
/** @var array $p @var array $itens @var array $mostrar @var bool $auto */
use Neo\Core\Formato;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Proposta;
use Neo\Models\TabelaPreco;

$numero = Proposta::numero((int) $p['id']);
$pct = static fn (?string $v): string => $v === null ? '—' : Formato::numero($v) . '%';
$colunas = 7 + ($mostrar['tabela'] ? 2 : 0) + ($mostrar['frete'] ? 1 : 0) + ($mostrar['target'] ? 2 : 0);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<title>Proposta <?= $numero ?> - <?= View::e($p['cliente_nome']) ?></title>
<style>
    @page { size: A4 landscape; margin: 12mm; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "Inter", system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #0F172A; font-size: 11px; line-height: 1.45; background: #EEF2F7; }
    .folha { max-width: 297mm; margin: 0 auto; padding: 14mm; background: #fff; }
    .barra { max-width: 297mm; margin: 0 auto; padding: 12px 0; display: flex; gap: 8px; justify-content: flex-end; }
    .barra button { font: inherit; font-size: 13px; font-weight: 600; padding: 8px 14px; border-radius: 8px; border: 1px solid #CBD5E1; background: #fff; cursor: pointer; }
    .barra button.prim { background: #0D9488; color: #fff; border-color: #0D9488; }
    header.topo { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; padding-bottom: 12px; border-bottom: 2px solid #0D9488; }
    .marca { display: flex; align-items: center; gap: 10px; }
    .marca .simbolo { width: 34px; height: 34px; border-radius: 9px; display: grid; place-items: center; background: linear-gradient(135deg, #2DD4BF, #0EA5E9); color: #04111A; }
    .marca .simbolo svg { width: 22px; height: 22px; }
    .marca strong { display: block; font-size: 16px; }
    .marca span { font-size: 9px; letter-spacing: 0.2em; text-transform: uppercase; color: #64748B; }
    .titulo { text-align: right; }
    .titulo h1 { margin: 0; font-size: 18px; letter-spacing: -0.01em; }
    .titulo p { margin: 2px 0 0; color: #475569; }
    .dados { display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 8px 16px; margin: 14px 0; }
    .dados div { padding: 8px 10px; border: 1px solid #E2E8F0; border-radius: 8px; }
    .dados dt { font-size: 8.5px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #64748B; }
    .dados dd { margin: 2px 0 0; font-size: 12px; font-weight: 600; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; font-size: 8.5px; letter-spacing: 0.06em; text-transform: uppercase; color: #475569; background: #F1F5F9; padding: 6px 6px; border-bottom: 1px solid #CBD5E1; }
    td { padding: 6px 6px; border-bottom: 1px solid #E2E8F0; vertical-align: top; }
    tr { page-break-inside: avoid; }
    .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 10px; white-space: nowrap; }
    .forte { font-weight: 700; }
    tfoot td { border-bottom: 0; border-top: 2px solid #0F172A; font-size: 13px; font-weight: 700; padding-top: 8px; }
    .obs { margin-top: 14px; padding: 10px 12px; border-radius: 8px; background: #F8FAFC; border: 1px solid #E2E8F0; white-space: pre-line; }
    .obs b { display: block; font-size: 8.5px; letter-spacing: 0.08em; text-transform: uppercase; color: #64748B; margin-bottom: 2px; }
    .rodape { margin-top: 14px; display: flex; justify-content: space-between; color: #64748B; font-size: 9.5px; }
    @media print {
        body { background: #fff; }
        .barra { display: none; }
        .folha { padding: 0; max-width: none; }
        th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .marca .simbolo { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
</style>
</head>
<body>
<div class="barra">
    <button type="button" onclick="window.close()">Fechar</button>
    <button type="button" class="prim" onclick="window.print()">Salvar em PDF / Imprimir</button>
</div>
<main class="folha">
    <header class="topo">
        <div class="marca"><span class="simbolo"><?= Icone::marca() ?></span><div><strong>Neocable</strong><span>Proposta comercial</span></div></div>
        <div class="titulo">
            <h1>Proposta nº <?= $numero ?></h1>
            <p>Emitida em <?= date('d/m/Y', strtotime((string) $p['updated_at'])) ?><?= $p['validade'] ? ' · válida até ' . date('d/m/Y', strtotime($p['validade'])) : '' ?></p>
        </div>
    </header>

    <dl class="dados">
        <div><dt>Cliente</dt><dd><?= View::e($p['cliente_nome']) ?><?= $p['cliente_codigo'] !== null ? ' (' . View::e($p['cliente_codigo']) . ')' : '' ?></dd></div>
        <div><dt>ICMS</dt><dd><?= View::e(TabelaPreco::COLUNAS[$p['coluna_icms']] ?? $p['coluna_icms']) ?></dd></div>
        <div><dt>Condição de pagamento</dt><dd><?= View::e((string) ($p['condicao_pagamento'] ?? '—')) ?></dd></div>
        <div><dt>Vendedor</dt><dd><?= View::e((string) $p['usuario_nome']) ?></dd></div>
    </dl>

    <table>
        <thead><tr>
            <th>#</th><th>Código</th><th>Descrição</th><th>Un.</th><th class="num">Qtd.</th>
            <?php if ($mostrar['tabela']): ?><th class="num">Preço tabela</th><th class="num">Desc.</th><?php endif; ?>
            <?php if ($mostrar['frete']): ?><th class="num">Frete</th><?php endif; ?>
            <th class="num">Preço unit.</th>
            <?php if ($mostrar['target']): ?><th class="num">Target</th><th class="num">Dif.</th><?php endif; ?>
            <th class="num">Total</th>
        </tr></thead>
        <tbody>
        <?php foreach ($itens as $i): ?>
            <tr>
                <td><?= (int) $i['ordem'] ?></td>
                <td class="mono"><?= View::e($i['produto_codigo']) ?></td>
                <td><?= View::e((string) ($i['descricao'] ?? '')) ?></td>
                <td><?= View::e((string) ($i['unidade'] ?? '')) ?></td>
                <td class="num"><?= Formato::valor($i['quantidade'], 3) ?></td>
                <?php if ($mostrar['tabela']): ?><td class="num">R$ <?= Formato::valor($i['preco_tabela'], 4) ?></td><td class="num"><?= $pct($i['desconto']) ?></td><?php endif; ?>
                <?php if ($mostrar['frete']): ?><td class="num"><?= $pct($i['frete']) ?></td><?php endif; ?>
                <td class="num forte">R$ <?= Formato::valor($i['preco_final'], 4) ?></td>
                <?php if ($mostrar['target']): ?><td class="num"><?= $i['preco_target'] !== null ? 'R$ ' . Formato::valor($i['preco_target'], 4) : '—' ?></td><td class="num"><?= $i['dif_target'] !== null ? ((float) $i['dif_target'] > 0 ? '+' : '') . Formato::valor($i['dif_target']) . '%' : '—' ?></td><?php endif; ?>
                <td class="num forte">R$ <?= Formato::valor($i['total']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td colspan="<?= $colunas - 1 ?>" class="num">Total da proposta</td><td class="num">R$ <?= Formato::valor($p['total']) ?></td></tr></tfoot>
    </table>

    <?php if (!empty($p['observacoes'])): ?><div class="obs"><b>Observações</b><?= View::e($p['observacoes']) ?></div><?php endif; ?>

    <div class="rodape">
        <span>Preços por unidade, sem IPI<?= $mostrar['frete'] ? ', com o frete indicado' : '' ?>. Tabela de preços <?= View::e(TabelaPreco::competenciaTexto($p['tabela_competencia'])) ?>.</span>
        <span>Proposta nº <?= $numero ?></span>
    </div>
</main>
<?php if ($auto): ?><script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script><?php endif; ?>
</body>
</html>
