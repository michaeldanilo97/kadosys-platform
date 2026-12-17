<?php
use Neo\Core\Formato;
use Neo\Core\View;

$base = $config['base_path'] ?? '';
$a = $analise;
$vendas = $a['tipo'] === 'vendas';
$plural = $vendas ? 'pedidos' : 'notas';
$n = static fn (int $v): string => number_format($v, 0, ',', '.');
$itensArquivo = array_sum(array_map(static fn ($d) => count($d['itens']), $a['documentos']));
$erros = count($a['recusados']) + count($a['linhas_sem_documento']);
$rotulos = [
    'cliente' => 'Cliente (código)', 'uf_cliente' => 'UF do cliente', 'pedido_comprador' => 'Pedido do comprador', 'vendedor' => 'Vendedor',
    'situacao' => 'Situação', 'tipo_frete' => 'Tipo de frete', 'condicao_pagamento' => 'Condição de pagamento', 'transportadora' => 'Transportadora',
    'data_abertura' => 'Data de abertura', 'data_comprometida' => 'Data comprometida', 'pedido_codigo_uno' => 'Pedido', 'nop' => 'NOP',
    'tabela_precos_informada' => 'Tabela de preços informada', 'cidade' => 'Cidade', 'uf' => 'UF', 'data_faturamento' => 'Data de faturamento',
];
$valor = static fn (?string $v): string => $v === null || $v === '' ? '—' : (preg_match('/^\d{4}-\d{2}-\d{2}/', $v) ? Formato::dataHora($v) : $v);
$divergentes = $cmp['divergentes'];
?>
<p><a href="<?= $base ?>/comercial/importacao">‹ Importação de dados</a></p>

<section class="cartao">
    <h2>Prévia: <?= View::e($a['arquivo']) ?></h2>
    <p class="sub"><?= $vendas ? 'Relatório de Venda (pedidos)' : 'Relatório de Notas' ?>. Nada foi gravado ainda.</p>

    <?php if ($anterior !== null): ?>
        <div class="alerta alerta-info">Este mesmo arquivo (conteúdo idêntico) já foi importado em <?= View::e(Formato::dataHora($anterior['concluida_em'])) ?> por <?= View::e($anterior['usuario_nome'] ?? '—') ?> (importação #<?= (int) $anterior['id'] ?>). O que já está gravado será ignorado.</div>
    <?php endif; ?>
    <?php if ($a['opcionais_ausentes'] !== []): ?>
        <div class="alerta alerta-info">Colunas não encontradas (ficarão vazias): <?= View::e(implode(', ', $a['opcionais_ausentes'])) ?>.</div>
    <?php endif; ?>

    <div class="previa-grade">
        <div class="kpi"><span>Linhas analisadas</span><strong><?= $n($a['linhas_analisadas']) ?></strong><small><?= $n(count($a['documentos'])) ?> <?= $plural ?> · <?= $n($itensArquivo) ?> itens</small></div>
        <div class="kpi"><span><?= ucfirst($plural) ?> novos</span><strong><?= $n(count($cmp['novos'])) ?></strong><small><?= $n($cmp['itens_novos']) ?> itens</small></div>
        <div class="kpi"><span>Duplicados</span><strong><?= $n(count($cmp['iguais'])) ?></strong><small>iguais aos gravados: ignorados</small></div>
        <div class="kpi<?= $divergentes !== [] ? ' atencao' : '' ?>"><span>Com divergência</span><strong><?= $n(count($divergentes)) ?></strong><small>já gravados, vieram diferentes</small></div>
        <div class="kpi<?= $erros > 0 ? ' atencao' : '' ?>"><span>Com erro</span><strong><?= $n($erros) ?></strong><small>não serão gravados</small></div>
        <div class="kpi<?= $cmp['clientes_novos'] !== [] ? ' atencao' : '' ?>"><span>Clientes novos</span><strong><?= $n(count($cmp['clientes_novos'])) ?></strong><small>entram como provisórios</small></div>
        <div class="kpi<?= $cmp['produtos_nao_localizados'] !== [] ? ' atencao' : '' ?>"><span>Produtos não cadastrados</span><strong><?= $n(count($cmp['produtos_nao_localizados'])) ?></strong></div>
        <?php if ($vendas): ?>
            <div class="kpi<?= $cmp['icms']['nao_identificada'] !== [] ? ' atencao' : '' ?>"><span>ICMS identificado</span><strong><?= $n($cmp['icms']['identificada']) ?></strong><small><?= $n(count($cmp['icms']['nao_identificada'])) ?> não identificado(s)</small></div>
            <div class="kpi<?= $cmp['unidade_alertas'] !== [] ? ' atencao' : '' ?>"><span>Alertas de unidade</span><strong><?= $n(count($cmp['unidade_alertas'])) ?></strong></div>
        <?php endif; ?>
    </div>

    <?php if ($divergentes !== []): ?>
        <details class="bloco" open>
            <summary><?= ucfirst($plural) ?> já gravados que vieram diferentes (<?= $n(count($divergentes)) ?>)</summary>
            <p class="sub">Nada é sobrescrito sem a sua marcação abaixo. Sem marcar, cada um vira pendência de divergência.</p>
            <?php foreach (array_slice($divergentes, 0, 100, true) as $codigo => $d): ?>
                <p style="margin:1rem 0 0.4rem"><strong><?= $documento ?> <?= View::e((string) $codigo) ?></strong></p>
                <?php if ($d['cabecalho'] !== []): ?>
                    <div class="tabela-wrap"><table class="tabela">
                        <thead><tr><th>Campo</th><th>Gravado</th><th>No arquivo</th></tr></thead>
                        <tbody><?php foreach ($d['cabecalho'] as $campo => $m): ?><tr><td><?= View::e($rotulos[$campo] ?? $campo) ?></td><td class="valor-antigo"><?= View::e($valor($m['de'])) ?></td><td><?= View::e($valor($m['para'])) ?></td></tr><?php endforeach; ?></tbody>
                    </table></div>
                <?php endif; ?>
                <?php foreach (['adicionados' => 'Itens novos no arquivo', 'removidos' => 'Itens gravados que não vieram no arquivo'] as $k => $rot): ?>
                    <?php if ($d[$k] !== []): ?>
                        <p class="sub" style="margin:0.5rem 0 0.2rem"><?= $rot ?> (<?= count($d[$k]) ?>)</p>
                        <div class="tabela-wrap"><table class="tabela">
                            <thead><tr><th>Produto</th><th class="num">Quantidade</th><th class="num">Total sem IPI</th></tr></thead>
                            <tbody><?php foreach ($d[$k] as $i): ?><tr><td class="texto-mono"><?= View::e($i['produto']) ?></td><td class="num"><?= View::e(Formato::numero($i['quantidade'])) ?></td><td class="num"><?= View::e(Formato::numero($i['total'])) ?></td></tr><?php endforeach; ?></tbody>
                        </table></div>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
            <?php if (count($divergentes) > 100): ?><p class="sub">Mostrando 100 de <?= $n(count($divergentes)) ?>.</p><?php endif; ?>
        </details>
    <?php endif; ?>

    <?php if ($a['recusados'] !== [] || $a['linhas_sem_documento'] !== []): ?>
        <details class="bloco" open>
            <summary>Com erro: não serão gravados (<?= $n($erros) ?>)</summary>
            <div class="tabela-wrap"><table class="tabela">
                <thead><tr><th><?= $documento ?></th><th>Linhas</th><th>Motivo</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($a['recusados'], 0, 200) as $r): ?>
                    <tr><td class="texto-mono"><?= View::e($r['documento']) ?></td><td><?= View::e(implode(', ', array_slice($r['linhas'], 0, 10))) ?><?= count($r['linhas']) > 10 ? '…' : '' ?></td><td><?= View::e(implode(' | ', array_slice($r['motivos'], 0, 5))) ?></td></tr>
                <?php endforeach; ?>
                <?php foreach (array_slice($a['linhas_sem_documento'], 0, 200) as $r): ?>
                    <tr><td>—</td><td><?= (int) $r['linha'] ?></td><td><?= View::e($r['motivo']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </details>
    <?php endif; ?>

    <?php if ($cmp['clientes_novos'] !== []): ?>
        <details class="bloco">
            <summary>Clientes que serão criados como provisórios (<?= $n(count($cmp['clientes_novos'])) ?>)</summary>
            <p class="sub">Sem grupo econômico, CNPJ ou % de frete (nada é atribuído automaticamente). Cada um gera uma pendência para o gestor completar.</p>
            <div class="tabela-wrap"><table class="tabela">
                <thead><tr><th>Código UNO</th><th>Nome no relatório</th><th>UF</th></tr></thead>
                <tbody><?php foreach ($cmp['clientes_novos'] as $codigo => $c): ?><tr><td class="texto-mono"><?= View::e((string) $codigo) ?></td><td><?= View::e($c['nome'] ?? '—') ?></td><td><?= View::e($c['uf'] ?? '—') ?></td></tr><?php endforeach; ?></tbody>
            </table></div>
        </details>
    <?php endif; ?>

    <?php if ($cmp['produtos_nao_localizados'] !== []): ?>
        <details class="bloco">
            <summary>Produtos não cadastrados (<?= $n(count($cmp['produtos_nao_localizados'])) ?>)</summary>
            <p class="sub">Os itens são gravados com o código e ligados ao produto quando ele for cadastrado. Cada código gera uma pendência.</p>
            <div class="secoes"><?php foreach ($cmp['produtos_nao_localizados'] as $codigo => $q): ?><span class="etiqueta"><?= View::e((string) $codigo) ?> · <?= (int) $q ?> item(ns)</span><?php endforeach; ?></div>
        </details>
    <?php endif; ?>

    <?php if ($vendas && $cmp['icms']['nao_identificada'] !== []): ?>
        <details class="bloco">
            <summary>ICMS não identificado (<?= $n(count($cmp['icms']['nao_identificada'])) ?>)</summary>
            <div class="tabela-wrap"><table class="tabela">
                <thead><tr><th>Pedido</th><th>Linha</th><th>Produto</th><th>Motivo</th></tr></thead>
                <tbody><?php foreach (array_slice($cmp['icms']['nao_identificada'], 0, 200) as $i): ?><tr><td><?= View::e($i['documento']) ?></td><td><?= (int) $i['linha'] ?></td><td class="texto-mono"><?= View::e($i['produto']) ?></td><td><?= View::e($i['motivo']) ?></td></tr><?php endforeach; ?></tbody>
            </table></div>
        </details>
    <?php endif; ?>

    <?php if ($cmp['unidade_alertas'] !== []): ?>
        <details class="bloco">
            <summary>Alertas de unidade (<?= $n(count($cmp['unidade_alertas'])) ?>)</summary>
            <div class="tabela-wrap"><table class="tabela">
                <thead><tr><th><?= $documento ?></th><th>Linha</th><th>Motivo</th></tr></thead>
                <tbody><?php foreach (array_slice($cmp['unidade_alertas'], 0, 200) as $u): ?><tr><td><?= View::e($u['documento']) ?></td><td><?= (int) $u['linha'] ?></td><td><?= View::e($u['motivo']) ?></td></tr><?php endforeach; ?></tbody>
            </table></div>
        </details>
    <?php endif; ?>

    <?php if ($cmp['regras'] !== []): ?>
        <details class="bloco">
            <summary><?= $vendas ? 'Situações de pedido' : 'NOPs' ?> no arquivo (<?= count($cmp['regras']) ?>)</summary>
            <p class="sub">Pedidos e notas são gravados todos. Quais <?= $vendas ? 'situações' : 'NOPs' ?> contam nos indicadores é configurado pelo gestor; o que for novo entra <strong>sem contar</strong>.</p>
            <div class="tabela-wrap"><table class="tabela">
                <thead><tr><th><?= $vendas ? 'Situação' : 'NOP' ?></th><th class="num"><?= ucfirst($plural) ?></th><th>Nos indicadores</th></tr></thead>
                <tbody><?php foreach ($cmp['regras'] as $v => $r): ?><tr><td><?= View::e((string) $v) ?></td><td class="num"><?= $n($r['documentos']) ?></td><td><?= !$r['configurada'] ? '<span class="etiqueta etiqueta-cobre">Nova: não conta até o gestor marcar</span>' : ($r['conta'] ? '<span class="etiqueta etiqueta-ok">Conta</span>' : '<span class="etiqueta">Não conta</span>') ?></td></tr><?php endforeach; ?></tbody>
            </table></div>
        </details>
    <?php endif; ?>

    <form method="post" action="<?= $base ?>/comercial/importacao/<?= View::e($token) ?>" style="margin-top:1.4rem">
        <?= $csrf ?>
        <?php if ($divergentes !== []): ?>
            <label class="check"><input type="checkbox" name="atualizar_divergentes" value="1"> <span>Atualizar os <strong><?= $n(count($divergentes)) ?></strong> <?= $plural ?> com divergência (lista acima). Cada campo alterado fica no histórico do documento.</span></label>
        <?php endif; ?>
        <div class="form-acoes">
            <button type="submit" class="btn" form="cancelar">Cancelar</button>
            <button type="submit" class="btn btn-primario"<?= $cmp['novos'] === [] && $divergentes === [] ? ' disabled' : '' ?>>Confirmar importação</button>
        </div>
        <?php if ($cmp['novos'] === [] && $divergentes === []): ?><p class="sub" style="text-align:right">Nada novo para gravar neste arquivo.</p><?php endif; ?>
    </form>
    <form id="cancelar" method="post" action="<?= $base ?>/comercial/importacao/<?= View::e($token) ?>/cancelar"><?= $csrf ?></form>
</section>
