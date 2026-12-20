<?php
/** Campos da tarefa (nova e edicao). Espera $tf (valores), $equipe, $usuario. */
use Neo\Core\View;
use Neo\Models\Tarefa;

$tv = static fn (string $c) => View::e((string) ($tf[$c] ?? ''));
$respSel = (string) ($tf['responsavel_id'] ?? $usuario->id);
?>
<div class="campo"><label for="tf-titulo">Título</label><input id="tf-titulo" name="titulo" maxlength="160" required value="<?= $tv('titulo') ?>" placeholder="Ex.: Enviar proposta revisada para a Equatorial"></div>
<div class="campo"><label for="tf-descricao">Descrição</label><textarea id="tf-descricao" name="descricao" rows="3" placeholder="Detalhes, links, o que precisa ser entregue…"><?= $tv('descricao') ?></textarea></div>
<div class="campos-3">
    <div class="campo"><label for="tf-resp">Responsável</label>
        <select id="tf-resp" name="responsavel_id">
            <?php foreach ($equipe as $p): ?>
                <option value="<?= $p['id'] ?>"<?= (string) $p['id'] === $respSel ? ' selected' : '' ?>><?= View::e($p['nome']) ?><?= $p['id'] === $usuario->id ? ' (eu)' : '' ?><?= $p['setor'] ? ' · ' . View::e($p['setor']) : '' ?></option>
            <?php endforeach; ?>
        </select></div>
    <div class="campo"><label for="tf-prazo">Prazo</label><input id="tf-prazo" type="datetime-local" name="prazo" value="<?= View::e(isset($tf['prazo']) && $tf['prazo'] !== '' ? str_replace(' ', 'T', substr((string) $tf['prazo'], 0, 16)) : '') ?>"></div>
    <div class="campo"><label for="tf-prio">Prioridade</label>
        <select id="tf-prio" name="prioridade">
            <?php foreach (Tarefa::PRIORIDADES as $k => $rot): ?>
                <option value="<?= $k ?>"<?= ($tf['prioridade'] ?? 'normal') === $k ? ' selected' : '' ?>><?= $rot ?></option>
            <?php endforeach; ?>
        </select></div>
</div>
