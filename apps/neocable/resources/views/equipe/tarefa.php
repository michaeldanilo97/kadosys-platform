<?php
use Neo\Core\Avatar;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Tarefa;

$b = $config['base_path'] ?? '';
$id = (int) $t['id'];
$tf = $form ?? $t;
$fechada = in_array($t['situacao'], ['concluida', 'cancelada'], true);
$sistema = static fn (string $texto) => str_starts_with($texto, '— ');
?>
<a class="voltar-link" href="<?= $b ?>/equipe/tarefas">← Tarefas</a>
<div class="tarefa-det">
    <section class="cartao tarefa-principal prio-<?= View::e($t['prioridade']) ?>">
        <div class="tarefa-linha1">
            <span class="etiqueta tarefa-prio"><?= Tarefa::PRIORIDADES[$t['prioridade']] ?></span>
            <span class="etiqueta tarefa-sit sit-<?= View::e($t['situacao']) ?>"><?= Tarefa::SITUACOES[$t['situacao']] ?></span>
            <?php if ($t['atrasada']): ?><span class="etiqueta etiqueta-off">Atrasada</span><?php endif; ?>
        </div>
        <h2><?= View::e($t['titulo']) ?></h2>
        <?php if ($t['descricao']): ?><div class="tarefa-descricao"><?= nl2br(View::e($t['descricao'])) ?></div><?php endif; ?>

        <form method="post" action="<?= $b ?>/equipe/tarefas/<?= $id ?>/situacao" class="tarefa-situacoes">
            <?= $csrf ?>
            <?php foreach (Tarefa::SITUACOES as $k => $rot): ?>
                <button class="btn btn-pequeno<?= $k === $t['situacao'] ? ' btn-primario' : '' ?>" name="situacao" value="<?= $k ?>"<?= $k === $t['situacao'] ? ' disabled' : '' ?>><?= $rot ?></button>
            <?php endforeach; ?>
        </form>

        <h3 class="tarefa-sub"><?= Icone::svg('anexo') ?> Arquivos</h3>
        <?php if ($anexos === []): ?>
            <p class="vazio-texto">Nenhum arquivo. Envie junto com um comentário abaixo.</p>
        <?php else: ?>
            <ul class="anexos-lista">
                <?php foreach ($anexos as $a): $img = str_starts_with((string) $a['mime'], 'image/'); $u = $b . '/equipe/tarefas/' . $id . '/anexos/' . (int) $a['id']; ?>
                    <li>
                        <?php if ($img): ?><a href="<?= View::e($u) ?>?ver=1" target="_blank" rel="noopener" class="anexo-miniatura"><img src="<?= View::e($u) ?>?ver=1" alt="" loading="lazy"></a><?php else: ?><span class="anexo-ext"><?= View::e(mb_strtoupper(pathinfo((string) $a['nome_original'], PATHINFO_EXTENSION))) ?></span><?php endif; ?>
                        <div><a href="<?= View::e($u) ?>"><?= View::e($a['nome_original']) ?></a><small><?= Tarefa::tamanhoTexto((int) $a['tamanho']) ?> · <?= View::e((string) ($a['enviado_por_nome'] ?? '—')) ?> · <?= View::e(date('d/m H:i', strtotime($a['created_at']))) ?></small></div>
                        <?php if ($podeEditar || (int) $a['enviado_por'] === $usuario->id): ?>
                            <form method="post" action="<?= View::e($u) ?>/excluir" data-confirmar="Remover o arquivo <?= View::e($a['nome_original']) ?>?"><?= $csrf ?><button class="botao-mini" title="Remover"><?= Icone::svg('lixeira') ?></button></form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <h3 class="tarefa-sub" id="conversa"><?= Icone::svg('chat') ?> Conversa</h3>
        <ol class="comentarios">
            <?php foreach ($comentarios as $k): ?>
                <?php if ($sistema((string) $k['texto'])): ?>
                    <li class="comentario-sistema"><?= View::e((string) ($k['nome'] ?? '—')) ?> <?= View::e(mb_substr((string) $k['texto'], 2)) ?> <small><?= View::e(date('d/m H:i', strtotime($k['created_at']))) ?></small></li>
                <?php else: ?>
                    <li class="comentario">
                        <?= Avatar::html($b, (string) ($k['nome'] ?? '?'), $k['foto_arquivo']) ?>
                        <div><strong><?= View::e((string) ($k['nome'] ?? 'Usuário removido')) ?></strong> <small><?= View::e(date('d/m/Y H:i', strtotime($k['created_at']))) ?></small><p><?= nl2br(View::e($k['texto'])) ?></p></div>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ol>
        <form method="post" action="<?= $b ?>/equipe/tarefas/<?= $id ?>/comentarios" enctype="multipart/form-data" class="comentar">
            <?= $csrf ?>
            <textarea name="texto" rows="2" placeholder="Escreva um comentário…"></textarea>
            <div class="comentar-acoes">
                <label class="btn btn-pequeno"><?= Icone::svg('anexo') ?> Anexar<input type="file" name="anexos[]" multiple hidden data-mostrar-arquivos accept="<?= View::e('.' . implode(',.', Tarefa::EXTENSOES)) ?>"></label>
                <span class="arquivos-escolhidos" data-arquivos-escolhidos></span>
                <button class="btn btn-primario btn-pequeno" type="submit"><?= Icone::svg('enviar') ?> Enviar</button>
            </div>
        </form>
    </section>

    <aside>
        <section class="cartao tarefa-lado">
            <dl class="dados">
                <dt>Responsável</dt><dd class="com-avatar"><?= Avatar::html($b, (string) ($t['responsavel_nome'] ?? '?'), $t['responsavel_foto'], 'avatar avatar-sm') ?> <?= View::e((string) ($t['responsavel_nome'] ?? '—')) ?></dd>
                <dt>Criada por</dt><dd class="com-avatar"><?= Avatar::html($b, (string) ($t['criador_nome'] ?? '?'), $t['criador_foto'], 'avatar avatar-sm') ?> <?= View::e((string) ($t['criador_nome'] ?? '—')) ?></dd>
                <dt>Prazo</dt><dd><?= $t['prazo'] ? View::e(date('d/m/Y H:i', strtotime($t['prazo']))) : 'sem prazo' ?></dd>
                <dt>Criada em</dt><dd><?= View::e(date('d/m/Y H:i', strtotime($t['created_at']))) ?></dd>
                <?php if ($t['concluida_em']): ?><dt>Concluída em</dt><dd><?= View::e(date('d/m/Y H:i', strtotime($t['concluida_em']))) ?></dd><?php endif; ?>
            </dl>
        </section>
        <section class="cartao tarefa-lado">
            <h3><?= Icone::svg('sino') ?> Me lembrar</h3>
            <form method="post" action="<?= $b ?>/equipe/tarefas/<?= $id ?>/lembrete" class="form-empilhado">
                <?= $csrf ?>
                <input type="datetime-local" name="quando" required aria-label="Data e hora do lembrete" value="<?= View::e($t['prazo'] ? str_replace(' ', 'T', substr(date('Y-m-d H:i', strtotime($t['prazo'] . ' -1 hour')), 0, 16)) : '') ?>">
                <button class="btn btn-pequeno" type="submit">Criar lembrete</button>
            </form>
        </section>
        <?php if ($podeEditar): ?>
            <details class="cartao tarefa-lado"<?= $form !== null ? ' open' : '' ?>>
                <summary><?= Icone::svg('editar') ?> Editar tarefa</summary>
                <form method="post" action="<?= $b ?>/equipe/tarefas/<?= $id ?>">
                    <?= $csrf ?>
                    <?php require __DIR__ . '/partes-tarefa-form.php'; ?>
                    <div class="form-acoes"><button class="btn btn-primario" type="submit">Salvar</button></div>
                </form>
                <form method="post" action="<?= $b ?>/equipe/tarefas/<?= $id ?>/excluir" data-confirmar="Excluir esta tarefa, com comentários e arquivos?"><?= $csrf ?><button class="btn btn-perigo btn-pequeno" type="submit"><?= Icone::svg('lixeira') ?> Excluir tarefa</button></form>
            </details>
        <?php endif; ?>
    </aside>
</div>
