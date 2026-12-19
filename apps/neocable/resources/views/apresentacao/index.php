<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Familia;

$b = $config['base_path'] ?? '';
$v = $valores;
$marcadas = (array) ($v['secoes'] ?? []);
$hojeD = new DateTimeImmutable($hoje);
$tri = (int) ceil((int) $hojeD->format('n') / 3);
$presets = [
    'Este mês' => [$hojeD->format('Y-m-01'), $hoje],
    'Mês passado' => [$hojeD->modify('first day of last month')->format('Y-m-d'), $hojeD->modify('last day of last month')->format('Y-m-d')],
    'Trimestre atual' => [$hojeD->format('Y') . '-' . sprintf('%02d', $tri * 3 - 2) . '-01', $hoje],
    'Este ano' => [$hojeD->format('Y-01-01'), $hoje],
    'Ano passado' => [($hojeD->format('Y') - 1) . '-01-01', ($hojeD->format('Y') - 1) . '-12-31'],
    'Últimos 12 meses' => [$hojeD->modify('-12 months +1 day')->format('Y-m-d'), $hoje],
];
?>
<section class="apres-hero">
    <div class="apres-hero-texto">
        <span class="apres-selo"><?= Icone::svg('apresentacao') ?> PowerPoint · 16:9</span>
        <h2>Apresentação para a diretoria</h2>
        <p>Escolha o período e os assuntos. O sistema monta um <strong>.pptx</strong> com capa, pauta, gráficos editáveis e os números exatos, do mesmo jeito que aparecem nas telas.</p>
    </div>
    <div class="apres-miniaturas" aria-hidden="true">
        <div class="apres-mini apres-mini-capa"><i></i><b></b><span></span></div>
        <div class="apres-mini"><em></em><u><s style="height:55%"></s><s style="height:80%"></s><s style="height:40%"></s><s style="height:95%"></s><s style="height:70%"></s></u></div>
        <div class="apres-mini"><em></em><p><s style="width:92%"></s><s style="width:70%"></s><s style="width:55%"></s><s style="width:38%"></s></p></div>
    </div>
</section>

<form method="post" action="<?= $b ?>/comercial/apresentacao" class="apres-form" data-apresentacao>
    <?= $csrf ?>
    <div class="apres-colunas">
        <div class="apres-principal">
            <section class="cartao">
                <h3 class="apres-titulo"><span>1</span> Período</h3>
                <div class="apres-presets" role="group" aria-label="Períodos prontos">
                    <?php foreach ($presets as $rot => [$pde, $pate]): ?>
                        <button type="button" class="apres-preset<?= $v['de'] === $pde && $v['ate'] === $pate ? ' ativo' : '' ?>" data-periodo="<?= $pde ?>|<?= $pate ?>"><?= $rot ?></button>
                    <?php endforeach; ?>
                </div>
                <div class="apres-linha">
                    <div class="campo"><label for="de">De</label><input type="date" id="de" name="de" value="<?= View::e($v['de']) ?>" required></div>
                    <div class="campo"><label for="ate">Até</label><input type="date" id="ate" name="ate" value="<?= View::e($v['ate']) ?>" max="<?= $hoje ?>" required></div>
                </div>
                <small class="sub">Cada número é comparado com o mesmo período do ano anterior.</small>
            </section>

            <section class="cartao">
                <div class="apres-cab">
                    <h3 class="apres-titulo"><span>2</span> Assuntos</h3>
                    <div><button type="button" class="link-botao" data-marcar="todos">Marcar todos</button> · <button type="button" class="link-botao" data-marcar="nenhum">Limpar</button></div>
                </div>
                <div class="apres-secoes">
                    <?php foreach ($secoes as $chave => [$titulo, $descricao, $icone]): ?>
                        <label class="apres-secao">
                            <input type="checkbox" name="secoes[]" value="<?= $chave ?>"<?= in_array($chave, $marcadas, true) ? ' checked' : '' ?>>
                            <span class="apres-secao-icone"><?= Icone::svg($icone) ?></span>
                            <span class="apres-secao-texto"><strong><?= View::e($titulo) ?></strong><small><?= View::e($descricao) ?></small></span>
                            <span class="apres-check" aria-hidden="true"></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="cartao">
                <h3 class="apres-titulo"><span>3</span> Ajustes e filtros</h3>
                <div class="apres-linha">
                    <div class="campo"><label for="base">Base dos rankings</label><select id="base" name="base">
                        <?php foreach ($bases as $k => $r): ?><option value="<?= $k ?>"<?= $v['base'] === $k ? ' selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></div>
                    <div class="campo"><label for="top">Tamanho dos rankings</label><select id="top" name="top">
                        <?php foreach (\Neo\Models\Apresentacao::TOPS as $t): ?><option value="<?= $t ?>"<?= (string) $v['top'] === (string) $t ? ' selected' : '' ?>>Top <?= $t ?></option><?php endforeach; ?></select></div>
                </div>
                <div class="apres-linha">
                    <div class="campo"><label for="uf">Estado</label><select id="uf" name="uf"><option value="">Todos</option>
                        <?php foreach ($ufs as $uf): ?><option<?= $v['uf'] === $uf ? ' selected' : '' ?>><?= $uf ?></option><?php endforeach; ?></select></div>
                    <div class="campo"><label for="grupo">Grupo econômico</label><select id="grupo" name="grupo"><option value="">Todos</option>
                        <?php foreach ($grupos as $g): ?><option value="<?= (int) $g['id'] ?>"<?= (string) $v['grupo'] === (string) $g['id'] ? ' selected' : '' ?>><?= View::e($g['nome']) ?></option><?php endforeach; ?></select></div>
                    <div class="campo"><label for="familia">Família</label><select id="familia" name="familia"><option value="">Todas</option>
                        <?php foreach ($familias as $fam): ?><option value="<?= (int) $fam['id'] ?>"<?= (string) $v['familia'] === (string) $fam['id'] ? ' selected' : '' ?>><?= View::e(Familia::nome($fam)) ?></option><?php endforeach; ?></select></div>
                </div>
            </section>
        </div>

        <aside class="apres-lado">
            <section class="cartao apres-capa">
                <h3 class="apres-titulo"><span>4</span> Capa</h3>
                <div class="campo"><label for="titulo">Título</label><input id="titulo" name="titulo" maxlength="80" value="<?= View::e($v['titulo']) ?>" required></div>
                <div class="campo"><label for="publico">Para quem</label><input id="publico" name="publico" maxlength="40" value="<?= View::e($v['publico']) ?>" placeholder="Diretoria"></div>

                <div class="apres-previa" aria-live="polite">
                    <div class="apres-previa-slide">
                        <small data-previa-publico><?= View::e(mb_strtoupper($v['publico'] ?: 'Executiva')) ?></small>
                        <strong data-previa-titulo><?= View::e($v['titulo']) ?></strong>
                        <i></i>
                        <span data-previa-periodo></span>
                    </div>
                    <p><b data-previa-slides>0</b> slides: capa, pauta, <span data-previa-assuntos>0</span> assunto(s) e encerramento.</p>
                </div>

                <button type="submit" class="btn btn-primario apres-gerar" data-gerar><?= Icone::svg('apresentacao') ?> <span>Gerar apresentação</span></button>
                <small class="sub">O arquivo é baixado direto. Abre no PowerPoint, Keynote e Google Apresentações; os gráficos continuam editáveis.</small>
            </section>
        </aside>
    </div>
</form>
