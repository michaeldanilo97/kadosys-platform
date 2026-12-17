<?php
/** @var array $f @var array $periodo @var string $acao @var array $ocultos campos fixos (base, dimensao...) */
use Neo\Core\Regioes;
use Neo\Core\View;
use Neo\Models\Familia;

$anoAtual = (int) date('Y');
?>
<form class="filtros filtros-bi" method="get" action="<?= $acao ?>">
    <?php foreach ($ocultos ?? [] as $k => $v): ?><input type="hidden" name="<?= View::e($k) ?>" value="<?= View::e($v) ?>"><?php endforeach; ?>
    <div class="campo"><label for="ano">Ano</label><select id="ano" name="ano">
        <option value="todos"<?= $periodo['ano'] === 'todos' ? ' selected' : '' ?>>Todo o período</option>
        <?php for ($a = $anoAtual; $a >= $anoAtual - 6; $a--): ?><option value="<?= $a ?>"<?= $periodo['ano'] === (string) $a ? ' selected' : '' ?>><?= $a ?></option><?php endfor; ?>
        <?php if ($periodo['ano'] === ''): ?><option value="" selected>Período livre</option><?php endif; ?>
    </select></div>
    <div class="campo"><label for="mes">Mês</label><select id="mes" name="mes"><option value="">Ano inteiro</option>
        <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>"<?= $periodo['mes'] === (string) $m ? ' selected' : '' ?>><?= $meses[$m] ?></option><?php endfor; ?></select></div>
    <div class="campo"><label for="de">ou de</label><input type="date" id="de" name="de" value="<?= $periodo['ano'] === '' ? View::e($f['de']) : '' ?>"></div>
    <div class="campo"><label for="ate">até</label><input type="date" id="ate" name="ate" value="<?= $periodo['ano'] === '' ? View::e($f['ate']) : '' ?>"></div>
    <div class="campo largo"><label for="cliente">Cliente</label><input id="cliente" name="cliente" value="<?= View::e($f['cliente']) ?>" placeholder="Código UNO ou nome"></div>
    <div class="campo"><label for="grupo">Grupo econômico</label><select id="grupo" name="grupo"><option value="">Todos</option><option value="sem"<?= $f['grupo'] === 'sem' ? ' selected' : '' ?>>Sem grupo</option>
        <?php foreach ($grupos as $g): ?><option value="<?= (int) $g['id'] ?>"<?= $f['grupo'] === (string) $g['id'] ? ' selected' : '' ?>><?= View::e($g['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="campo"><label for="regiao">Região</label><select id="regiao" name="regiao"><option value="">Todas</option>
        <?php foreach ([...Regioes::NOMES, 'Sem UF'] as $r): ?><option<?= $f['regiao'] === $r ? ' selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></div>
    <div class="campo" style="min-width:80px"><label for="uf">UF</label><input id="uf" name="uf" value="<?= View::e($f['uf']) ?>" maxlength="2" style="text-transform:uppercase"></div>
    <div class="campo"><label for="produto">Produto</label><input id="produto" name="produto" value="<?= View::e($f['produto']) ?>" placeholder="Código (início)"></div>
    <div class="campo"><label for="familia">Família</label><select id="familia" name="familia"><option value="">Todas</option>
        <?php foreach ($familias as $famOpc): ?><option value="<?= (int) $famOpc['id'] ?>"<?= $f['familia'] === (string) $famOpc['id'] ? ' selected' : '' ?>><?= View::e(Familia::nome($famOpc)) ?></option><?php endforeach; ?></select></div>
    <div class="campo"><label for="vendedor">Vendedor</label><select id="vendedor" name="vendedor"><option value="">Todos</option>
        <?php foreach ($vendedores as $vend): ?><option<?= $f['vendedor'] === $vend ? ' selected' : '' ?>><?= View::e($vend) ?></option><?php endforeach; ?></select></div>
    <button type="submit" class="btn btn-primario">Aplicar</button>
    <a class="btn" href="<?= $acao ?><?= ($ocultos ?? []) !== [] ? '?' . http_build_query($ocultos) : '' ?>">Limpar</a>
</form>
<p class="sub">Período: <strong><?= View::e($periodo['rotulo']) ?></strong><?= $anterior ? ' · comparado com ' . date('d/m/Y', strtotime($anterior['de'])) . ' a ' . date('d/m/Y', strtotime($anterior['ate'])) : '' ?>.
    Valores sem IPI. Vendas pela data de abertura do pedido; faturamento pela data da nota.</p>
<?php foreach (['vendas' => 'situação de pedido', 'faturamento' => 'NOP de nota'] as $b => $oque): ?>
    <?php if (empty($regras[$b]) && in_array($b, $basesUsadas ?? ['vendas', 'faturamento'], true)): ?>
        <div class="alerta alerta-info">Nenhuma <?= $oque ?> está marcada para contar nos indicadores, então <?= $b === 'vendas' ? 'as vendas' : 'o faturamento' ?> aparece<?= $b === 'vendas' ? 'm' : '' ?> zerado<?= $b === 'vendas' ? 's' : '' ?>.
            <?= $usuario->ehGestor() ? '<a href="' . ($config['base_path'] ?? '') . '/comercial/regras">Marque em Regras dos indicadores</a>.' : 'Peça ao gestor para marcar em Regras dos indicadores.' ?></div>
    <?php endif; ?>
<?php endforeach; ?>
