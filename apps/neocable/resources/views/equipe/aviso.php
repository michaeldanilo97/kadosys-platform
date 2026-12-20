<?php
use Neo\Core\Avatar;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Aviso;

$b = $config['base_path'] ?? '';
[$nr, $ni] = Aviso::NIVEIS[$a['nivel']];
$quando = static fn (?string $d) => $d === null ? '—' : date('d/m/Y H:i', (int) strtotime($d));
$souDestino = Aviso::ehDestinatario((int) $a['id'], $usuario->id);
$total = count($destinatarios);
$confirmaram = count(array_filter($destinatarios, static fn ($d) => $d['confirmado_em'] !== null));
$viram = count(array_filter($destinatarios, static fn ($d) => $d['exibido_em'] !== null));
$noAr = $a['cancelado_em'] === null && $a['inicio'] <= date('Y-m-d H:i:s') && ($a['fim'] === null || $a['fim'] > date('Y-m-d H:i:s'));
?>
<div class="avisos-pagina">
<section class="cartao aviso-detalhe nivel-<?= View::e($a['nivel']) ?>">
    <span class="alerta-aviso-selo"><?= $ni ?> <?= View::e($nr) ?></span>
    <h2><?= View::e($a['titulo']) ?></h2>
    <p class="sub">De <?= View::e($a['autor'] ?? 'Equipe') ?> · <?= $quando($a['inicio']) ?><?= $a['fim'] ? ' até ' . $quando($a['fim']) : '' ?>
        · <?= $a['para_todos'] ? 'Toda a empresa' : View::e(implode(', ', array_merge($a['setores'], array_values($a['usuarios'])))) ?>
        <?= $a['cancelado_em'] ? ' · <b>Cancelado em ' . $quando($a['cancelado_em']) . '</b>' : '' ?></p>
    <div class="aviso-texto"><?= nl2br(View::e($a['mensagem'])) ?></div>
    <div class="form-acoes" style="justify-content:flex-start">
        <?php if ($a['link']): ?><a class="btn" href="<?= View::e(str_starts_with($a['link'], '/') ? $b . $a['link'] : $a['link']) ?>"<?= str_starts_with($a['link'], '/') ? '' : ' target="_blank" rel="noopener noreferrer"' ?>><?= Icone::svg('olho') ?> Abrir</a><?php endif; ?>
        <?php if ($souDestino): ?>
            <form method="post" action="<?= $b ?>/equipe/avisos/<?= $a['id'] ?>/ciente"><?= $csrf ?><button class="btn btn-primario"><?= Icone::svg('check') ?> Entendi</button></form>
        <?php endif; ?>
        <?php if ($acompanhar && $a['cancelado_em'] === null): ?>
            <form method="post" action="<?= $b ?>/equipe/avisos/<?= $a['id'] ?>/cancelar" data-confirmar="Cancelar este aviso? Ele sai da tela de quem ainda não confirmou."><?= $csrf ?><button class="btn btn-perigo"><?= Icone::svg('fechar') ?> Cancelar aviso</button></form>
        <?php endif; ?>
    </div>
</section>

<?php if ($acompanhar): ?>
<section class="cartao">
    <div class="cartao-cabecalho"><div><h2>Quem já leu</h2><p class="sub"><?= $noAr ? 'Atualiza conforme as pessoas confirmam.' : 'Situação final.' ?></p></div></div>
    <div class="aviso-placar">
        <div class="mkt-anel" style="--p: <?= $total > 0 ? (int) floor($confirmaram * 100 / $total) : 0 ?>"><span><?= $confirmaram ?>/<?= $total ?></span></div>
        <div class="mkt-kpis">
            <div><small>Confirmaram</small><strong><?= $confirmaram ?></strong></div>
            <div><small>Viram, sem confirmar</small><strong><?= $viram - $confirmaram ?></strong></div>
            <div class="<?= $total - $viram > 0 ? 'atencao' : '' ?>"><small>Ainda não viram</small><strong><?= $total - $viram ?></strong></div>
        </div>
    </div>
    <ul class="aviso-pessoas-lista">
        <?php foreach ($destinatarios as $d): ?>
            <li class="<?= $d['confirmado_em'] ? 'ok' : ($d['exibido_em'] ? 'viu' : '') ?>"><?= Avatar::html($b, $d['nome'], $d['foto_arquivo'], 'avatar avatar-sm') ?>
                <span><?= View::e($d['nome']) ?><small><?= View::e((string) ($d['setor'] ?? 'Sem setor')) ?></small></span>
                <em><?= $d['confirmado_em'] ? '✓ ' . $quando($d['confirmado_em']) : ($d['exibido_em'] ? 'viu ' . $quando($d['exibido_em']) : 'não viu') ?></em></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
</div>
