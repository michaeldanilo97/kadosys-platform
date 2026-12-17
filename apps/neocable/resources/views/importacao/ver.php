<?php
use Neo\Core\Formato;
use Neo\Core\View;
use Neo\Models\Importacao;
use Neo\Models\Pendencia;
use Neo\Models\TabelaPreco;

$base = $config['base_path'] ?? '';
$i = $importacao;
$r = $resumo;
$n = static fn (int $v): string => number_format($v, 0, ',', '.');
$doc = $i['tipo'] === 'vendas' ? 'Pedido' : ($i['tipo'] === 'notas' ? 'Nota' : 'Código');
$totalPend = array_sum($pendencias);
?>
<p><a href="<?= $base ?>/comercial/importacoes">‹ Histórico de importações</a></p>

<section class="cartao">
    <h2>Importação #<?= (int) $i['id'] ?> · <?= View::e(Importacao::TIPOS[$i['tipo']] ?? $i['tipo']) ?></h2>
    <dl class="dados" style="margin:1rem 0 1.2rem">
        <div><dt>Arquivo</dt><dd><?= View::e($i['arquivo_nome']) ?></dd></div>
        <div><dt>SHA-256</dt><dd class="texto-mono"><?= View::e($i['arquivo_hash']) ?></dd></div>
        <div><dt>Concluída em</dt><dd><?= View::e(Formato::dataHora($i['concluida_em'] ?? $i['created_at'])) ?></dd></div>
        <div><dt>Quem importou</dt><dd><?= View::e($i['usuario_nome'] ?? '—') ?></dd></div>
        <div><dt>Situação</dt><dd><?= View::e($i['status']) ?></dd></div>
        <?php if (!empty($i['competencia'])): ?><div><dt>Competência</dt><dd><a href="<?= $base ?>/comercial/tabelas/<?= (int) $i['tabela_preco_id'] ?>"><?= View::e(TabelaPreco::competenciaTexto($i['competencia'])) ?></a></dd></div><?php endif; ?>
    </dl>
    <div class="previa-grade">
        <div class="kpi"><span>Linhas analisadas</span><strong><?= $n((int) $i['linhas_analisadas']) ?></strong></div>
        <div class="kpi"><span>Novos</span><strong><?= $n((int) $i['novos']) ?></strong><?php if (isset($r['itens_gravados'])): ?><small><?= $n((int) $r['itens_gravados']) ?> itens gravados</small><?php elseif (isset($r['precos'])): ?><small><?= $n((int) $r['precos']) ?> preços</small><?php endif; ?></div>
        <div class="kpi"><span>Duplicados ignorados</span><strong><?= $n((int) $i['duplicados_ignorados']) ?></strong></div>
        <div class="kpi"><span>Atualizados</span><strong><?= $n((int) $i['atualizados']) ?></strong><?php if (!empty($r['divergentes_nao_aplicados'])): ?><small><?= count($r['divergentes_nao_aplicados']) ?> divergente(s) não aplicado(s)</small><?php endif; ?></div>
        <a class="kpi<?= $totalPend > 0 ? ' atencao' : '' ?>" href="<?= $base ?>/comercial/pendencias?<?= http_build_query(['importacao' => $i['id'], 'status' => '']) ?>"><span>Pendências geradas</span><strong><?= $n($totalPend) ?></strong><small><?= $n(($pendencias['pendente'] ?? 0) + ($pendencias['em_analise'] ?? 0)) ?> em aberto</small></a>
        <div class="kpi<?= (int) $i['erros'] > 0 ? ' atencao' : '' ?>"><span>Erros</span><strong><?= $n((int) $i['erros']) ?></strong></div>
        <?php if (isset($r['icms_identificada'])): ?><div class="kpi"><span>ICMS identificado</span><strong><?= $n((int) $r['icms_identificada']) ?></strong><small><?= $n((int) $r['icms_nao_identificada']) ?> não identificado(s)</small></div><?php endif; ?>
    </div>

    <?php if (!empty($r['clientes_criados'])): ?>
        <details class="bloco"><summary>Clientes criados como provisórios (<?= count($r['clientes_criados']) ?>)</summary>
            <div class="secoes"><?php foreach ($r['clientes_criados'] as $c): ?><a href="<?= $base ?>/comercial/clientes?<?= http_build_query(['q' => $c]) ?>"><?= View::e($c) ?></a><?php endforeach; ?></div></details>
    <?php endif; ?>
    <?php if (!empty($r['produtos_nao_localizados']) || !empty($r['nao_cadastrados'])): ?>
        <?php $lista = $r['produtos_nao_localizados'] ?? $r['nao_cadastrados']; ?>
        <details class="bloco"><summary>Produtos não cadastrados (<?= count($lista) ?>)</summary>
            <div class="secoes"><?php foreach ($lista as $c): ?><span class="etiqueta"><?= View::e($c) ?></span><?php endforeach; ?></div></details>
    <?php endif; ?>
    <?php if (!empty($r['divergentes_nao_aplicados'])): ?>
        <details class="bloco"><summary>Divergências não aplicadas (<?= count($r['divergentes_nao_aplicados']) ?>)</summary>
            <p class="sub">Cada uma virou pendência de divergência.</p>
            <div class="secoes"><?php foreach ($r['divergentes_nao_aplicados'] as $c): ?><span class="etiqueta"><?= $doc ?> <?= View::e($c) ?></span><?php endforeach; ?></div></details>
    <?php endif; ?>
    <?php if (!empty($r['atualizados'])): ?>
        <details class="bloco"><summary>Documentos atualizados (<?= count($r['atualizados']) ?>)</summary>
            <div class="secoes"><?php foreach ($r['atualizados'] as $c): ?><span class="etiqueta"><?= $doc ?> <?= View::e($c) ?></span><?php endforeach; ?></div></details>
    <?php endif; ?>
    <?php if (!empty($r['recusados']) || !empty($r['linhas_sem_documento'])): ?>
        <details class="bloco" open><summary>Erros</summary>
            <div class="tabela-wrap"><table class="tabela"><thead><tr><th><?= $doc ?></th><th>Linhas</th><th>Motivo</th></tr></thead><tbody>
                <?php foreach ($r['recusados'] ?? [] as $x): ?><tr><td><?= View::e($x['documento']) ?></td><td><?= View::e(implode(', ', array_slice($x['linhas'], 0, 10))) ?></td><td><?= View::e(implode(' | ', array_slice($x['motivos'], 0, 5))) ?></td></tr><?php endforeach; ?>
                <?php foreach ($r['linhas_sem_documento'] ?? [] as $x): ?><tr><td>—</td><td><?= (int) $x['linha'] ?></td><td><?= View::e($x['motivo']) ?></td></tr><?php endforeach; ?>
            </tbody></table></div></details>
    <?php endif; ?>
    <?php if (!empty($r['celulas_invalidas'])): ?>
        <details class="bloco" open><summary>Preços inválidos não gravados (<?= count($r['celulas_invalidas']) ?>)</summary>
            <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Linha</th><th>Produto</th><th>Coluna</th><th>Valor</th></tr></thead><tbody>
                <?php foreach ($r['celulas_invalidas'] as $x): ?><tr><td><?= (int) $x['linha'] ?></td><td class="texto-mono"><?= View::e($x['codigo']) ?></td><td><?= View::e($x['coluna']) ?></td><td><?= View::e($x['valor']) ?></td></tr><?php endforeach; ?>
            </tbody></table></div></details>
    <?php endif; ?>
    <?php if (!empty($r['conflitos'])): ?>
        <details class="bloco" open><summary>Códigos repetidos com dados diferentes, não gravados (<?= count($r['conflitos']) ?>)</summary>
            <ul><?php foreach ($r['conflitos'] as $c): ?><li><span class="texto-mono"><?= View::e($c['codigo']) ?></span> · linhas <?= View::e(implode(', ', $c['linhas'])) ?></li><?php endforeach; ?></ul></details>
    <?php endif; ?>
    <?php if (!empty($r['regras'])): ?>
        <details class="bloco"><summary><?= $i['tipo'] === 'vendas' ? 'Situações' : 'NOPs' ?> no arquivo</summary>
            <div class="secoes"><?php foreach ($r['regras'] as $v => $x): ?><span class="etiqueta"><?= View::e((string) $v) ?> · <?= $n((int) $x['documentos']) ?></span><?php endforeach; ?></div></details>
    <?php endif; ?>
</section>
