<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Aviso;

$b = $config['base_path'] ?? '';
$quando = static fn (?string $d) => $d === null ? '—' : date('d/m/Y H:i', (int) strtotime($d));
?>
<div class="avisos-pagina">
<section class="avisos-topo">
    <div>
        <span class="mkt-enviar-selo"><?= Icone::svg('sino') ?> Avisos</span>
        <h2>Comunicados que ninguém deixa passar</h2>
        <p class="sub">O aviso aparece na tela de quem recebe e só sai quando a pessoa confirma que leu. <?= $criar ? 'Você acompanha quem já confirmou.' : '' ?></p>
    </div>
    <div class="form-acoes" style="margin:0">
        <button type="button" class="btn" data-notificacoes-ativar hidden><?= Icone::svg('sino') ?> Avisar também fora da aba</button>
        <?php if ($criar): ?><a class="btn btn-primario btn-energia" href="<?= $b ?>/equipe/avisos/novo"><?= Icone::svg('mais') ?> Novo aviso</a><?php endif; ?>
    </div>
</section>

<?php if ($criar): ?>
    <nav class="segmentado" aria-label="Avisos">
        <a href="<?= $b ?>/equipe/avisos"<?= $aba === 'recebidos' ? ' class="ativo" aria-current="true"' : '' ?>>Recebidos</a>
        <a href="<?= $b ?>/equipe/avisos?aba=enviados"<?= $aba === 'enviados' ? ' class="ativo" aria-current="true"' : '' ?>>Enviados</a>
    </nav>
<?php endif; ?>

<?php if ($aba === 'recebidos'): ?>
    <?php if ($recebidos === []): ?>
        <section class="cartao vazio"><div class="ic"><?= Icone::svg('sino') ?></div><h2>Nenhum aviso por aqui</h2><p>Quando o marketing, a gestão ou o seu setor mandar um comunicado, ele aparece na sua tela e fica guardado aqui.</p></section>
    <?php else: ?>
        <section class="avisos-lista">
            <?php foreach ($recebidos as $a): [$nr, $ni] = Aviso::NIVEIS[$a['nivel']]; ?>
                <a class="aviso-item nivel-<?= View::e($a['nivel']) ?><?= $a['confirmado_em'] === null && $a['no_ar'] ? ' pendente' : '' ?>" href="<?= $b ?>/equipe/avisos/<?= $a['id'] ?>">
                    <span class="aviso-ic"><?= $ni ?></span>
                    <span class="aviso-corpo"><strong><?= View::e($a['titulo']) ?></strong><small><?= View::e($a['autor']) ?> · <?= $quando($a['inicio']) ?> · <?= View::e($nr) ?></small>
                        <span class="aviso-resumo"><?= View::e(mb_strimwidth((string) $a['mensagem'], 0, 160, '…')) ?></span></span>
                    <span class="aviso-estado"><?= $a['confirmado_em'] !== null ? '✓ Confirmado' : ($a['cancelado_em'] !== null ? 'Cancelado' : ($a['no_ar'] ? 'Falta confirmar' : 'Encerrado')) ?></span>
                </a>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
<?php else: ?>
    <?php if ($enviados === []): ?>
        <section class="cartao vazio"><div class="ic"><?= Icone::svg('sino') ?></div><h2>Nenhum aviso enviado</h2><p>Crie um aviso e escolha o setor ou as pessoas: ele aparece na tela de cada um em segundos.</p></section>
    <?php else: ?>
        <section class="avisos-lista">
            <?php foreach ($enviados as $a): [$nr, $ni] = Aviso::NIVEIS[$a['nivel']]; $pct = (int) $a['total'] > 0 ? (int) floor($a['confirmados'] * 100 / $a['total']) : 0; ?>
                <a class="aviso-item nivel-<?= View::e($a['nivel']) ?>" href="<?= $b ?>/equipe/avisos/<?= $a['id'] ?>">
                    <span class="aviso-ic"><?= $ni ?></span>
                    <span class="aviso-corpo"><strong><?= View::e($a['titulo']) ?></strong>
                        <small><?= $a['cancelado_em'] !== null ? 'Cancelado' : ($a['inicio'] > date('Y-m-d H:i:s') ? 'Agendado para ' . $quando($a['inicio']) : ($a['no_ar'] ? '● No ar desde ' . $quando($a['inicio']) : 'Encerrado')) ?><?= $a['criado_por'] !== null ? ' · por ' . View::e($a['autor']) : '' ?></small></span>
                    <span class="aviso-progresso" style="--p: <?= $pct ?>"><b><?= (int) $a['confirmados'] ?>/<?= (int) $a['total'] ?></b><small>confirmaram</small></span>
                </a>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
<?php endif; ?>
</div>
