<?php
use Neo\Core\Formato;
use Neo\Core\Icone;
use Neo\Core\View;

$base = $config['base_path'] ?? '';
$primeiro = explode(' ', trim($usuario->nome))[0];
$hora = (int) date('G');
$saudacao = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');
$dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
$meses = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$hoje = $dias[(int) date('w')] . ', ' . date('j') . ' de ' . $meses[(int) date('n')] . ' de ' . date('Y');
$reais = static fn (?string $v): string => $v === null ? '—' : 'R$ ' . Formato::valor($v);
$n = static fn ($x): string => number_format((int) $x, 0, ',', '.');
$tiposImportacao = ['vendas' => 'Relatório de vendas', 'notas' => 'Relatório de notas', 'tabela_precos' => 'Tabela de preços', 'cadastro_produtos' => 'Cadastro de produtos'];

// acoes rapidas conforme a permissao
$acoes = [];
if ($usuario->pode('comercial.tabelas.ver') || $usuario->pode('comercial.propostas')) {
    $acoes[] = ['Consultar preço', 'busca', '#', 'data-focar-busca'];
}
if ($usuario->pode('comercial.propostas')) {
    $acoes[] = ['Nova proposta', 'proposta', $base . '/comercial/propostas/nova', ''];
}
if ($usuario->pode('comercial.dashboard')) {
    $acoes[] = ['Dashboard', 'grafico', $base . '/comercial/dashboard', ''];
}
if ($usuario->pode('comercial.importar')) {
    $acoes[] = ['Importar dados', 'upload', $base . '/comercial/importacao', ''];
}
?>
<div class="inicio">

<?php if (!empty($tutorialAuto)): ?><div data-tutorial-auto hidden></div><?php endif; ?>
<section class="inicio-hero">
    <?php require __DIR__ . '/../partes/cabos-fundo.php'; ?>
    <div class="inicio-hero-texto">
        <span class="auth-selo"><span class="auth-pulso"></span> Conectado ao UNO &middot; <?= View::e($hoje) ?></span>
        <h2><?= $saudacao ?>, <em><?= View::e($primeiro) ?></em>.</h2>
        <p>Vendas, faturamento, preços e clientes da NeoCable com dados reais importados do UNO, cada número rastreável até a importação.</p>
        <?php if ($acoes !== []): ?>
            <div class="inicio-acoes">
                <?php foreach ($acoes as $i => [$rotulo, $icone, $url, $extra]): ?>
                    <a class="btn<?= $i === 0 ? ' btn-primario btn-energia' : ' btn-vidro' ?>" href="<?= View::e($url) ?>" <?= $extra ?>><?= Icone::svg($icone) ?> <?= $rotulo ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <div class="inicio-hero-corte"><?php require __DIR__ . '/../partes/corte-cabo.php'; ?></div>
</section>
<?php if (!empty($campanhasMkt)): ?>
    <section class="inicio-campanhas" aria-label="Campanhas do marketing">
        <?php foreach ($campanhasMkt as $c): ?>
            <a class="inicio-campanha" href="<?= $base ?>/comercial/vitrine/campanhas/<?= $c['id'] ?>" style="--c: <?= View::e($c['cor']) ?>">
                <?php if ($c['banner_arquivo'] !== null): ?><img src="<?= $base ?>/comercial/vitrine/campanhas/<?= $c['id'] ?>/banner" alt="" loading="lazy"><?php endif; ?>
                <span class="mkt-slide-veu"></span>
                <span class="inicio-campanha-texto"><small><?= Icone::svg('megafone') ?> Campanha do marketing<?= !$c['lida'] ? ' · <b>nova</b>' : '' ?></small><strong><?= View::e($c['titulo']) ?></strong><?php if ($c['slogan']): ?><em><?= View::e($c['slogan']) ?></em><?php endif; ?></span>
                <span class="inicio-campanha-prazo"><?= View::e(\Neo\Models\MktCampanha::prazoTexto($c)) ?> →</span>
            </a>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php if ($mes !== null || $ultimaImportacao !== null): ?>
    <section class="inicio-pulso" aria-label="Pulso do mês">
        <?php if ($mes !== null): ?>
            <?php foreach (['vendas' => ['Vendas no mês', 'carrinho', 'pedido(s)', 'tom-1'], 'faturamento' => ['Faturado no mês', 'nota', 'nota(s)', 'tom-2']] as $b => [$rotulo, $icone, $docs, $tom]): ?>
                <a class="pulso-card <?= $tom ?>" href="<?= $base ?>/comercial/<?= $b === 'vendas' ? 'vendas' : 'faturamento' ?>">
                    <span class="kpi-ic"><?= Icone::svg($icone) ?></span>
                    <div>
                        <span class="kpi-rotulo"><?= $rotulo ?></span>
                        <?php if ($mes['regras'][$b]): ?>
                            <strong><?= $reais($mes[$b]['valor']) ?></strong>
                            <small><?= $n($mes[$b]['docs']) ?> <?= $docs ?> · <?= $meses[(int) date('n')] ?> até <?= date('d/m') ?></small>
                        <?php else: ?>
                            <strong>—</strong>
                            <small><?= $b === 'vendas' ? 'nenhuma situação de pedido marcada' : 'nenhuma NOP marcada' ?> para contar</small>
                        <?php endif; ?>
                    </div>
                    <i class="pulso-fio" aria-hidden="true"></i>
                </a>
            <?php endforeach; ?>
            <?php
            $kmMes = $mes['regras']['vendas'] && $mes['vendas']['mt'] !== null
                ? (string) \Neo\Models\Indicadores::consultar('SELECT CAST(? AS DECIMAL(30,6)) / 1000 AS km', [$mes['vendas']['mt']])[0]['km'] : null;
            ?>
            <div class="pulso-card tom-3">
                <span class="kpi-ic"><?= Icone::svg('cabo') ?></span>
                <div>
                    <span class="kpi-rotulo">Cabo vendido no mês</span>
                    <strong><?= $kmMes !== null ? Formato::valor($kmMes, 3) . ' km' : '—' ?></strong>
                    <small><?= $mes['regras']['vendas'] && $mes['vendas']['kg'] !== null ? Formato::valor($mes['vendas']['kg'], 0) . ' kg em itens por quilo' : 'itens vendidos em metro' ?></small>
                </div>
                <i class="pulso-fio" aria-hidden="true"></i>
            </div>
        <?php endif; ?>
        <?php if ($ultimaImportacao !== null || $usuario->pode('comercial.importar')): ?>
            <a class="pulso-card tom-3" href="<?= $base ?>/comercial/<?= $usuario->pode('comercial.importacoes.ver') ? 'importacoes' : 'importacao' ?>">
                <span class="kpi-ic"><?= Icone::svg('relogio') ?></span>
                <div>
                    <span class="kpi-rotulo">Última importação</span>
                    <?php if ($ultimaImportacao !== null): ?>
                        <strong><?= date('d/m/Y H:i', strtotime((string) $ultimaImportacao['quando'])) ?></strong>
                        <small><?= View::e($tiposImportacao[$ultimaImportacao['tipo']] ?? $ultimaImportacao['tipo']) ?></small>
                    <?php else: ?>
                        <strong>Nenhuma</strong>
                        <small>importe os relatórios do UNO</small>
                    <?php endif; ?>
                </div>
                <i class="pulso-fio" aria-hidden="true"></i>
            </a>
        <?php endif; ?>
    </section>
<?php endif; ?>

<div class="inicio-grade">
    <div class="inicio-modulos">
        <?php foreach ($modulos as $modulo): ?>
            <section class="secao-titulo inicio-secao">
                <div><h2><?= View::e($modulo['titulo']) ?><?php if (!empty($modulo['em_desenvolvimento'])): ?> <span class="selo-dev">Em desenvolvimento</span><?php endif; ?></h2>
                    <p><?= !empty($modulo['em_desenvolvimento']) ? 'Módulo previsto para depois do Comercial.' : 'Módulos liberados para o seu acesso.' ?></p></div>
            </section>
            <div class="grade-modulos">
                <?php foreach ($modulo['itens'] as $item): ?>
                    <a class="modulo" href="<?= $base . $item['url'] ?>">
                        <span class="ic"><?= Icone::svg($item['icone']) ?></span>
                        <?php if (!\Neo\Core\Menu::entregue($item)): ?><span class="fase">Fase <?= (int) $item['fase'] ?></span><?php endif; ?>
                        <strong><?= View::e($item['rotulo']) ?></strong>
                        <p><?= View::e($item['descricao']) ?></p>
                        <i class="modulo-fio" aria-hidden="true"></i>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <aside class="cartao inicio-noticias" data-inicio-noticias aria-label="Notícias do segmento">
        <div class="cartao-cabecalho">
            <div><h2><?= Icone::svg('info') ?> Notícias do segmento</h2>
                <p class="sub" data-noticias-quando>Metais, setor elétrico, cabos e economia · atualiza sozinho</p></div>
        </div>
        <ol class="lista-noticias" data-noticias-lista><li class="vazio-texto">Carregando notícias…</li></ol>
    </aside>
</div>

</div>
