<?php
use Neo\Core\Avatar;
use Neo\Core\Icone;
use Neo\Core\View;

$b = $config['base_path'] ?? '';
$atualDados = null;
foreach ($conversas as $c) {
    if ($c['id'] === $atual) {
        $atualDados = $c;
    }
}
$outros = array_values(array_filter($equipe, static fn ($p) => $p['id'] !== $usuario->id));
$setores = array_values(array_unique(array_filter(array_map(static fn ($p) => (string) $p['setor'], $outros))));
sort($setores);
$icone = static fn (array $c) => $c['tipo'] === 'direta'
    ? Avatar::html($b, $c['nome'], $c['foto'], 'avatar') . ($c['online'] ? '<i class="online" title="Online"></i>' : '')
    : '<span class="avatar avatar-grupo" aria-hidden="true">' . Icone::svg($c['tipo'] === 'geral' ? 'rede' : 'usuarios') . '</span>';
?>
<?php
$pessoasJson = array_map(static fn ($p) => ['id' => $p['id'], 'nome' => $p['nome'], 'setor' => (string) $p['setor'], 'foto' => Avatar::url($b, $p['foto_arquivo']), 'iniciais' => \Neo\Models\Usuario::iniciais($p['nome'])], $outros);
?>
<div class="chat" data-chat data-base="<?= $b ?>" data-atual="<?= (int) $atual ?>" data-tipo="<?= View::e((string) ($atualDados['tipo'] ?? '')) ?>"
     data-pessoas="<?= View::e(json_encode($pessoasJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" data-emojis="<?= View::e(json_encode(\Neo\Models\Chat::EMOJIS, JSON_UNESCAPED_UNICODE)) ?>">
    <aside class="chat-lado">
        <div class="chat-lado-topo">
            <form method="post" action="<?= $b ?>/equipe/chat/direta" class="chat-nova">
                <?= $csrf ?>
                <select name="usuario_id" aria-label="Conversar com" data-enviar-ao-mudar>
                    <option value="">+ Conversar com…</option>
                    <?php foreach ($outros as $p): ?><option value="<?= $p['id'] ?>"><?= View::e($p['nome']) ?><?= $p['setor'] ? ' · ' . View::e($p['setor']) : '' ?></option><?php endforeach; ?>
                </select>
                <noscript><button class="btn btn-pequeno">Abrir</button></noscript>
            </form>
            <button type="button" class="btn btn-pequeno" data-abrir="#nova-equipe" title="Nova equipe"><?= Icone::svg('usuarios') ?> Nova equipe</button>
        </div>
        <ul class="chat-conversas" data-chat-conversas>
            <?php foreach ($conversas as $c): ?>
                <li><a href="<?= $b ?>/equipe/chat?c=<?= $c['id'] ?>" class="<?= $c['id'] === $atual ? 'ativa' : '' ?>" data-conversa="<?= $c['id'] ?>">
                    <span class="chat-ic"><?= $icone($c) ?></span>
                    <span class="chat-resumo"><strong><?= View::e($c['nome']) ?></strong><small><?= $c['ultima'] !== null ? View::e(($c['ultima_de'] ? explode(' ', $c['ultima_de'])[0] . ': ' : '') . preg_replace(['/@\{u:\d+\}/', '/#\{(\w+):\d+\}/'], ['@…', '#$1'], $c['ultima'])) : ($c['tipo'] === 'geral' ? 'Canal de toda a equipe' : 'Sem mensagens') ?></small></span>
                    <?php if ($c['nao_lidas'] > 0 && $c['id'] !== $atual): ?><span class="menu-badge"><?= $c['nao_lidas'] ?></span><?php endif; ?>
                </a></li>
            <?php endforeach; ?>
        </ul>
    </aside>

    <section class="chat-principal">
        <?php if ($atualDados !== null): ?>
            <header class="chat-cabecalho">
                <span class="chat-ic"><?= $icone($atualDados) ?></span>
                <div><h2><?= View::e($atualDados['nome']) ?></h2>
                    <small><?php if ($atualDados['tipo'] === 'direta'): ?><?= $atualDados['online'] ? 'online agora' : 'conversa direta' ?><?php elseif ($atualDados['tipo'] === 'geral'): ?>toda a equipe<?php else: ?><?= count($membros) ?> participantes: <?= View::e(implode(', ', array_map(static fn ($m) => explode(' ', $m['nome'])[0], $membros))) ?><?php endif; ?></small></div>
                <?php if ($atualDados['tipo'] === 'equipe'): ?>
                    <details class="chat-menu">
                        <summary class="botao-icone" title="Participantes"><?= Icone::svg('usuarios') ?></summary>
                        <div class="chat-menu-corpo">
                            <form method="post" action="<?= $b ?>/equipe/chat/<?= $atual ?>/membros">
                                <?= $csrf ?>
                                <label for="add-membro">Adicionar à equipe</label>
                                <select id="add-membro" name="membros[]" multiple size="6">
                                    <?php $ids = array_map(static fn ($m) => (int) $m['id'], $membros); foreach ($outros as $p): if (in_array($p['id'], $ids, true)) { continue; } ?>
                                        <option value="<?= $p['id'] ?>"><?= View::e($p['nome']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn btn-pequeno" type="submit">Adicionar</button>
                            </form>
                            <form method="post" action="<?= $b ?>/equipe/chat/<?= $atual ?>/sair" data-confirmar="Sair da equipe <?= View::e($atualDados['nome']) ?>?"><?= $csrf ?><button class="btn btn-perigo btn-pequeno" type="submit">Sair da equipe</button></form>
                        </div>
                    </details>
                <?php endif; ?>
            </header>
            <div class="chat-mensagens" data-chat-mensagens aria-live="polite">
                <p class="chat-carregando">Carregando conversa…</p>
            </div>
            <div class="chat-digitando" data-chat-digitando hidden><span class="nz-digitando"><i></i><i></i><i></i></span> <span data-chat-digitando-texto></span></div>
            <form class="chat-escrever" data-chat-form>
                <?= $csrf ?>
                <div class="chat-sugestoes" data-chat-sugestoes role="listbox" hidden></div>
                <div class="chat-emojis" data-chat-emojis hidden></div>
                <button type="button" class="botao-icone chat-emoji-botao" data-chat-emoji aria-label="Inserir emoji" title="Emoji">🙂</button>
                <textarea name="texto" rows="1" maxlength="4000" placeholder="Mensagem para <?= View::e($atualDados['nome']) ?>" aria-label="Mensagem" required autocomplete="off"></textarea>
                <button class="btn btn-primario" type="submit" aria-label="Enviar"><?= Icone::svg('enviar') ?></button>
            </form>
            <div class="chat-dicas"><span><kbd>@</kbd> mencionar</span><span><kbd>#</kbd> citar cliente, proposta, tarefa, produto, grupo ou material</span><span><kbd>/</kbd> comandos (Neozin, lembrete, tarefa)</span><span><kbd>Enter</kbd> envia · <kbd>Shift</kbd>+<kbd>Enter</kbd> nova linha</span></div>
        <?php else: ?>
            <div class="vazio"><div class="ic"><?= Icone::svg('chat') ?></div><h2>Escolha uma conversa</h2></div>
        <?php endif; ?>
    </section>
</div>

<section class="cartao nova-equipe" id="nova-equipe" hidden>
    <h2>Nova equipe</h2>
    <p class="sub">Um grupo de conversa com as pessoas que você escolher (ex.: Comercial Norte, Engenharia, Projeto Equatorial).</p>
    <form method="post" action="<?= $b ?>/equipe/chat/equipes">
        <?= $csrf ?>
        <div class="campo"><label for="eq-nome">Nome</label><input id="eq-nome" name="nome" maxlength="80" required></div>
        <?php if ($setores !== []): ?>
            <div class="chips equipe-setores"><span class="sub">Marcar setor:</span>
                <?php foreach ($setores as $s): ?><button type="button" class="chip" data-marcar-setor="<?= View::e($s) ?>"><?= View::e($s) ?></button><?php endforeach; ?></div>
        <?php endif; ?>
        <div class="equipe-pessoas">
            <?php foreach ($outros as $p): ?>
                <label class="check pessoa-check" data-setor="<?= View::e((string) $p['setor']) ?>"><input type="checkbox" name="membros[]" value="<?= $p['id'] ?>">
                    <?= Avatar::html($b, $p['nome'], $p['foto_arquivo'], 'avatar avatar-sm') ?><span><?= View::e($p['nome']) ?><small><?= View::e((string) $p['setor']) ?></small></span></label>
            <?php endforeach; ?>
        </div>
        <div class="form-acoes"><button type="button" class="btn" data-fechar="#nova-equipe">Cancelar</button><button class="btn btn-primario" type="submit">Criar equipe</button></div>
    </form>
</section>
