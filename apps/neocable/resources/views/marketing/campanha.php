<?php
use Neo\Core\Formato;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\MktCampanha;

$b = $config['base_path'] ?? '';
$modo = 'vitrine';
$visita = null;
$data = static fn (string $d) => date('d/m/Y', (int) strtotime($d));
$argumentos = array_values(array_filter(array_map('trim', explode("\n", (string) $c['argumentos']))));
$reais = static fn (string $v) => 'R$ ' . Formato::valor($v);
?>
<div class="mkt">
    <section class="mkt-campanha-hero" style="--c: <?= View::e($c['cor']) ?>">
        <?php if ($c['banner_arquivo'] !== null): ?><img src="<?= $b ?>/comercial/vitrine/campanhas/<?= $c['id'] ?>/banner" alt=""><?php endif; ?>
        <span class="mkt-slide-veu"></span>
        <div class="mkt-slide-texto">
            <span class="mkt-slide-selo"><?= Icone::svg('megafone') ?> Campanha · <?= View::e($data($c['inicio'])) ?> a <?= View::e($data($c['fim'])) ?><?= $c['situacao'] !== 'publicada' ? ' · ' . View::e(MktCampanha::SITUACOES[$c['situacao']]) : '' ?></span>
            <strong><?= View::e($c['titulo']) ?></strong>
            <?php if ($c['slogan']): ?><em><?= View::e($c['slogan']) ?></em><?php endif; ?>
            <span class="mkt-slide-rodape"><span class="mkt-contagem"><?= Icone::svg('relogio') ?> <?= View::e(MktCampanha::prazoTexto($c)) ?></span>
                <?php if ($gerenciar): ?><a class="btn btn-vidro btn-pequeno" href="<?= $b ?>/marketing/campanhas/<?= $c['id'] ?>"><?= Icone::svg('editar') ?> Editar</a><?php endif; ?></span>
        </div>
    </section>

    <div class="mkt-campanha-grade">
        <section class="cartao mkt-briefing">
            <h2>📣 Briefing para o comercial</h2>
            <?php if ($c['publico']): ?><p class="mkt-publico-alvo"><span>Para quem</span> <?= View::e($c['publico']) ?></p><?php endif; ?>
            <?php if ($c['briefing']): ?><div class="mkt-texto"><?= nl2br(View::e($c['briefing'])) ?></div><?php endif; ?>
            <?php if ($argumentos !== []): ?>
                <h3>Argumentos de venda</h3>
                <ol class="mkt-argumentos"><?php foreach ($argumentos as $a): ?><li><?= View::e(ltrim($a, "-•* \t")) ?></li><?php endforeach; ?></ol>
            <?php endif; ?>
            <?php if ($familias !== []): ?><h3>Cabos da campanha</h3><p class="mkt-familias grande"><?php foreach ($familias as $fn): ?><span><?= View::e($fn) ?></span><?php endforeach; ?></p><?php endif; ?>
        </section>

        <?php if ($resultado !== null || $prontidao !== null): ?>
        <aside class="mkt-lateral">
            <?php if ($resultado !== null): ?>
                <section class="cartao mkt-resultado">
                    <h2>📈 Resultado nas vendas</h2>
                    <p class="sub">Pedidos dos cabos da campanha de <?= $data($resultado['de']) ?> a <?= $data($resultado['ate']) ?> (<?= (int) $resultado['dias'] ?> dias) contra os <?= (int) $resultado['dias'] ?> dias anteriores.</p>
                    <div class="mkt-resultado-numero"><strong><?= $reais($resultado['valor']) ?></strong>
                        <?php if ($resultado['variacao'] !== null): ?><span class="<?= str_starts_with($resultado['variacao'], '-') ? 'baixa' : 'alta' ?>"><?= str_starts_with($resultado['variacao'], '-') ? '▼' : '▲' ?> <?= Formato::valor(ltrim($resultado['variacao'], '-'), 2) ?>%</span><?php endif; ?></div>
                    <p class="sub">Antes: <?= $reais($resultado['anterior']) ?></p>
                    <ul class="mkt-barras">
                        <?php $max = max(array_map(static fn ($f) => max((float) $f['valor'], (float) $f['anterior']), $resultado['por_familia'])) ?: 1; ?>
                        <?php foreach ($resultado['por_familia'] as $f): ?>
                            <li><span><?= View::e($f['nome']) ?></span><b><?= $reais($f['valor']) ?></b>
                                <i style="--w: <?= round((float) $f['valor'] / $max * 100, 1) ?>%"></i><i class="antes" style="--w: <?= round((float) $f['anterior'] / $max * 100, 1) ?>%"></i></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <?php if ($prontidao !== null): ?>
                <section class="cartao mkt-prontidao">
                    <h2>🎯 Prontidão do time</h2>
                    <?php $pct = $prontidao['total'] > 0 ? (int) floor($prontidao['viram'] * 100 / $prontidao['total']) : 0; ?>
                    <div class="mkt-anel" style="--p: <?= $pct ?>"><span><?= $prontidao['viram'] ?>/<?= $prontidao['total'] ?></span></div>
                    <p class="sub">viram o briefing</p>
                    <ul class="mkt-pessoas"><?php foreach ($prontidao['pessoas'] as $p): ?><li class="<?= $p['lido_em'] ? 'viu' : '' ?>"><?= View::e($p['nome']) ?><small><?= $p['lido_em'] ? date('d/m H:i', (int) strtotime($p['lido_em'])) : 'ainda não viu' ?></small></li><?php endforeach; ?></ul>
                </section>
            <?php endif; ?>
        </aside>
        <?php endif; ?>
    </div>

    <section class="mkt-secao">
        <div class="mkt-secao-topo"><h2>Materiais da campanha</h2><?php if ($gerenciar): ?><a class="btn btn-pequeno" href="<?= $b ?>/marketing/materiais/novo?campanha=<?= $c['id'] ?>"><?= Icone::svg('mais') ?> Adicionar material</a><?php endif; ?></div>
        <?php if ($materiais === []): ?>
            <p class="vazio-texto">Nenhum material publicado nesta campanha ainda.</p>
        <?php else: ?>
            <div class="mkt-grade"><?php foreach ($materiais as $m) { require __DIR__ . '/partes-card.php'; } ?></div>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/partes-compartilhar.php'; ?>
