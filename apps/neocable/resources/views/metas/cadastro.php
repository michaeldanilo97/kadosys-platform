<?php
use Neo\Controllers\MetaController;
use Neo\Core\Formato;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Indicadores;
use Neo\Models\Meta;

$b = $config['base_path'] ?? '';
$url = static fn (array $mudar) => $b . '/comercial/metas/cadastro?' . http_build_query(array_merge(['mes' => $competencia, 'base' => $base, 'tipo' => $tipo], $mudar));
// valor do banco (1234.50) ou o digitado que voltou com erro ("1.234,50")
$mostrar = static fn ($v) => $v === null || $v === '' ? '' : (preg_match('/^\d+(\.\d+)?$/', (string) $v) ? Formato::valor((string) $v) : (string) $v);
?>
<section class="cartao">
    <div class="cartao-cabecalho">
        <div>
            <h2>Cadastrar metas · <?= View::e(MetaController::mesTexto($competencia)) ?></h2>
            <p class="sub">Valor em R$ para o mês. Deixe em branco para ficar sem meta. As listas por grupo e por família são independentes.</p>
        </div>
        <a class="btn" href="<?= View::e($b . '/comercial/metas?' . http_build_query(['mes' => $competencia, 'base' => $base])) ?>">Ver acompanhamento</a>
    </div>
    <form class="filtros" method="get" action="<?= $b ?>/comercial/metas/cadastro">
        <div class="campo"><label for="mes">Mês</label><input type="month" id="mes" name="mes" value="<?= View::e($competencia) ?>" required data-enviar-ao-mudar></div>
        <input type="hidden" name="base" value="<?= View::e($base) ?>"><input type="hidden" name="tipo" value="<?= View::e($tipo) ?>">
        <nav class="segmentado" aria-label="Base">
            <?php foreach (Indicadores::BASES as $chave => $rot): ?>
                <a href="<?= View::e($url(['base' => $chave])) ?>"<?= $chave === $base ? ' class="ativo" aria-current="true"' : '' ?>><?= View::e($rot) ?></a>
            <?php endforeach; ?>
        </nav>
        <nav class="segmentado" aria-label="Meta por">
            <?php foreach (Meta::TIPOS as $chave => $rot): ?>
                <a href="<?= View::e($url(['tipo' => $chave])) ?>"<?= $chave === $tipo ? ' class="ativo" aria-current="true"' : '' ?>><?= View::e($rot) ?></a>
            <?php endforeach; ?>
        </nav>
        <noscript><button class="btn" type="submit">Ver</button></noscript>
    </form>
</section>

<section class="cartao">
    <?php if ($alvos === []): ?>
        <p class="vazio-texto"><?= $tipo === 'grupo' ? 'Nenhum grupo econômico ativo cadastrado.' : 'Nenhuma família de cabos cadastrada.' ?></p>
    <?php else: ?>
        <div class="metas-ferramentas">
            <label class="busca-campo"><?= Icone::svg('busca') ?><span class="sr-only">Filtrar</span><input type="search" placeholder="Filtrar <?= $tipo === 'grupo' ? 'grupos' : 'famílias' ?>" data-filtrar-linhas="#metas-form tbody tr"></label>
            <form method="post" action="<?= $b ?>/comercial/metas/copiar" class="form-inline">
                <?= $csrf ?>
                <input type="hidden" name="mes" value="<?= View::e($competencia) ?>"><input type="hidden" name="base" value="<?= View::e($base) ?>"><input type="hidden" name="tipo" value="<?= View::e($tipo) ?>">
                <div class="campo"><label for="de">Copiar metas de</label><input type="month" id="de" name="de" value="<?= View::e($anterior) ?>" required></div>
                <button class="btn" type="submit"><?= Icone::svg('copiar') ?> Copiar</button>
            </form>
        </div>
        <form method="post" action="<?= $b ?>/comercial/metas/cadastro" id="metas-form">
            <?= $csrf ?>
            <input type="hidden" name="mes" value="<?= View::e($competencia) ?>"><input type="hidden" name="base" value="<?= View::e($base) ?>"><input type="hidden" name="tipo" value="<?= View::e($tipo) ?>">
            <div class="tabela-wrap">
                <table class="tabela metas-form-tabela">
                    <thead><tr><th><?= View::e(Meta::TIPOS[$tipo]) ?></th><th class="num">Meta de <?= $base === 'faturamento' ? 'faturamento' : 'vendas' ?> (R$)</th></tr></thead>
                    <tbody>
                    <?php foreach ($alvos as $id => $nome): ?>
                        <tr>
                            <td><label for="meta-<?= $id ?>"><?= View::e($nome) ?></label></td>
                            <td class="num"><input id="meta-<?= $id ?>" name="meta[<?= $id ?>]" inputmode="decimal" autocomplete="off" placeholder="sem meta" value="<?= View::e($mostrar($valores[$id] ?? null)) ?>" data-meta-valor></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><th>Total do mês</th><th class="num" data-meta-total>—</th></tr></tfoot>
                </table>
            </div>
            <div class="barra-salvar"><span class="sub">Formato: 1.250.000,00</span><button class="btn btn-primario" type="submit"><?= Icone::svg('check') ?> Salvar metas</button></div>
        </form>
    <?php endif; ?>
</section>
