<?php
use Neo\Core\Formato;
use Neo\Core\View;
use Neo\Models\TabelaPreco;

$base = $config['base_path'] ?? '';
$a = $analise;
$n = static fn (int $v): string => number_format($v, 0, ',', '.');
$comp = TabelaPreco::competenciaTexto($a['competencia']);
$bloqueado = $cmp['mesmo_arquivo'] !== null && $cmp['mesmo_arquivo']['competencia'] === $a['competencia'];
$precos = array_sum($cmp['por_coluna']);
?>
<p><a href="<?= $base ?>/comercial/tabelas">‹ Tabelas de preços</a></p>

<section class="cartao">
    <h2>Prévia: tabela <?= View::e($comp) ?> · <?= View::e($a['arquivo']) ?></h2>
    <p class="sub">Aba lida: <strong><?= View::e($a['aba']) ?></strong>. Nada foi gravado ainda.<?= !empty($a['observacao']) ? ' Observação: ' . View::e($a['observacao']) . '.' : '' ?></p>

    <?php if ($bloqueado): ?>
        <div class="alerta alerta-erro">Este mesmo arquivo já foi importado para a competência <?= View::e($comp) ?> em <?= View::e(Formato::dataHora($cmp['mesmo_arquivo']['concluida_em'])) ?>. Não será importado de novo.</div>
    <?php elseif ($cmp['mesmo_arquivo'] !== null): ?>
        <div class="alerta alerta-info">Este mesmo arquivo já foi importado como competência <?= View::e(TabelaPreco::competenciaTexto($cmp['mesmo_arquivo']['competencia'])) ?>. Confira se a competência <?= View::e($comp) ?> está certa.</div>
    <?php endif; ?>
    <?php if (!$bloqueado && $cmp['versoes_competencia'] !== []): ?>
        <div class="alerta alerta-info">Já existe(m) <?= count($cmp['versoes_competencia']) ?> versão(ões) da competência <?= View::e($comp) ?>. Esta será uma nova versão; as anteriores ficam preservadas.</div>
    <?php endif; ?>

    <div class="previa-grade">
        <div class="kpi"><span>Linhas analisadas</span><strong><?= $n($a['linhas_analisadas']) ?></strong></div>
        <div class="kpi"><span>Produtos</span><strong><?= $n(count($a['produtos'])) ?></strong><small><?= $n(count($cmp['sem_preco'])) ?> sem nenhum preço</small></div>
        <div class="kpi"><span>Preços</span><strong><?= $n($precos) ?></strong></div>
        <?php foreach ($cmp['por_coluna'] as $c => $q): ?><div class="kpi"><span>Com preço <?= View::e(TabelaPreco::COLUNAS[$c]) ?></span><strong><?= $n($q) ?></strong></div><?php endforeach; ?>
        <div class="kpi<?= $cmp['nao_cadastrados'] !== [] ? ' atencao' : '' ?>"><span>Fora do cadastro</span><strong><?= $n(count($cmp['nao_cadastrados'])) ?></strong></div>
        <div class="kpi<?= $cmp['unidade_diferente'] !== [] ? ' atencao' : '' ?>"><span>Unidade diferente do cadastro</span><strong><?= $n(count($cmp['unidade_diferente'])) ?></strong></div>
        <div class="kpi<?= $a['celulas_invalidas'] !== [] ? ' atencao' : '' ?>"><span>Preços inválidos</span><strong><?= $n(count($a['celulas_invalidas'])) ?></strong><small>não serão gravados</small></div>
        <div class="kpi<?= $a['conflitos'] !== [] ? ' atencao' : '' ?>"><span>Repetidos com dados diferentes</span><strong><?= $n(count($a['conflitos'])) ?></strong><small>não serão gravados</small></div>
    </div>

    <?php if ($cmp['comparacao'] !== null): $c = $cmp['comparacao']; ?>
        <div class="alerta alerta-info">Comparado com a tabela atual (<?= View::e(TabelaPreco::competenciaTexto($c['tabela']['competencia'])) ?>, importada em <?= View::e(Formato::dataHora($c['tabela']['concluida_em'])) ?>):
            <strong><?= $n($c['precos_alterados']) ?></strong> preço(s) diferente(s), <strong><?= $n($c['produtos_novos']) ?></strong> produto(s) que não estavam nela e <strong><?= $n($c['produtos_removidos']) ?></strong> que não vieram agora.</div>
        <?php if ($c['exemplos'] !== []): ?>
            <details class="bloco"><summary>Exemplos de preços alterados (até 20)</summary>
                <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Produto</th><th>Coluna</th><th class="num">Atual</th><th class="num">Nesta tabela</th></tr></thead><tbody>
                    <?php foreach ($c['exemplos'] as $e): ?><tr><td class="texto-mono"><?= View::e($e['codigo']) ?></td><td><?= View::e(TabelaPreco::COLUNAS[$e['coluna']]) ?></td><td class="num" title="<?= View::e($e['de']) ?>"><?= TabelaPreco::preco($e['de']) ?></td><td class="num" title="<?= View::e($e['para']) ?>"><?= TabelaPreco::preco($e['para']) ?></td></tr><?php endforeach; ?>
                </tbody></table></div></details>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($a['celulas_invalidas'] !== []): ?>
        <details class="bloco" open><summary>Preços inválidos (<?= count($a['celulas_invalidas']) ?>)</summary>
            <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Linha</th><th>Produto</th><th>Coluna</th><th>Valor</th><th>Motivo</th></tr></thead><tbody>
                <?php foreach ($a['celulas_invalidas'] as $x): ?><tr><td><?= (int) $x['linha'] ?></td><td class="texto-mono"><?= View::e($x['codigo']) ?></td><td><?= View::e($x['coluna']) ?></td><td><?= View::e($x['valor']) ?></td><td><?= View::e($x['motivo']) ?></td></tr><?php endforeach; ?>
            </tbody></table></div></details>
    <?php endif; ?>
    <?php if ($a['conflitos'] !== []): ?>
        <details class="bloco" open><summary>Mesmo código com preços ou unidade diferentes (<?= count($a['conflitos']) ?>)</summary>
            <?php foreach ($a['conflitos'] as $x): ?>
                <p><strong class="texto-mono"><?= View::e($x['codigo']) ?></strong></p>
                <div class="tabela-wrap"><table class="tabela"><thead><tr><th>Linha</th><th>Unidade</th><?php foreach (TabelaPreco::COLUNAS as $rot): ?><th class="num"><?= $rot ?></th><?php endforeach; ?></tr></thead><tbody>
                    <?php foreach ($x['ocorrencias'] as $o): ?><tr><td><?= (int) $o['linha'] ?></td><td><?= View::e($o['unidade'] ?? '—') ?></td><?php foreach (array_keys(TabelaPreco::COLUNAS) as $col): ?><td class="num"><?= TabelaPreco::preco($o['precos'][$col]['preco'] ?? null) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
                </tbody></table></div>
            <?php endforeach; ?></details>
    <?php endif; ?>
    <?php if ($a['repetidos_iguais'] !== []): ?>
        <details class="bloco"><summary>Códigos repetidos com os mesmos preços (<?= count($a['repetidos_iguais']) ?>): entram uma vez</summary>
            <ul><?php foreach ($a['repetidos_iguais'] as $x): ?><li><span class="texto-mono"><?= View::e($x['codigo']) ?></span> · linhas <?= View::e(implode(', ', $x['linhas'])) ?></li><?php endforeach; ?></ul></details>
    <?php endif; ?>
    <?php if ($cmp['nao_cadastrados'] !== []): ?>
        <details class="bloco"><summary>Produtos fora do cadastro (<?= count($cmp['nao_cadastrados']) ?>)</summary>
            <p class="sub">O preço é gravado com o código e ligado ao produto quando ele for cadastrado. Cada código gera pendência.</p>
            <div class="secoes"><?php foreach (array_slice($cmp['nao_cadastrados'], 0, 500) as $x): ?><span class="etiqueta"><?= View::e($x) ?></span><?php endforeach; ?></div></details>
    <?php endif; ?>
    <?php if ($cmp['unidade_diferente'] !== []): ?>
        <details class="bloco"><summary>Unidade diferente do cadastro (<?= count($cmp['unidade_diferente']) ?>)</summary>
            <ul><?php foreach ($cmp['unidade_diferente'] as $x): ?><li><span class="texto-mono"><?= View::e($x['codigo']) ?></span>: tabela <?= View::e($x['tabela']) ?>, cadastro <?= View::e($x['cadastro']) ?></li><?php endforeach; ?></ul></details>
    <?php endif; ?>
    <?php if ($a['recusadas'] !== []): ?>
        <details class="bloco"><summary>Linhas recusadas (<?= count($a['recusadas']) ?>)</summary>
            <ul><?php foreach ($a['recusadas'] as $x): ?><li>Linha <?= (int) $x['linha'] ?>: <?= View::e($x['motivo']) ?></li><?php endforeach; ?></ul></details>
    <?php endif; ?>

    <form method="post" action="<?= $base ?>/comercial/tabelas/importar/<?= View::e($token) ?>" style="margin-top:1.4rem">
        <?= $csrf ?>
        <div class="form-acoes">
            <button type="submit" class="btn" form="cancelar">Cancelar</button>
            <button type="submit" class="btn btn-primario"<?= $bloqueado || $precos === 0 ? ' disabled' : '' ?>>Confirmar: gravar como tabela <?= View::e($comp) ?></button>
        </div>
    </form>
    <form id="cancelar" method="post" action="<?= $base ?>/comercial/tabelas/importar/<?= View::e($token) ?>/cancelar"><?= $csrf ?></form>
</section>
