<?php
use Neo\Core\Avatar;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Tarefa;

$b = $config['base_path'] ?? '';
$url = static fn (array $m) => $b . '/equipe/tarefas?' . http_build_query(array_merge(['quem' => $quem, 'situacao' => $situacao, 'busca' => $busca], $m));
$tf = $form ?? [];
$quens = ['minhas' => 'Para mim', 'criadas' => 'Que eu criei', 'todas' => $usuario->ehGestor() ? 'Todas' : 'Todas as minhas'];
?>
<section class="cartao tarefas-topo">
    <div class="cartao-cabecalho">
        <div><h2>Tarefas</h2><p class="sub">Combine o que precisa ser feito, com responsável, prazo, arquivos e lembrete. Quem recebe é avisado na tela.</p></div>
        <button type="button" class="btn btn-primario" data-abrir="#nova-tarefa"><?= Icone::svg('mais') ?> Nova tarefa</button>
    </div>
    <form class="filtros" method="get" action="<?= $b ?>/equipe/tarefas">
        <nav class="segmentado" aria-label="De quem">
            <?php foreach ($quens as $k => $rot): ?><a href="<?= View::e($url(['quem' => $k])) ?>"<?= $k === $quem ? ' class="ativo" aria-current="true"' : '' ?>><?= $rot ?></a><?php endforeach; ?>
        </nav>
        <nav class="segmentado" aria-label="Situação">
            <?php foreach (['abertas' => 'Em aberto', 'concluidas' => 'Concluídas', 'todas' => 'Todas'] as $k => $rot): ?><a href="<?= View::e($url(['situacao' => $k])) ?>"<?= $k === $situacao ? ' class="ativo" aria-current="true"' : '' ?>><?= $rot ?></a><?php endforeach; ?>
        </nav>
        <input type="hidden" name="quem" value="<?= View::e($quem) ?>"><input type="hidden" name="situacao" value="<?= View::e($situacao) ?>">
        <label class="busca-campo"><?= Icone::svg('busca') ?><span class="sr-only">Buscar</span><input type="search" name="busca" value="<?= View::e($busca) ?>" placeholder="Buscar tarefa"></label>
    </form>
</section>

<section class="cartao nova-tarefa" id="nova-tarefa"<?= $tf === [] ? ' hidden' : '' ?>>
    <h2>Nova tarefa</h2>
    <form method="post" action="<?= $b ?>/equipe/tarefas" enctype="multipart/form-data">
        <?= $csrf ?>
        <?php require __DIR__ . '/partes-tarefa-form.php'; ?>
        <div class="campos-2">
            <div class="campo"><label for="tf-lembrete">Lembrete para o responsável <small>(opcional)</small></label><input id="tf-lembrete" type="datetime-local" name="lembrete" value="<?= View::e((string) ($tf['lembrete'] ?? '')) ?>"></div>
            <div class="campo"><label for="tf-anexos">Arquivos <small>(até 20 MB cada)</small></label><input id="tf-anexos" type="file" name="anexos[]" multiple accept="<?= View::e('.' . implode(',.', Tarefa::EXTENSOES)) ?>"></div>
        </div>
        <div class="form-acoes"><button type="button" class="btn" data-fechar="#nova-tarefa">Cancelar</button><button type="submit" class="btn btn-primario"><?= Icone::svg('check') ?> Criar tarefa</button></div>
    </form>
</section>

<?php if ($tarefas === []): ?>
    <section class="cartao vazio"><div class="ic"><?= Icone::svg('tarefa') ?></div><h2>Nenhuma tarefa aqui</h2><p><?= $situacao === 'abertas' ? 'Tudo em dia. Crie uma tarefa para você ou para alguém da equipe.' : 'Nada encontrado com esses filtros.' ?></p></section>
<?php else: ?>
    <div class="tarefas-lista">
        <?php foreach ($tarefas as $t): $fechada = in_array($t['situacao'], ['concluida', 'cancelada'], true); ?>
            <article class="tarefa-card prio-<?= View::e($t['prioridade']) ?><?= $fechada ? ' fechada' : '' ?><?= $t['atrasada'] ? ' atrasada' : '' ?>">
                <div class="tarefa-linha1">
                    <span class="etiqueta tarefa-prio"><?= Tarefa::PRIORIDADES[$t['prioridade']] ?></span>
                    <span class="etiqueta tarefa-sit sit-<?= View::e($t['situacao']) ?>"><?= Tarefa::SITUACOES[$t['situacao']] ?></span>
                    <?php if ($t['atrasada']): ?><span class="etiqueta etiqueta-off">Atrasada</span><?php endif; ?>
                </div>
                <h3><a href="<?= $b ?>/equipe/tarefas/<?= (int) $t['id'] ?>"><?= View::e($t['titulo']) ?></a></h3>
                <div class="tarefa-meta">
                    <span title="Responsável"><?= Avatar::html($b, (string) ($t['responsavel_nome'] ?? '?'), $t['responsavel_foto'], 'avatar avatar-sm') ?> <?= View::e((string) ($t['responsavel_nome'] ?? 'Sem responsável')) ?></span>
                    <?php if ($t['prazo']): ?><span title="Prazo"><?= Icone::svg('relogio') ?> <?= View::e(date('d/m/Y H:i', strtotime($t['prazo']))) ?></span><?php endif; ?>
                    <?php if ((int) $t['anexos'] > 0): ?><span title="Arquivos"><?= Icone::svg('anexo') ?> <?= (int) $t['anexos'] ?></span><?php endif; ?>
                    <?php if ((int) $t['comentarios'] > 0): ?><span title="Comentários"><?= Icone::svg('chat') ?> <?= (int) $t['comentarios'] ?></span><?php endif; ?>
                    <?php if ((int) $t['criado_por'] !== (int) $t['responsavel_id']): ?><span class="tarefa-de">de <?= View::e((string) ($t['criador_nome'] ?? '—')) ?></span><?php endif; ?>
                </div>
                <?php if (!$fechada): ?>
                    <form method="post" action="<?= $b ?>/equipe/tarefas/<?= (int) $t['id'] ?>/situacao" class="tarefa-rapida">
                        <?= $csrf ?><input type="hidden" name="voltar" value="lista">
                        <?php if ($t['situacao'] === 'aberta'): ?><button class="btn btn-pequeno" name="situacao" value="andamento">Começar</button><?php endif; ?>
                        <button class="btn btn-pequeno btn-primario" name="situacao" value="concluida"><?= Icone::svg('check') ?> Concluir</button>
                    </form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
