<?php
use Neo\Core\Formato;
use Neo\Core\Grafico;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Familia;
use Neo\Models\Indicadores;

$acao = ($config['base_path'] ?? '') . '/comercial/dashboard';
$ocultos = ['base' => $base];
require __DIR__ . '/../partes/bi-apoio.php';
$tv = $totais['vendas'];
$tf = $totais['faturamento'];
$n = static fn ($x): string => number_format((int) $x, 0, ',', '.');
$chavesMeses = array_keys($mensal['vendas']['atual'] + $mensal['faturamento']['atual']);
sort($chavesMeses);
$mesesGrafico = Grafico::meses($f['de'] !== '' ? $f['de'] : ($chavesMeses[0] ?? date('Y-m')) . '-01', $f['ate'] !== '' ? $f['ate'] : (end($chavesMeses) ?: date('Y-m')) . '-01');
$alinhar = static function (array $serie, string $deslocar): array {
    $saida = [];

    foreach ($serie as $mes => $r) {
        $saida[(new DateTimeImmutable($mes . '-01'))->modify($deslocar)->format('Y-m')] = $r['valor'];
    }

    return $saida;
};
$pf = $pedidosFaturados;
// metros e quilos em linhas separadas (nunca somados)
$volumeLinhas = static fn (?string $mt, ?string $kg): string => str_replace(' · ', '<br>', $volume($mt, $kg));
$urlDash = '/comercial/dashboard';
$rotuloBase = $base === 'vendas' ? 'vendas' : 'faturamento';

// serie mensal de um campo (para os minigraficos dos cartoes)
$serieMes = static function (array $porMes, string $campo) use ($mesesGrafico): array {
    return array_map(static fn (string $m) => $porMes[$m][$campo] ?? null, $mesesGrafico);
};

// variacao contra o mesmo periodo do ano anterior (seta + texto: nao depende so da cor)
$tendencia = static function (?string $atual, ?string $ant) use ($anterior): string {
    if (!$anterior) {
        return '';
    }

    $v = Indicadores::variacao($atual ?? '0', $ant);

    if ($v === null) {
        return '<span class="tendencia neutra" title="Sem movimento no mesmo período do ano anterior">sem base anterior</span>';
    }

    $sobe = (float) $v > 0;
    $desce = str_starts_with($v, '-');

    return '<span class="tendencia ' . ($sobe ? 'sobe' : ($desce ? 'desce' : 'neutra')) . '" title="Comparado com o mesmo período do ano anterior">'
        . '<b aria-hidden="true">' . ($sobe ? '▲' : ($desce ? '▼' : '■')) . '</b>' . ($sobe ? '+' : '') . Formato::valor($v) . '%<em>vs ano anterior</em></span>';
};

// numero com contagem animada: o texto final e sempre o exato do servidor
$contar = static fn (?string $valor, string $texto, int $casas = 2): string => $valor === null
    ? View::e($texto)
    : '<span data-contar="' . View::e($valor) . '" data-casas="' . $casas . '">' . View::e($texto) . '</span>';

// filtros ativos (chips removiveis)
$nomeGrupo = static function (string $id) use ($grupos): string {
    if ($id === 'sem') {
        return 'Sem grupo';
    }

    foreach ($grupos as $gr) {
        if ((string) $gr['id'] === $id) {
            return (string) $gr['nome'];
        }
    }

    return $id;
};
$nomeFamilia = static function (string $id) use ($familias): string {
    foreach ($familias as $fa) {
        if ((string) $fa['id'] === $id) {
            return Familia::nome($fa);
        }
    }

    return $id;
};
$ativos = array_filter([
    'cliente' => $f['cliente'] !== '' ? ['Cliente', $f['cliente']] : null,
    'grupo' => $f['grupo'] !== '' ? ['Grupo', $nomeGrupo($f['grupo'])] : null,
    'regiao' => $f['regiao'] !== '' ? ['Região', $f['regiao']] : null,
    'uf' => $f['uf'] !== '' ? ['UF', $f['uf']] : null,
    'produto' => $f['produto'] !== '' ? ['Produto', $f['produto']] : null,
    'familia' => $f['familia'] !== '' ? ['Família', $nomeFamilia($f['familia'])] : null,
    'vendedor' => $f['vendedor'] !== '' ? ['Vendedor', $f['vendedor']] : null,
]);
$anoHoje = (int) date('Y');
$atalhos = [
    (string) $anoHoje => 'Este ano',
    (string) ($anoHoje - 1) => (string) ($anoHoje - 1),
    'todos' => 'Todo o período',
];
?>
<div class="dash">

<header class="dash-topo revelar">
    <svg class="dash-cabos" viewBox="0 0 1200 220" preserveAspectRatio="none" aria-hidden="true">
        <?php foreach (['M-20,190 C260,190 380,60 640,90 S1000,200 1220,70', 'M-20,205 C300,200 420,110 700,130 S1020,40 1220,110', 'M-20,170 C220,150 460,40 760,60 S1060,170 1220,150'] as $ic => $dCabo): ?>
            <path class="cabo c<?= $ic + 1 ?>" d="<?= $dCabo ?>"/>
            <path class="cabo-pulso c<?= $ic + 1 ?>" d="<?= $dCabo ?>" pathLength="100" style="--d:<?= $ic * 1.7 ?>s"/>
        <?php endforeach; ?>
    </svg>
    <div class="dash-titulo">
        <span class="sobretitulo"><?= Icone::svg('calendario') ?> Período analisado</span>
        <h2><?= View::e($periodo['rotulo']) ?></h2>
        <p><?= $anterior ? 'Comparado com ' . date('d/m/Y', strtotime($anterior['de'])) . ' a ' . date('d/m/Y', strtotime($anterior['ate'])) . ' · ' : '' ?>valores sem IPI · vendas pela abertura do pedido, faturamento pela data da nota</p>
    </div>
    <div class="dash-controles">
        <nav class="segmentado" aria-label="Período rápido">
            <?php foreach ($atalhos as $valorAno => $rotuloAno): ?>
                <?php $atalhoAtivo = $periodo['ano'] === (string) $valorAno && $periodo['mes'] === ''; ?>
                <a href="<?= View::e($linkBi($urlDash, ['ano' => $valorAno, 'mes' => '', 'de' => '', 'ate' => '', 'base' => $base])) ?>"<?= $atalhoAtivo ? ' class="ativo" aria-current="true"' : '' ?>><?= View::e($rotuloAno) ?></a>
            <?php endforeach; ?>
        </nav>
        <button type="button" class="btn btn-filtros" data-filtros-alternar aria-controls="painel-filtros" aria-expanded="true">
            <?= Icone::svg('filtro') ?> Filtros<?php if ($ativos !== []): ?><span class="contador"><?= count($ativos) ?></span><?php endif; ?>
        </button>
    </div>
    <?php if ($ativos !== []): ?>
        <div class="chips" aria-label="Filtros ativos">
            <?php foreach ($ativos as $campoFiltro => [$rotFiltro, $valFiltro]): ?>
                <a class="chip" href="<?= View::e($linkBi($urlDash, [$campoFiltro => '', 'base' => $base])) ?>" title="Remover este filtro">
                    <span><?= View::e($rotFiltro) ?>:</span> <?= View::e(mb_strimwidth((string) $valFiltro, 0, 40, '…')) ?> <?= Icone::svg('fechar') ?></a>
            <?php endforeach; ?>
            <a class="chip chip-limpar" href="<?= View::e($acao . '?' . http_build_query(['base' => $base])) ?>">Limpar tudo</a>
        </div>
    <?php endif; ?>
</header>

<section class="cartao painel-filtros" id="painel-filtros" data-recolher="<?= $ativos === [] && $periodo['mes'] === '' && $periodo['ano'] !== '' ? '1' : '0' ?>">
    <div class="painel-filtros-corpo"><div>
        <?php $filtrosSoFormulario = true; require __DIR__ . '/../partes/bi-filtros.php'; ?>
    </div></div>
</section>

<?php require __DIR__ . '/../partes/bi-alertas.php'; ?>

<div class="kpis-destaque">
    <article class="kpi-card revelar tom-1">
        <header><span class="kpi-ic"><?= Icone::svg('carrinho') ?></span><span class="kpi-rotulo">Total de vendas</span></header>
        <strong class="kpi-numero"><?= $contar($tv['atual']['valor'], $reais($tv['atual']['valor'])) ?></strong>
        <footer><?= $tendencia($tv['atual']['valor'], $tv['anterior']['valor'] ?? null) ?></footer>
        <?= Grafico::faisca($serieMes($mensal['vendas']['atual'], 'valor'), 'serie-1') ?>
    </article>
    <article class="kpi-card revelar tom-2">
        <header><span class="kpi-ic"><?= Icone::svg('nota') ?></span><span class="kpi-rotulo">Total faturado</span></header>
        <strong class="kpi-numero"><?= $contar($tf['atual']['valor'], $reais($tf['atual']['valor'])) ?></strong>
        <footer><?= $tendencia($tf['atual']['valor'], $tf['anterior']['valor'] ?? null) ?></footer>
        <?= Grafico::faisca($serieMes($mensal['faturamento']['atual'], 'valor'), 'serie-2') ?>
    </article>
    <article class="kpi-card revelar tom-1">
        <header><span class="kpi-ic"><?= Icone::svg('tabela') ?></span><span class="kpi-rotulo">Pedidos</span></header>
        <strong class="kpi-numero"><?= $contar((string) $tv['atual']['docs'], $n($tv['atual']['docs']), 0) ?></strong>
        <footer><?= $tendencia((string) $tv['atual']['docs'], isset($tv['anterior']) ? (string) $tv['anterior']['docs'] : null) ?></footer>
        <?= Grafico::faisca($serieMes($mensal['vendas']['atual'], 'docs'), 'serie-1') ?>
    </article>
    <article class="kpi-card revelar tom-3">
        <header><span class="kpi-ic"><?= Icone::svg('etiqueta') ?></span><span class="kpi-rotulo">Ticket médio</span></header>
        <strong class="kpi-numero"><?= $contar($tv['atual']['ticket'], $reais($tv['atual']['ticket'])) ?></strong>
        <footer><span class="kpi-nota">por pedido · por nota: <b><?= $reais($tf['atual']['ticket']) ?></b></span></footer>
    </article>
</div>

<?php
// metros -> km (divisao exata no banco) e comparacao com a volta na Terra pela linha do Equador
$km = static fn (?string $mt): ?string => $mt === null ? null : (string) Indicadores::consultar('SELECT CAST(? AS DECIMAL(30,6)) / 1000 AS km', [$mt])[0]['km'];
$kmVendido = $km($tv['atual']['mt']);
$kmFaturado = $km($tf['atual']['mt']);
$voltaTerraKm = '40075';
$pctTerra = $kmVendido !== null ? Indicadores::percentual($kmVendido, $voltaTerraKm) : null;
$pctFat = $pf['percentual'] !== null ? min(100, max(0, (float) $pf['percentual'])) : 0;
?>
<section class="painel-cabo revelar" aria-label="Rede do período">
    <a class="pc-bloco pc-medidor" href="<?= View::e($linkBi('/comercial/faturamento')) ?>">
        <svg class="medidor-corte" viewBox="0 0 120 120" aria-hidden="true">
            <circle class="mc-trilho" cx="60" cy="60" r="52"/>
            <circle class="mc-arco" cx="60" cy="60" r="52" pathLength="100" style="--p:<?= $pctFat ?>"/>
            <circle class="mc-isolacao" cx="60" cy="60" r="42"/>
            <g class="mc-fios">
                <?php
                $fiosMedidor = [[60, 60]];
                foreach ([[6, 12], [12, 24]] as [$qt, $raio]) {
                    for ($q = 0; $q < $qt; $q++) {
                        $ang = 2 * M_PI * $q / $qt + ($qt === 12 ? M_PI / 12 : 0);
                        $fiosMedidor[] = [60 + $raio * cos($ang), 60 + $raio * sin($ang)];
                    }
                }
                foreach ($fiosMedidor as $q => [$fx, $fy]): ?><circle cx="<?= round($fx, 2) ?>" cy="<?= round($fy, 2) ?>" r="5.6" style="--i:<?= $q ?>"/><?php endforeach; ?>
            </g>
        </svg>
        <div>
            <span class="kpi-rotulo">Pedidos já faturados</span>
            <strong class="pc-numero"><?= $pf['percentual'] !== null ? $contar($pf['percentual'], Formato::valor($pf['percentual']) . '%') : '—' ?></strong>
            <small>do valor dos pedidos do período · saldo a faturar <b><?= $reais($pf['saldo']) ?></b></small>
        </div>
    </a>
    <div class="pc-bloco pc-trajeto">
        <span class="kpi-rotulo"><?= Icone::svg('cabo') ?> Cabo vendido</span>
        <strong class="pc-numero"><?= $kmVendido !== null ? $contar($kmVendido, Formato::valor($kmVendido, 3) . ' km', 3) : '—' ?></strong>
        <small><?= $tv['atual']['mt'] !== null ? Formato::valor($tv['atual']['mt'], 0) . ' m' : 'sem itens em metro' ?><?= $tv['atual']['kg'] !== null ? ' · ' . Formato::valor($tv['atual']['kg'], 0) . ' kg em itens por quilo (não somados)' : '' ?><?= $tv['atual']['sem_unidade'] > 0 ? ' · ' . $n($tv['atual']['sem_unidade']) . ' item(ns) sem unidade' : '' ?></small>
        <?php if ($pctTerra !== null): ?>
            <div class="trajeto" style="--p:<?= min(100, (float) $pctTerra) ?>%" aria-hidden="true"><i></i><span class="trajeto-faisca"></span></div>
            <small class="trajeto-legenda"><b><?= Formato::valor($pctTerra) ?>%</b> de uma volta na Terra pela linha do Equador (<?= Formato::valor($voltaTerraKm, 0) ?> km)</small>
        <?php endif; ?>
    </div>
    <div class="pc-bloco">
        <span class="kpi-rotulo"><?= Icone::svg('caixa') ?> Cabo faturado</span>
        <strong class="pc-numero"><?= $kmFaturado !== null ? $contar($kmFaturado, Formato::valor($kmFaturado, 3) . ' km', 3) : '—' ?></strong>
        <small><?= $tf['atual']['mt'] !== null ? Formato::valor($tf['atual']['mt'], 0) . ' m' : 'sem itens em metro' ?><?= $tf['atual']['kg'] !== null ? ' · ' . Formato::valor($tf['atual']['kg'], 0) . ' kg em itens por quilo' : '' ?></small>
        <div class="pc-notas">
            <span class="kpi-rotulo"><?= Icone::svg('nota') ?> Notas fiscais</span>
            <strong><?= $contar((string) $tf['atual']['docs'], $n($tf['atual']['docs']), 0) ?></strong>
            <?= $tendencia((string) $tf['atual']['docs'], isset($tf['anterior']) ? (string) $tf['anterior']['docs'] : null) ?>
        </div>
    </div>
</section>

<?php if (!empty($coberturaNotas['de'])): ?>
    <p class="faixa-info revelar"><?= Icone::svg('info') ?> <span>Notas importadas: faturamento de <b><?= date('d/m/Y', strtotime($coberturaNotas['de'])) ?></b> a <b><?= date('d/m/Y', strtotime($coberturaNotas['ate'])) ?></b>. Fora dessas datas o faturamento aparece zerado porque não há notas importadas.</span></p>
<?php endif; ?>

<section class="cartao revelar">
    <div class="cartao-cabecalho">
        <div><h2>Evolução mensal</h2><p class="sub">Valores por mês em R$, sem IPI. Passe o mouse para ver os números do mês.</p></div>
    </div>
    <?php
    $series = [
        ['rotulo' => 'Vendas', 'classe' => 'serie-1', 'valores' => array_map(static fn ($r) => $r['valor'], $mensal['vendas']['atual'])],
        ['rotulo' => 'Faturamento', 'classe' => 'serie-2', 'valores' => array_map(static fn ($r) => $r['valor'], $mensal['faturamento']['atual'])],
    ];

    if ($anterior) {
        $series[] = ['rotulo' => 'Vendas no ano anterior', 'classe' => 'serie-ant', 'valores' => $alinhar($mensal['vendas']['anterior'], '+1 year'), 'tracejada' => true];
    }

    echo Grafico::linhas($mesesGrafico, $series, 'Vendas e faturamento por mês');
    ?>
</section>

<div class="secao-titulo revelar">
    <div><h2>Onde e para quem</h2><p>Mapa, regiões e principais por <?= $rotuloBase ?>. Clique em um item para filtrar o painel.</p></div>
    <nav class="segmentado" aria-label="Base dos indicadores">
        <?php foreach (Indicadores::BASES as $chaveBase => $rotBase): ?>
            <a href="<?= View::e($linkBi($urlDash, ['base' => $chaveBase])) ?>"<?= $chaveBase === $base ? ' class="ativo" aria-current="true"' : '' ?>><?= $rotBase ?></a>
        <?php endforeach; ?>
    </nav>
</div>

<div class="grade-geo">
    <section class="cartao revelar cartao-mapa">
        <div class="cartao-cabecalho"><div><h2><?= Icone::svg('pin') ?> Mapa por estado</h2>
            <p class="sub">Quanto mais escuro, maior o valor de <?= $rotuloBase ?>.</p></div></div>
        <div class="mapa-centro"><?= Grafico::mapa($estados, static fn (string $uf): string => $linkBi($urlDash, ['uf' => $uf, 'base' => $base]), $rotuloBase) ?></div>
        <?php if ($f['uf'] !== ''): ?><p class="sub">Filtrando <?= View::e($f['uf']) ?>: os rankings mostram os clientes e produtos do estado. <a href="<?= View::e($linkBi($urlDash, ['uf' => '', 'base' => $base])) ?>">Ver todos os estados</a></p><?php endif; ?>
    </section>

    <section class="cartao revelar">
        <h2>Regiões</h2>
        <ul class="lista-barras">
            <?php foreach ($regioes as $reg): ?>
                <li><a href="<?= View::e($linkBi($urlDash, ['regiao' => $reg['chave'], 'base' => $base])) ?>">
                    <span class="lb-nome"><?= View::e($reg['nome']) ?></span>
                    <span class="lb-valor"><?= $reais($reg['valor']) ?></span>
                    <span class="lb-pct"><?= $reg['participacao'] !== null ? Formato::valor($reg['participacao']) . '%' : '—' ?></span>
                    <i class="lb-barra" style="--p:<?= min(100, (float) ($reg['participacao'] ?? 0)) ?>%"></i></a></li>
            <?php endforeach; ?>
            <?php if ($regioes === []): ?><li class="vazio-texto">Sem movimento.</li><?php endif; ?>
        </ul>
        <h2 class="mt">Estados</h2>
        <ul class="lista-barras lista-rolavel">
            <?php foreach ($estados as $est): ?>
                <li><a href="<?= View::e($linkBi($urlDash, ['uf' => $est['chave'], 'base' => $base])) ?>">
                    <span class="lb-nome"><b class="sigla"><?= View::e($est['nome']) ?></b><small><?= $volume($est['mt'], $est['kg']) ?></small></span>
                    <span class="lb-valor"><?= $reais($est['valor']) ?></span>
                    <span class="lb-pct"><?= $est['participacao'] !== null ? Formato::valor($est['participacao']) . '%' : '—' ?></span>
                    <i class="lb-barra" style="--p:<?= min(100, (float) ($est['participacao'] ?? 0)) ?>%"></i></a></li>
            <?php endforeach; ?>
            <?php if ($estados === []): ?><li class="vazio-texto">Sem movimento.</li><?php endif; ?>
        </ul>
    </section>
</div>

<section class="cartao revelar" data-abas>
    <div class="cartao-cabecalho">
        <div><h2><?= Icone::svg('trofeu') ?> Principais por <?= $rotuloBase ?></h2><p class="sub">Os 10 maiores do período, com a participação no total.</p></div>
        <div class="abas-pilula" role="tablist" aria-label="Ranking">
            <?php $dims = ['cliente' => ['Clientes', 'cliente'], 'grupo' => ['Grupos econômicos', 'grupo'], 'produto' => ['Produtos', 'produto'], 'familia' => ['Famílias', 'familia']]; ?>
            <?php foreach ($dims as $dim => [$tituloDim]): ?>
                <button type="button" role="tab" id="aba-<?= $dim ?>" aria-controls="painel-<?= $dim ?>" aria-selected="<?= $dim === 'cliente' ? 'true' : 'false' ?>"><?= $tituloDim ?></button>
            <?php endforeach; ?>
        </div>
    </div>
    <?php foreach ($dims as $dim => [$tituloDim, $filtro]): ?>
        <div class="painel-aba" role="tabpanel" id="painel-<?= $dim ?>" aria-labelledby="aba-<?= $dim ?>">
            <h3 class="so-sem-js"><?= $tituloDim ?></h3>
            <ol class="ranking">
                <?php foreach ($rankings[$dim] as $i => $rk): ?>
                    <?php
                    $alvo = match ($dim) { 'cliente' => explode(' · ', (string) $rk['nome'])[0], 'grupo' => (string) $rk['chave'] === '0' ? 'sem' : (string) $rk['chave'], 'familia' => (string) $rk['chave'] === '0' ? '' : (string) $rk['chave'], default => (string) $rk['chave'] };
                    $partesNome = in_array($dim, ['cliente', 'produto'], true) ? explode(' · ', (string) $rk['nome'], 2) : [null, (string) $rk['nome']];
                    [$codigo, $nomeRk] = count($partesNome) === 2 ? $partesNome : [null, $partesNome[0]];
                    $conteudoNome = ($codigo !== null ? '<span class="codigo">' . View::e($codigo) . '</span>' : '') . '<span class="rk-texto">' . View::e(mb_strimwidth((string) $nomeRk, 0, 60, '…')) . '</span>';
                    ?>
                    <li class="<?= $i < 3 ? 'podio p' . ($i + 1) : '' ?>">
                        <span class="rk-pos"><?= $i + 1 ?></span>
                        <div class="rk-corpo">
                            <?= $alvo !== '' ? '<a class="rk-nome" href="' . View::e($linkBi($urlDash, [$filtro => $alvo, 'base' => $base])) . '" title="' . View::e((string) $rk['nome']) . '">' . $conteudoNome . '</a>' : '<span class="rk-nome">' . $conteudoNome . '</span>' ?>
                            <i class="lb-barra" style="--p:<?= min(100, (float) ($rk['participacao'] ?? 0)) ?>%"></i>
                        </div>
                        <div class="rk-valor"><?= $reais($rk['valor']) ?><small><?= $rk['participacao'] !== null ? Formato::valor($rk['participacao']) . '%' : '' ?></small></div>
                    </li>
                <?php endforeach; ?>
                <?php if ($rankings[$dim] === []): ?><li class="vazio-texto">Sem movimento.</li><?php endif; ?>
            </ol>
        </div>
    <?php endforeach; ?>
</section>

</div>
