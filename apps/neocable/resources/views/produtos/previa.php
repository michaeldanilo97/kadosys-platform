<?php
use Neo\Core\Formato;
use Neo\Core\ImportadorCadastroProdutos as Imp;
use Neo\Core\View;
use Neo\Models\Familia;

$base = $config['base_path'] ?? '';
$a = $analise;
$nomeFamilia = static fn (array $f): string => Familia::nome(['nome_exibicao' => null, 'secao' => $f[0], 'subgrupo' => $f[1], 'subgrupo_02' => $f[2]]);
$fmt = static fn (mixed $v): string => $v === null ? '—' : (is_array($v) ? $nomeFamilia($v) : (string) $v);
$n = static fn (array $lista): int => count($lista);
?>
<p><a href="<?= $base ?>/comercial/produtos/importar">‹ Importar cadastro</a></p>

<section class="cartao">
    <h2>Prévia: <?= View::e($a['arquivo']) ?></h2>
    <p class="sub">Aba lida: <strong><?= View::e($a['aba']) ?></strong>. Nada foi gravado ainda.</p>

    <?php if ($anterior !== null): ?>
        <div class="alerta alerta-info">Este mesmo arquivo (conteúdo idêntico) já foi importado em <?= View::e(Formato::dataHora($anterior['concluida_em'])) ?> por <?= View::e($anterior['usuario_nome'] ?? '—') ?>. Reimportar não duplica nada: os produtos iguais são ignorados.</div>
    <?php endif; ?>

    <div class="previa-grade">
        <div class="kpi"><span>Linhas analisadas</span><strong><?= (int) $a['linhas_analisadas'] ?></strong></div>
        <div class="kpi"><span>Produtos novos</span><strong><?= $n($a['novos']) ?></strong></div>
        <div class="kpi"><span>Sem alteração</span><strong><?= $n($a['iguais']) ?></strong><small>serão ignorados</small></div>
        <div class="kpi<?= $a['alterados'] !== [] ? ' atencao' : '' ?>"><span>Com alteração</span><strong><?= $n($a['alterados']) ?></strong></div>
        <div class="kpi<?= $a['conflitos'] !== [] ? ' atencao' : '' ?>"><span>Conflitos no arquivo</span><strong><?= $n($a['conflitos']) ?></strong><small>não serão gravados</small></div>
        <div class="kpi<?= $a['recusadas'] !== [] ? ' atencao' : '' ?>"><span>Linhas recusadas</span><strong><?= $n($a['recusadas']) ?></strong></div>
        <div class="kpi"><span>Famílias novas</span><strong><?= $n($a['familias_novas']) ?></strong></div>
    </div>

    <?php if ($a['conflitos'] !== []): ?>
        <details class="bloco" open>
            <summary>Conflitos: mesmo código com dados diferentes (<?= $n($a['conflitos']) ?>)</summary>
            <p class="sub">Estes códigos não serão gravados nem atualizados. Corrija a planilha ou cadastre manualmente o valor certo.</p>
            <?php foreach ($a['conflitos'] as $c): ?>
                <p><strong class="texto-mono"><?= View::e($c['codigo']) ?></strong> · diferem: <?= View::e(implode(', ', array_map(static fn ($k) => Imp::ROTULOS[$k] ?? $k, $c['campos']))) ?></p>
                <div class="tabela-wrap"><table class="tabela">
                    <thead><tr><th>Linha</th><?php foreach ($c['campos'] as $campo): ?><th><?= View::e(Imp::ROTULOS[$campo] ?? $campo) ?></th><?php endforeach; ?></tr></thead>
                    <tbody><?php foreach ($c['ocorrencias'] as $o): ?><tr><td><?= (int) $o['linha'] ?></td><?php foreach ($c['campos'] as $campo): ?><td><?= View::e($fmt($o['dados'][$campo])) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
                </table></div>
            <?php endforeach; ?>
        </details>
    <?php endif; ?>

    <?php if ($a['alterados'] !== []): ?>
        <details class="bloco" open>
            <summary>Produtos já cadastrados com dados diferentes (<?= $n($a['alterados']) ?>)</summary>
            <div class="tabela-wrap"><table class="tabela">
                <thead><tr><th>Código</th><th>Campo</th><th>Hoje no sistema</th><th>No arquivo</th></tr></thead>
                <tbody>
                <?php foreach ($a['alterados'] as $codigo => $campos): ?>
                    <?php foreach ($campos as $campo => $mud): ?>
                        <tr><td class="texto-mono"><?= View::e((string) $codigo) ?></td><td><?= View::e(Imp::ROTULOS[$campo] ?? $campo) ?></td>
                            <td class="valor-antigo"><?= View::e($fmt($mud['de'])) ?></td><td><?= View::e($fmt($mud['para'])) ?></td></tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </details>
    <?php endif; ?>

    <?php if ($a['recusadas'] !== []): ?>
        <details class="bloco">
            <summary>Linhas recusadas (<?= $n($a['recusadas']) ?>)</summary>
            <div class="tabela-wrap"><table class="tabela">
                <thead><tr><th>Linha</th><th>Código</th><th>Motivo</th></tr></thead>
                <tbody><?php foreach ($a['recusadas'] as $r): ?><tr><td><?= (int) $r['linha'] ?></td><td class="texto-mono"><?= View::e($r['codigo'] ?: '—') ?></td><td><?= View::e($r['motivo']) ?></td></tr><?php endforeach; ?></tbody>
            </table></div>
        </details>
    <?php endif; ?>

    <?php if ($a['repetidos_iguais'] !== []): ?>
        <details class="bloco">
            <summary>Códigos repetidos com dados iguais (<?= $n($a['repetidos_iguais']) ?>): entram uma vez só</summary>
            <ul><?php foreach ($a['repetidos_iguais'] as $r): ?><li><span class="texto-mono"><?= View::e($r['codigo']) ?></span> · linhas <?= View::e(implode(', ', $r['linhas'])) ?></li><?php endforeach; ?></ul>
        </details>
    <?php endif; ?>

    <?php if ($a['familias_novas'] !== []): ?>
        <details class="bloco">
            <summary>Famílias que serão criadas (<?= $n($a['familias_novas']) ?>)</summary>
            <p class="sub">Família = Subgrupo 02; no subgrupo NU, Subgrupo 02 + Seção.</p>
            <div class="secoes"><?php foreach ($a['familias_novas'] as $f): ?><span class="etiqueta"><?= View::e($nomeFamilia($f)) ?></span><?php endforeach; ?></div>
        </details>
    <?php endif; ?>

    <?php if ($a['fora_do_arquivo'] !== []): ?>
        <div class="alerta alerta-info" style="margin-top:1rem"><?= $n($a['fora_do_arquivo']) ?> produto(s) cadastrado(s) não estão neste arquivo. Nada será feito com eles.</div>
    <?php endif; ?>

    <form method="post" action="<?= $base ?>/comercial/produtos/importar/<?= View::e($token) ?>" style="margin-top:1.4rem">
        <?= $csrf ?>
        <?php if ($a['alterados'] !== []): ?>
            <label class="check"><input type="checkbox" name="atualizar_alterados" value="1"> <span>Atualizar também os <strong><?= $n($a['alterados']) ?></strong> produtos com alteração (lista acima). Cada mudança fica no histórico do produto.</span></label>
        <?php endif; ?>
        <div class="form-acoes">
            <button type="submit" class="btn" form="cancelar">Cancelar</button>
            <button type="submit" class="btn btn-primario"<?= $a['novos'] === [] && $a['alterados'] === [] ? ' disabled' : '' ?>>Confirmar importação</button>
        </div>
    </form>
    <form id="cancelar" method="post" action="<?= $base ?>/comercial/produtos/importar/<?= View::e($token) ?>/cancelar"><?= $csrf ?></form>
</section>
