<?php
use Neo\Core\Formato;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\TabelaPreco;

$base = $config['base_path'] ?? '';
$atualId = $tabelas[0]['id'] ?? null;
?>
<?php if ($usuario->pode('comercial.tabelas.importar')): ?>
    <section class="cartao">
        <h2>Importar tabela de preços</h2>
        <p class="sub">Planilha da tabela (aba "TABELA DE PREÇOS"), com Código UNO, Unidade e as colunas 18%, 12%, 7%, 4% e EXP. Cada importação vira uma versão preservada: as anteriores nunca são alteradas.</p>
        <form method="post" action="<?= $base ?>/comercial/tabelas/importar" enctype="multipart/form-data">
            <?= $csrf ?>
            <div class="form-inline">
                <div class="campo" style="max-width:220px"><label for="competencia">Competência (mês da tabela)</label><input id="competencia" name="competencia" type="month" value="<?= View::e($competenciaSugerida) ?>" required></div>
                <div class="campo"><label for="arquivo">Arquivo (.xlsx ou .csv, até 20 MB)</label><input id="arquivo" name="arquivo" type="file" accept=".xlsx,.csv" required></div>
            </div>
            <div class="form-inline" style="margin-top:0.8rem">
                <div class="campo"><label for="observacao">Observação (opcional)</label><input id="observacao" name="observacao" maxlength="255" placeholder="Ex.: reajuste de cobre"></div>
                <button type="submit" class="btn btn-primario"><?= Icone::svg('upload') ?> Analisar arquivo</button>
            </div>
        </form>
        <ul class="lista-check" style="margin-top:1.2rem">
            <li>Preço 0 ou vazio = sem preço naquela coluna (não é gravado).</li>
            <li>O preço é gravado exatamente como está na planilha, sem arredondar.</li>
            <li>Qual versão vale para cada pedido/nota (vigência) será definido antes da Fase 4: o histórico nunca é recalculado com a tabela atual.</li>
        </ul>
    </section>
<?php endif; ?>

<section class="cartao">
    <div class="cabecalho-acoes">
        <div><h2>Versões importadas</h2><p class="sub" style="margin:0">Da mais recente para a mais antiga (competência e data de importação).</p></div>
        <?php if (count($tabelas) >= 2): ?><a class="btn" href="<?= $base ?>/comercial/tabelas/comparar">Comparar atual x anterior</a><?php endif; ?>
    </div>
    <?php if ($tabelas === []): ?>
        <p class="vazio-texto">Nenhuma tabela importada ainda.</p>
    <?php else: ?>
        <div class="tabela-wrap"><table class="tabela">
            <thead><tr><th>Competência</th><th>Versão</th><th>Importada em</th><th>Arquivo</th><th class="num">Produtos</th><th class="num">Preços</th><th>Quem</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($tabelas as $t): ?>
                <tr>
                    <td><a href="<?= $base ?>/comercial/tabelas/<?= (int) $t['id'] ?>"><strong><?= View::e(TabelaPreco::competenciaTexto($t['competencia'])) ?></strong></a>
                        <?php if ($t['id'] === $atualId): ?> <span class="etiqueta etiqueta-ok">Atual</span><?php endif; ?>
                        <?php if ($t['observacao']): ?><small><?= View::e($t['observacao']) ?></small><?php endif; ?></td>
                    <td><?= (int) $t['versao'] ?> de <?= (int) $t['versoes_competencia'] ?></td>
                    <td><?= View::e(Formato::dataHora($t['concluida_em'] ?? $t['created_at'])) ?></td>
                    <td><?= View::e($t['arquivo_nome'] ?? '—') ?></td>
                    <td class="num"><?= number_format((int) $t['produtos'], 0, ',', '.') ?></td>
                    <td class="num"><?= number_format((int) $t['precos'], 0, ',', '.') ?></td>
                    <td><?= View::e($t['usuario_nome'] ?? '—') ?></td>
                    <td><a class="btn btn-pequeno" href="<?= $base ?>/comercial/tabelas/<?= (int) $t['id'] ?>">Ver</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>
