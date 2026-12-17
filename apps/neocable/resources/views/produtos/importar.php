<?php
use Neo\Core\Formato;
use Neo\Core\Icone;
use Neo\Core\View;

$base = $config['base_path'] ?? '';
$abaAtiva = 'importar';
?>
<?php require __DIR__ . '/../partes/abas-produtos.php'; ?>

<section class="cartao">
    <h2>Importar cadastro de produtos</h2>
    <p class="sub">Envie a planilha da tabela de produtos (aba "TABELA DE PREÇOS"). Nada é gravado antes da prévia e da sua confirmação.</p>
    <ul class="lista-check" style="margin-bottom:1.2rem">
        <li>Lê Código UNO, descrição técnica, unidade (MT/KG), agrupamento (TABELA PRECO), SECAO, SUBGRUPO e SUBGRUPO 02.</li>
        <li>Família = Subgrupo 02; no subgrupo NU, Subgrupo 02 + Seção (NU CA, NU CAA...).</li>
        <li>Os <strong>preços</strong> não são gravados aqui: use <a href="<?= $base ?>/comercial/tabelas">Tabelas de preços</a> (por competência).</li>
        <li>Código repetido com dados diferentes não é gravado e aparece na prévia para conferência.</li>
        <li>Produto já cadastrado com dados diferentes só é atualizado se você marcar na prévia.</li>
        <li>Nenhum produto é excluído ou desativado pela importação.</li>
    </ul>
    <form class="form-inline" method="post" action="<?= $base ?>/comercial/produtos/importar" enctype="multipart/form-data">
        <?= $csrf ?>
        <div class="campo"><label for="arquivo">Arquivo (.xlsx ou .csv, até 20 MB)</label><input id="arquivo" name="arquivo" type="file" accept=".xlsx,.csv" required></div>
        <button type="submit" class="btn btn-primario"><?= Icone::svg('upload') ?> Analisar arquivo</button>
    </form>
</section>

<section class="cartao">
    <h2>Importações anteriores</h2>
    <?php if ($historico === []): ?>
        <p class="vazio-texto">Nenhuma importação de cadastro ainda.</p>
    <?php else: ?>
        <div class="tabela-wrap">
            <table class="tabela">
                <thead><tr><th>Quando</th><th>Arquivo</th><th>Linhas</th><th>Novos</th><th>Atualizados</th><th>Sem alteração</th><th>Conflitos</th><th>Recusadas</th><th>Quem</th></tr></thead>
                <tbody>
                <?php foreach ($historico as $i): ?>
                    <?php $r = json_decode((string) $i['resumo'], true) ?: []; ?>
                    <tr>
                        <td><?= View::e(Formato::dataHora($i['concluida_em'] ?? $i['created_at'])) ?></td>
                        <td><?= View::e($i['arquivo_nome']) ?><small class="texto-mono"><?= View::e(substr($i['arquivo_hash'], 0, 12)) ?>…</small></td>
                        <td><?= (int) $i['linhas_analisadas'] ?></td>
                        <td><?= (int) $i['novos'] ?></td>
                        <td><?= (int) $i['atualizados'] ?><?php if (!empty($r['alterados_nao_aplicados'])): ?><small><?= count($r['alterados_nao_aplicados']) ?> não aplicados</small><?php endif; ?></td>
                        <td><?= (int) $i['duplicados_ignorados'] ?></td>
                        <td><?= (int) $i['com_pendencia'] ?><?php if (!empty($r['conflitos'])): ?><small class="texto-mono"><?= View::e(implode(', ', array_column($r['conflitos'], 'codigo'))) ?></small><?php endif; ?></td>
                        <td><?= (int) $i['erros'] ?></td>
                        <td><?= View::e($i['usuario_nome'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
