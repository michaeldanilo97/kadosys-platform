<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\MktCampanha;

$b = $config['base_path'] ?? '';
$hoje = date('Y-m-d');
?>
<div class="mkt">
<section class="cartao">
    <div class="cartao-cabecalho">
        <div><h2>Campanhas</h2><p class="sub">O briefing que o comercial recebe: mensagem, argumentos, período, cabos e materiais. Você acompanha quem já viu e o resultado nas vendas.</p></div>
        <a class="btn btn-primario btn-energia" href="<?= $b ?>/marketing/campanhas/nova"><?= Icone::svg('mais') ?> Nova campanha</a>
    </div>
    <nav class="segmentado" aria-label="Situação">
        <?php foreach (['' => 'Ativas e rascunhos', 'publicada' => 'Publicadas', 'rascunho' => 'Rascunhos', 'arquivada' => 'Arquivadas'] as $k => $rot): ?>
            <a href="<?= $b ?>/marketing/campanhas<?= $k !== '' ? '?situacao=' . $k : '' ?>"<?= $situacao === $k ? ' class="ativo" aria-current="true"' : '' ?>><?= $rot ?></a>
        <?php endforeach; ?>
    </nav>
</section>
<?php if ($campanhas === []): ?>
    <section class="cartao vazio"><div class="ic"><?= Icone::svg('megafone') ?></div><h2>Nenhuma campanha</h2><p>Crie a primeira: o comercial vê o banner na tela inicial e na vitrine.</p></section>
<?php else: ?>
    <section class="mkt-campanhas">
        <?php foreach ($campanhas as $c): $noAr = $c['situacao'] === 'publicada' && $c['inicio'] <= $hoje && $c['fim'] >= $hoje; ?>
            <a class="mkt-campanha-card" href="<?= $b ?>/marketing/campanhas/<?= $c['id'] ?>" style="--c: <?= View::e($c['cor']) ?>">
                <span class="mkt-campanha-capa"><?php if ($c['banner_arquivo']): ?><img src="<?= $b ?>/marketing/campanhas/<?= $c['id'] ?>/banner" alt="" loading="lazy"><?php endif; ?>
                    <span class="mkt-situacao s-<?= $noAr ? 'noar' : View::e($c['situacao']) ?>"><?= $noAr ? '● No ar' : View::e(MktCampanha::SITUACOES[$c['situacao']]) ?></span></span>
                <span class="mkt-campanha-info">
                    <strong><?= View::e($c['titulo']) ?></strong>
                    <?php if ($c['slogan']): ?><em><?= View::e($c['slogan']) ?></em><?php endif; ?>
                    <small><?= date('d/m', (int) strtotime($c['inicio'])) ?> a <?= date('d/m/Y', (int) strtotime($c['fim'])) ?> · <?= View::e(MktCampanha::prazoTexto($c)) ?></small>
                    <span class="mkt-campanha-nums"><span><?= Icone::svg('vitrine') ?> <?= (int) $c['materiais'] ?> materiais</span><span><?= Icone::svg('olho') ?> <?= (int) $c['leituras'] ?> viram</span></span>
                </span>
            </a>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
</div>
