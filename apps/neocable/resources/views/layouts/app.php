<?php
use Neo\Core\Icone;
use Neo\Core\Menu;
use Neo\Core\View;

$base = $config['base_path'] ?? '';
$modulos = Menu::doUsuario($usuario);
$iniciais = mb_strtoupper(implode('', array_map(static fn ($p) => mb_substr($p, 0, 1), array_slice(preg_split('/\s+/', trim($usuario->nome)) ?: [], 0, 2))));
$link = static function (string $chave, string $url, string $icone, string $rotulo, string $extra = '') use ($base, $menuAtivo): string {
    return '<a href="' . $base . $url . '"' . ($chave === $menuAtivo ? ' class="ativo" aria-current="page"' : '') . '>'
        . Icone::svg($icone) . '<span>' . View::e($rotulo) . '</span>' . $extra . '</a>';
};
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/../partes/head.php'; ?>
</head>
<body>
<div class="app">
    <aside class="lateral" id="lateral">
        <?php require __DIR__ . '/../partes/marca.php'; ?>

        <nav class="menu-grupo">
            <?= $link('inicio', '/painel', 'inicio', 'Início') ?>
        </nav>

        <?php foreach ($modulos as $chaveModulo => $modulo): ?>
            <nav class="menu-grupo" aria-label="<?= View::e($modulo['titulo']) ?>">
                <h4>
                    <?= View::e($modulo['titulo']) ?>
                    <?php if (!empty($modulo['em_desenvolvimento'])): ?><span class="selo-dev">Em desenvolvimento</span><?php endif; ?>
                </h4>
                <?php foreach ($modulo['itens'] as $chave => $item): ?>
                    <?= $link($chave, $item['url'], $item['icone'], $item['rotulo'], !Menu::entregue($item) ? '<span class="fase" title="Previsto para a Fase ' . $item['fase'] . '">F' . $item['fase'] . '</span>' : '') ?>
                <?php endforeach; ?>
            </nav>
        <?php endforeach; ?>

        <?php if ($usuario->ehGestor()): ?>
            <nav class="menu-grupo" aria-label="Administração">
                <h4>Administração</h4>
                <?= $link('usuarios', '/usuarios', 'usuarios', 'Usuários e permissões') ?>
                <?= $link('log', '/log', 'log', 'Log de operações') ?>
            </nav>
        <?php endif; ?>

        <div class="menu-grupo rodape-menu">
            <?= $link('perfil', '/perfil', 'chave', 'Minha conta') ?>
            <form method="post" action="<?= $base ?>/logout">
                <?= $csrf ?>
                <button type="submit" class="btn-texto menu-sair"><?= Icone::svg('sair') ?><span>Sair</span></button>
            </form>
        </div>
    </aside>

    <div class="principal">
        <header class="topo">
            <button type="button" class="botao-icone menu-abrir" data-menu-abrir aria-label="Abrir menu"><?= Icone::svg('menu') ?></button>
            <h1><?= View::e($titulo) ?></h1>
            <div class="acoes">
                <button type="button" class="botao-icone" data-tema-alternar aria-label="Alternar tema claro/escuro" title="Alternar tema">
                    <span class="so-escuro"><?= Icone::svg('sol') ?></span><span class="so-claro"><?= Icone::svg('lua') ?></span>
                </button>
                <div class="usuario-topo">
                    <span class="avatar" aria-hidden="true"><?= View::e($iniciais) ?></span>
                    <div>
                        <?= View::e($usuario->nome) ?>
                        <small><?= View::e($usuario->ehGestor() ? 'Gestor' : 'Usuário') ?><?= $usuario->cargo ? ' · ' . View::e($usuario->cargo) : '' ?></small>
                    </div>
                </div>
            </div>
        </header>

        <main class="conteudo">
            <?php if (!empty($flash)): ?><div class="alerta alerta-ok" role="status"><?= View::e($flash) ?></div><?php endif; ?>
            <?php if (!empty($flashErro)): ?><div class="alerta alerta-erro" role="alert"><?= View::e($flashErro) ?></div><?php endif; ?>
            <?= $content ?>
        </main>
    </div>
</div>
<div class="veu" data-menu-fechar></div>
</body>
</html>
