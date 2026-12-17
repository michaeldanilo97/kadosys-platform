<?php
use Neo\Core\Formato;
use Neo\Core\View;
use Neo\Models\Importacao;
use Neo\Models\Pendencia;

$base = $config['base_path'] ?? '';
$tratar = $usuario->pode('comercial.pendencias.tratar');
$rotulos = ['status' => 'Status', 'responsavel_id' => 'Responsável', 'justificativa' => 'Justificativa'];
$formatarValor = static fn (string $c, ?string $v): string => $v === null ? '—' : match ($c) {
    'status' => Pendencia::STATUS[$v] ?? $v,
    'responsavel_id' => $usuarios[(int) $v] ?? ('#' . $v),
    default => $v,
};
$importacao = $p['importacao_tipo'] ? (Importacao::TIPOS[$p['importacao_tipo']] ?? $p['importacao_tipo']) : null;
?>
<p><a href="<?= $base ?>/comercial/pendencias">‹ Central de pendências</a></p>

<section class="cartao">
    <div class="cabecalho-acoes">
        <div><h2>Pendência #<?= (int) $p['id'] ?> · <?= View::e(Pendencia::TIPOS[$p['tipo']] ?? $p['tipo']) ?></h2></div>
        <span class="etiqueta status-<?= $p['status'] ?>"><?= Pendencia::STATUS[$p['status']] ?></span>
    </div>
    <p><?= View::e($p['descricao']) ?></p>
    <dl class="dados" style="margin-top:1rem">
        <div><dt>Documento</dt><dd><?= View::e($p['documento'] ?? '—') ?></dd></div>
        <div><dt>Cliente</dt><dd><?= $p['cliente_id'] ? '<a href="' . $base . '/comercial/clientes/' . (int) $p['cliente_id'] . '">' . View::e($p['cliente_codigo'] . ' · ' . $p['cliente_nome']) . '</a>' : '—' ?></dd></div>
        <div><dt>Produto</dt><dd><?= $p['produto_id'] ? '<a href="' . $base . '/comercial/produtos/' . (int) $p['produto_id'] . '">' . View::e($p['produto_codigo'] ?? ('#' . $p['produto_id'])) . '</a>' : View::e($p['produto_codigo'] ?? '—') ?></dd></div>
        <?php if ($p['valor'] !== null): ?><div><dt>Valor envolvido</dt><dd>R$ <?= View::e(Formato::numero($p['valor'])) ?></dd></div><?php endif; ?>
        <div><dt>Origem</dt><dd><?= $p['importacao_id'] ? '<a href="' . $base . '/comercial/importacoes/' . (int) $p['importacao_id'] . '">Importação #' . (int) $p['importacao_id'] . '</a> · ' . View::e($importacao . ' · ' . $p['importacao_arquivo']) : '—' ?></dd></div>
        <div><dt>Criada em</dt><dd><?= View::e(Formato::dataHora($p['created_at'])) ?></dd></div>
        <div><dt>Responsável</dt><dd><?= View::e($p['responsavel_nome'] ?? '—') ?></dd></div>
        <?php if ($p['resolvido_em']): ?><div><dt>Encerrada em</dt><dd><?= View::e(Formato::dataHora($p['resolvido_em'])) ?></dd></div><?php endif; ?>
        <?php if ($p['justificativa']): ?><div><dt>Justificativa</dt><dd><?= nl2br(View::e($p['justificativa'])) ?></dd></div><?php endif; ?>
    </dl>
    <?php if ($dados !== null): ?>
        <details class="bloco"><summary>Dados da ocorrência</summary><pre class="json-dados"><?= View::e(json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre></details>
    <?php endif; ?>
</section>

<?php if ($tratar): ?>
    <section class="cartao">
        <h2>Tratar</h2>
        <form method="post" action="<?= $base ?>/comercial/pendencias/<?= (int) $p['id'] ?>">
            <?= $csrf ?>
            <div class="campos-2">
                <div class="campo"><label for="status">Status</label><select id="status" name="status"><?php foreach (Pendencia::STATUS as $v => $r): ?><option value="<?= $v ?>"<?= $p['status'] === $v ? ' selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></div>
                <div class="campo"><label for="responsavel_id">Responsável</label><select id="responsavel_id" name="responsavel_id"><option value="">Ninguém</option><?php foreach ($usuarios as $id => $nome): ?><option value="<?= $id ?>"<?= (int) $p['responsavel_id'] === $id ? ' selected' : '' ?>><?= View::e($nome) ?></option><?php endforeach; ?></select></div>
            </div>
            <div class="campo"><label for="justificativa">Justificativa / observação</label><textarea id="justificativa" name="justificativa" rows="3" maxlength="2000"><?= View::e($p['justificativa'] ?? '') ?></textarea>
                <small>Obrigatória para descartar.</small></div>
            <div class="form-acoes"><button type="submit" class="btn btn-primario">Salvar</button></div>
        </form>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../partes/alteracoes.php'; ?>
