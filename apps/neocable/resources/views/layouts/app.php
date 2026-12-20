<?php
use Neo\Core\Icone;
use Neo\Core\Menu;
use Neo\Core\View;
use Neo\Models\TabelaPreco;

$base = $config['base_path'] ?? '';
$modulos = Menu::doUsuario($usuario);
$iniciais = mb_strtoupper(implode('', array_map(static fn ($p) => mb_substr($p, 0, 1), array_slice(preg_split('/\s+/', trim($usuario->nome)) ?: [], 0, 2))));
$link = static function (string $chave, string $url, string $icone, string $rotulo, string $extra = '') use ($base, $menuAtivo): string {
    return '<a href="' . $base . $url . '" title="' . View::e($rotulo) . '"' . ($chave === $menuAtivo ? ' class="ativo" aria-current="page"' : '') . '>'
        . Icone::svg($icone) . '<span>' . View::e($rotulo) . '</span>' . $extra . '</a>';
};
// cabecalho: tabela vigente e pesquisa de preco (quem consulta tabelas ou monta propostas)
$podePreco = $usuario->pode('comercial.tabelas.ver') || $usuario->pode('comercial.propostas');
$vigente = null;

if ($podePreco) {
    try {
        $vigente = TabelaPreco::vigente();
    } catch (\Throwable) {
        $vigente = null;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/../partes/head.php'; ?>
</head>
<body>
<div class="app">
    <aside class="lateral" id="lateral">
        <div class="lateral-topo">
            <?php require __DIR__ . '/../partes/marca.php'; ?>
            <button type="button" class="botao-icone menu-recolher" data-menu-recolher aria-label="Recolher menu" title="Recolher menu"><?= Icone::svg('recolher') ?></button>
        </div>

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
                    <?= $link($chave, $item['url'], $item['icone'], $item['rotulo'], !Menu::entregue($item) ? '<span class="fase" title="Previsto para a Fase ' . $item['fase'] . '">F' . $item['fase'] . '</span>' : (in_array($chave, ['chat', 'tarefas', 'vitrine', 'mkt_pedidos', 'avisos'], true) ? '<span class="menu-badge" data-badge="' . $chave . '" hidden></span>' : '')) ?>
                <?php endforeach; ?>
            </nav>
        <?php endforeach; ?>

        <?php if ($usuario->ehGestor()): ?>
            <nav class="menu-grupo" aria-label="Administração">
                <h4>Administração</h4>
                <?= $link('usuarios', '/usuarios', 'usuarios', 'Usuários e permissões') ?>
                <?= $link('log', '/log', 'log', 'Log de operações') ?>
                <?= $link('resumo', '/resumo-semanal', 'nota', 'Resumo semanal') ?>
            </nav>
        <?php endif; ?>

        <div class="menu-grupo rodape-menu">
            <?= $link('perfil', '/perfil', 'usuarios', 'Meu perfil') ?>
            <form method="post" action="<?= $base ?>/logout">
                <?= $csrf ?>
                <button type="submit" class="btn-texto menu-sair"><?= Icone::svg('sair') ?><span>Sair</span></button>
            </form>
        </div>
    </aside>

    <div class="principal">
        <div class="topo-fixo">
        <header class="topo">
            <button type="button" class="botao-icone menu-abrir" data-menu-abrir aria-label="Abrir menu"><?= Icone::svg('menu') ?></button>
            <h1><?= View::e($titulo) ?></h1>
            <?php if ($podePreco): ?>
                <div class="topo-preco">
                    <?php if ($vigente !== null): ?>
                        <?php $tagVigente = $usuario->pode('comercial.tabelas.ver') ? 'a' : 'span'; ?>
                        <<?= $tagVigente ?> class="tabela-vigente"<?= $tagVigente === 'a' ? ' href="' . $base . '/comercial/tabelas/' . $vigente['id'] . '"' : '' ?> title="Tabela de preços vigente hoje (última versão importada da competência mais recente já iniciada)">
                            <?= Icone::svg('tabela') ?><span><small>Tabela vigente</small><?= View::e(TabelaPreco::competenciaTexto($vigente['competencia'])) ?><?= $vigente['versoes'] > 1 ? ' · v' . $vigente['versao'] : '' ?></span></<?= $tagVigente ?>>
                    <?php else: ?>
                        <span class="tabela-vigente sem"><?= Icone::svg('tabela') ?><span><small>Tabela vigente</small>nenhuma importada</span></span>
                    <?php endif; ?>
                    <div class="busca-preco" data-busca-preco data-url="<?= $base ?>/comercial/precos/consulta" data-proposta="<?= $usuario->pode('comercial.propostas') ? $base . '/comercial/propostas/nova' : '' ?>">
                        <label class="busca-campo"><?= Icone::svg('busca') ?><span class="sr-only">Pesquisar preço por código</span>
                            <input type="search" placeholder="Pesquisar preço por código" autocomplete="off" data-busca-entrada<?= $vigente === null ? ' disabled' : '' ?>>
                            <kbd>/</kbd></label>
                        <div class="busca-resultados" data-busca-resultados hidden></div>
                    </div>
                </div>
            <?php endif; ?>
            <div class="acoes">
                <button type="button" class="botao-icone botao-instalar" data-instalar hidden aria-label="Instalar o app no aparelho" title="Instalar o app (ícone na tela inicial)">
                    <?= Icone::svg('instalar') ?><span>Instalar app</span>
                </button>
                <button type="button" class="botao-icone" data-tela-cheia aria-label="Tela cheia" title="Tela cheia (F11)">
                    <span class="so-normal"><?= Icone::svg('expandir') ?></span><span class="so-cheia"><?= Icone::svg('reduzir') ?></span>
                </button>
                <button type="button" class="botao-icone" data-tema-alternar aria-label="Alternar tema claro/escuro" title="Alternar tema">
                    <span class="so-escuro"><?= Icone::svg('sol') ?></span><span class="so-claro"><?= Icone::svg('lua') ?></span>
                </button>
                <a class="usuario-topo" href="<?= $base ?>/perfil" title="Meu perfil">
                    <?= \Neo\Core\Avatar::html($base, $usuario->nome, $usuario->foto) ?>
                    <div>
                        <?= View::e($usuario->nome) ?>
                        <small><?= View::e($usuario->ehGestor() ? 'Gestor' : 'Usuário') ?><?= $usuario->cargo ? ' · ' . View::e($usuario->cargo) : '' ?></small>
                    </div>
                </a>
            </div>
        </header>
        <div class="faixa-mercado" data-faixa-mercado data-noticias="<?= $base ?>/noticias">
            <div class="mercado-dolar" data-dolar title="Dólar comercial, fonte AwesomeAPI. Atualiza a cada minuto.">
                <span class="mercado-rotulo">USD</span>
                <span class="mercado-par"><em>Compra</em><strong data-dolar-valor>—</strong></span>
                <span class="mercado-par"><em>Venda</em><strong data-dolar-venda>—</strong></span>
                <span class="mercado-var" data-dolar-var></span><small data-dolar-hora></small>
            </div>
            <div class="noticias-trilho" data-noticias-trilho aria-label="Notícias do segmento">
                <div class="noticias-fita" data-noticias-fita><span class="noticia-vazia">Carregando notícias do segmento…</span></div>
            </div>
        </div>
        </div>

        <main class="conteudo">
            <?php if (!empty($flash)): ?><div class="alerta alerta-ok" role="status"><?= View::e($flash) ?></div><?php endif; ?>
            <?php if (!empty($flashErro)): ?><div class="alerta alerta-erro" role="alert"><?= View::e($flashErro) ?></div><?php endif; ?>
            <?= $content ?>
        </main>
    </div>
</div>
<div class="veu" data-menu-fechar></div>
<div class="avisos" data-avisos data-pulso="<?= $base ?>/equipe/pulso" data-base="<?= $base ?>" aria-live="polite"></div>
<?php require __DIR__ . '/../partes/neozin.php'; ?>
<?php
// logo apos o login: os cabos terminam de se conectar e a tela some sozinha
$nomeConexao = \Neo\Core\Session::flash('entrada');
if ($nomeConexao !== null) {
    $faseConexao = 'entrada';
    $nomeConexao = (string) $nomeConexao;
    require __DIR__ . '/../partes/conexao.php';
}
?>
</body>
</html>
