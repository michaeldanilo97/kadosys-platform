<?php
use Neo\Controllers\MetaController;
use Neo\Core\Icone;
use Neo\Core\View;

$b = $config['base_path'] ?? '';
$hoje = date('Y-m-d');
$anterior = $primeiro->modify('-1 month')->format('Y-m');
$proximo = $primeiro->modify('+1 month')->format('Y-m');
$itensDia = $dias[$dia] ?? [];
$e = $editar;
$link = static fn (string $d) => $b . '/equipe/calendario?mes=' . substr($d, 0, 7) . '&dia=' . $d;
?>
<div class="calendario-pagina">
    <section class="cartao calendario">
        <header class="calendario-topo">
            <h2><?= View::e(ucfirst(MetaController::mesTexto($mes))) ?></h2>
            <nav class="calendario-nav">
                <a class="botao-icone" href="<?= $b ?>/equipe/calendario?mes=<?= $anterior ?>" aria-label="Mês anterior">‹</a>
                <a class="btn btn-pequeno" href="<?= $b ?>/equipe/calendario">Hoje</a>
                <a class="botao-icone" href="<?= $b ?>/equipe/calendario?mes=<?= $proximo ?>" aria-label="Próximo mês">›</a>
            </nav>
        </header>
        <div class="calendario-grade" role="grid" aria-label="Calendário de <?= View::e(MetaController::mesTexto($mes)) ?>">
            <?php foreach (['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'] as $sem): ?><div class="calendario-semana" role="columnheader"><?= $sem ?></div><?php endforeach; ?>
            <?php for ($d = $inicio; $d <= $fim; $d = $d->modify('+1 day')): $k = $d->format('Y-m-d'); $itens = $dias[$k] ?? []; ?>
                <a role="gridcell" href="<?= View::e($link($k)) ?>" class="calendario-dia<?= $d->format('Y-m') !== $mes ? ' fora' : '' ?><?= $k === $hoje ? ' hoje' : '' ?><?= $k === $dia ? ' escolhido' : '' ?>" aria-label="<?= $d->format('d/m') ?>: <?= count($itens) ?> item(ns)">
                    <span class="calendario-num"><?= (int) $d->format('j') ?></span>
                    <?php foreach (array_slice($itens, 0, 3) as $it): ?>
                        <span class="cal-item cal-<?= $it['tipo'] ?><?= ($it['tipo'] === 'lembrete' && $it['feito']) || ($it['tipo'] === 'prazo' && $it['situacao'] === 'concluida') ? ' feito' : '' ?>"><b><?= View::e(substr($it['quando'], 11, 5)) ?></b> <?= View::e($it['titulo']) ?></span>
                    <?php endforeach; ?>
                    <?php if (count($itens) > 3): ?><span class="cal-mais">+<?= count($itens) - 3 ?></span><?php endif; ?>
                </a>
            <?php endfor; ?>
        </div>
        <p class="calendario-legenda"><span class="cal-item cal-lembrete">Lembrete</span> <span class="cal-item cal-prazo">Prazo de tarefa</span></p>
    </section>

    <aside class="calendario-lado">
        <section class="cartao">
            <h2><?= View::e(date('d/m/Y', strtotime($dia))) ?><?= $dia === $hoje ? ' · hoje' : '' ?></h2>
            <?php if ($itensDia === []): ?>
                <p class="vazio-texto">Nada neste dia.</p>
            <?php else: ?>
                <ul class="dia-itens">
                    <?php foreach ($itensDia as $it): ?>
                        <li class="cal-<?= $it['tipo'] ?>">
                            <span class="dia-hora"><?= View::e(substr($it['quando'], 11, 5)) ?></span>
                            <div class="dia-texto">
                                <?php if ($it['tipo'] === 'prazo'): ?>
                                    <a href="<?= $b ?>/equipe/tarefas/<?= (int) $it['id'] ?>"><?= View::e($it['titulo']) ?></a><small>Prazo da tarefa<?= $it['situacao'] === 'concluida' ? ' · concluída' : '' ?></small>
                                <?php else: ?>
                                    <span class="<?= $it['feito'] ? 'riscado' : '' ?>"><?= View::e($it['titulo']) ?></span>
                                    <?php if ($it['notas']): ?><small><?= View::e($it['notas']) ?></small><?php endif; ?>
                                    <?php if ($it['tarefa_id']): ?><small><a href="<?= $b ?>/equipe/tarefas/<?= (int) $it['tarefa_id'] ?>">Abrir a tarefa</a></small><?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <?php if ($it['tipo'] === 'lembrete'): ?>
                                <div class="dia-acoes">
                                    <form method="post" action="<?= $b ?>/equipe/calendario/lembretes/<?= (int) $it['id'] ?>/feito"><?= $csrf ?><button class="botao-mini" title="<?= $it['feito'] ? 'Desmarcar' : 'Marcar como feito' ?>"><?= Icone::svg('check') ?></button></form>
                                    <a class="botao-mini" href="<?= View::e($link($dia) . '&editar=' . (int) $it['id']) ?>" title="Editar"><?= Icone::svg('editar') ?></a>
                                    <form method="post" action="<?= $b ?>/equipe/calendario/lembretes/<?= (int) $it['id'] ?>/excluir" data-confirmar="Excluir este lembrete?"><?= $csrf ?><button class="botao-mini" title="Excluir"><?= Icone::svg('lixeira') ?></button></form>
                                </div>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="cartao">
            <h2><?= $e ? 'Editar lembrete' : 'Novo lembrete' ?></h2>
            <form method="post" action="<?= $b ?>/equipe/calendario/lembretes<?= $e ? '/' . (int) $e['id'] : '' ?>">
                <?= $csrf ?>
                <div class="campo"><label for="lb-titulo">Lembrar de</label><input id="lb-titulo" name="titulo" maxlength="160" required value="<?= View::e((string) ($e['titulo'] ?? '')) ?>" placeholder="Ex.: Ligar para o cliente 900"></div>
                <div class="campos-2">
                    <div class="campo"><label for="lb-data">Dia</label><input id="lb-data" type="date" name="data" required value="<?= View::e($e ? substr($e['quando'], 0, 10) : $dia) ?>"></div>
                    <div class="campo"><label for="lb-hora">Hora</label><input id="lb-hora" type="time" name="hora" required value="<?= View::e($e ? substr($e['quando'], 11, 5) : '09:00') ?>"></div>
                </div>
                <div class="campo"><label for="lb-notas">Observações</label><textarea id="lb-notas" name="notas" rows="2" maxlength="1000"><?= View::e((string) ($e['notas'] ?? '')) ?></textarea></div>
                <div class="form-acoes">
                    <?php if ($e): ?><a class="btn" href="<?= View::e($link($dia)) ?>">Cancelar</a><?php endif; ?>
                    <button class="btn btn-primario" type="submit"><?= Icone::svg('sino') ?> <?= $e ? 'Salvar' : 'Criar lembrete' ?></button>
                </div>
            </form>
            <p class="sub calendario-dica">Na hora marcada, um aviso aparece na tela (com o sistema aberto em qualquer página).</p>
        </section>

        <?php if ($proximos !== []): ?>
            <section class="cartao">
                <h2>Próximos</h2>
                <ul class="lista-lembretes">
                    <?php foreach ($proximos as $l): ?><li><a href="<?= View::e($link(substr($l['quando'], 0, 10))) ?>"><span class="lembrete-quando"><?= View::e(date('d/m H:i', strtotime($l['quando']))) ?></span><span><?= View::e($l['titulo']) ?></span></a></li><?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    </aside>
</div>
