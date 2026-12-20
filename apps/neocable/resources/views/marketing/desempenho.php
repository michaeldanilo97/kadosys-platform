<?php
use Neo\Core\Avatar;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\MktDesempenho;
use Neo\Models\MktMaterial;

$b = $config['base_path'] ?? '';
$n = static fn ($x) => number_format((int) $x, 0, ',', '.');
$maxDia = max(1, ...array_map(static fn ($d) => $d['uso'] + $d['clientes'], array_values($porDia)));
?>
<div class="mkt">
<section class="cartao">
    <div class="cartao-cabecalho">
        <div><h2>Desempenho do marketing</h2><p class="sub"><?= date('d/m/Y', (int) strtotime($de)) ?> a <?= date('d/m/Y', (int) strtotime($ate)) ?>: uso dos materiais pela equipe e pelos clientes que receberam link.</p></div>
        <nav class="segmentado" aria-label="Período"><?php foreach ([7 => '7 dias', 30 => '30 dias', 90 => '90 dias', 365 => '12 meses'] as $d => $r): ?><a href="<?= $b ?>/marketing/desempenho?dias=<?= $d ?>"<?= $d === $dias ? ' class="ativo" aria-current="true"' : '' ?>><?= $r ?></a><?php endforeach; ?></nav>
    </div>
    <div class="mkt-kpis grandes">
        <div><small>Links enviados a clientes</small><strong><?= $n($links['enviados']) ?></strong></div>
        <div><small>Abertos pelo cliente</small><strong><?= $n($links['abertos']) ?></strong><span class="sub"><?= $links['taxa'] === null ? '—' : $links['taxa'] . '% de abertura' ?></span></div>
        <div><small>Aberturas (total)</small><strong><?= $n($totais['cliente_abriu']) ?></strong></div>
        <div><small>Downloads (equipe + clientes)</small><strong><?= $n($totais['baixou'] + $totais['cliente_baixou']) ?></strong></div>
        <div><small>Visualizações na vitrine</small><strong><?= $n($totais['visualizou']) ?></strong></div>
    </div>
</section>

<section class="cartao">
    <h2>Dia a dia</h2>
    <div class="mkt-colunas-grafico" role="img" aria-label="Uso por dia: equipe e clientes">
        <?php foreach ($porDia as $dia => $d): ?>
            <div class="mkt-dia" title="<?= date('d/m', (int) strtotime($dia)) ?>: equipe <?= $d['uso'] ?> · clientes <?= $d['clientes'] ?>">
                <i class="clientes" style="--h: <?= round($d['clientes'] / $maxDia * 100, 1) ?>%"></i><i class="uso" style="--h: <?= round($d['uso'] / $maxDia * 100, 1) ?>%"></i>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="mkt-legenda"><span class="uso"></span> Equipe (ver, baixar, enviar) <span class="clientes"></span> Clientes (abrir, baixar)</p>
</section>

<div class="mkt-campanha-grade">
    <section class="cartao">
        <h2>Materiais mais usados</h2>
        <?php if ($materiais === []): ?><p class="vazio-texto">Sem uso no período.</p><?php else: ?>
            <div class="tabela-wrap"><table class="tabela">
                <thead><tr><th>Material</th><th class="num">Viu</th><th class="num">Baixou</th><th class="num">Enviou</th><th class="num">Cliente abriu</th><th class="num">Cliente baixou</th></tr></thead>
                <tbody><?php foreach ($materiais as $m): ?>
                    <tr><td><a href="<?= $b ?>/marketing/materiais/<?= (int) $m['id'] ?>"><?= MktMaterial::TIPOS[$m['tipo']][1] ?? '' ?> <?= View::e($m['titulo']) ?></a></td>
                        <td class="num"><?= $n($m['visualizou']) ?></td><td class="num"><?= $n($m['baixou']) ?></td><td class="num"><?= $n($m['compartilhou']) ?></td><td class="num"><b><?= $n($m['cliente_abriu']) ?></b></td><td class="num"><?= $n($m['cliente_baixou']) ?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>
    <aside class="mkt-lateral">
        <section class="cartao">
            <h2>Quem mais usa</h2>
            <?php if ($equipe === []): ?><p class="vazio-texto">Ninguém usou no período.</p><?php else: ?>
                <ol class="mkt-ranking"><?php foreach ($equipe as $i => $p): ?>
                    <li><span class="mkt-pos"><?= $i + 1 ?></span><?= Avatar::html($b, $p['nome'], $p['foto_arquivo'], 'avatar avatar-sm') ?><span><strong><?= View::e($p['nome']) ?></strong><small class="sub"><?= $n($p['enviados']) ?> envios · <?= $n($p['aberturas']) ?> aberturas · <?= $n($p['usos']) ?> usos</small></span></li>
                <?php endforeach; ?></ol>
            <?php endif; ?>
        </section>
        <?php if ($campanhas !== []): ?>
            <section class="cartao">
                <h2>Campanhas no ar</h2>
                <ul class="mkt-pessoas"><?php foreach ($campanhas as $c): $pr = $c['prontidao']; ?>
                    <li class="viu"><a href="<?= $b ?>/comercial/vitrine/campanhas/<?= $c['id'] ?>"><?= View::e($c['titulo']) ?></a><small><?= $pr['viram'] ?>/<?= $pr['total'] ?> do time viram</small></li>
                <?php endforeach; ?></ul>
            </section>
        <?php endif; ?>
    </aside>
</div>
</div>
