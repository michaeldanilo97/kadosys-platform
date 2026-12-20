<?php
use Neo\Core\Avatar;
use Neo\Core\Icone;
use Neo\Core\View;

$b = $config['base_path'] ?? '';
$online = count(array_filter($equipe, static fn ($p) => $p['online']));
?>
<section class="cartao">
    <div class="cartao-cabecalho">
        <div><h2>Pessoas</h2><p class="sub"><?= count($equipe) ?> na equipe · <span class="ponto-online"></span> <?= $online ?> online agora</p></div>
        <label class="busca-campo"><?= Icone::svg('busca') ?><span class="sr-only">Buscar pessoa</span><input type="search" placeholder="Buscar por nome, setor ou cargo" data-filtrar-linhas=".pessoas-grade .pessoa-card"></label>
    </div>
</section>
<div class="pessoas-grade">
    <?php foreach ($equipe as $p): ?>
        <article class="pessoa-card cartao">
            <div class="pessoa-foto"><?= Avatar::html($b, $p['nome'], $p['foto_arquivo'], 'avatar avatar-lg') ?><?php if ($p['online']): ?><i class="online" title="Online"></i><?php endif; ?></div>
            <h3><?= View::e($p['nome']) ?><?= $p['id'] === $usuario->id ? ' <small>(você)</small>' : '' ?></h3>
            <p class="pessoa-cargo"><?= View::e(implode(' · ', array_filter([$p['cargo'], $p['setor']]))) ?: '—' ?></p>
            <?php if ($p['sobre']): ?><p class="pessoa-sobre"><?= View::e($p['sobre']) ?></p><?php endif; ?>
            <div class="pessoa-contato">
                <?php if ($p['ramal']): ?><span>Ramal <?= View::e($p['ramal']) ?></span><?php endif; ?>
                <?php if ($p['telefone']): ?><span><?= View::e($p['telefone']) ?></span><?php endif; ?>
            </div>
            <?php if ($p['id'] !== $usuario->id): ?>
                <form method="post" action="<?= $b ?>/equipe/chat/direta"><?= $csrf ?><input type="hidden" name="usuario_id" value="<?= $p['id'] ?>"><button class="btn btn-pequeno btn-primario" type="submit"><?= Icone::svg('chat') ?> Conversar</button></form>
            <?php else: ?>
                <a class="btn btn-pequeno" href="<?= $b ?>/perfil">Editar meu perfil</a>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</div>
