<?php
use Neo\Core\Formato;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Importacao;

$base = $config['base_path'] ?? '';
?>
<section class="cartao">
    <h2>Importar relatório do UNO</h2>
    <p class="sub">Escolha o tipo e envie o arquivo (.csv ou .xlsx). O sistema valida, mostra a prévia e só grava depois da sua confirmação.</p>
    <form method="post" action="<?= $base ?>/comercial/importacao" enctype="multipart/form-data">
        <?= $csrf ?>
        <div class="tipo-relatorio">
            <label><input type="radio" name="tipo" value="vendas" required> <span><strong>Relatório de Venda</strong><small>Pedidos emitidos (Cod Pedido, itens, situação, ICMS).</small></span></label>
            <label><input type="radio" name="tipo" value="notas" required> <span><strong>Relatório de Notas</strong><small>Notas fiscais faturadas (Nota Fiscal, NOP, itens).</small></span></label>
        </div>
        <div class="form-inline">
            <div class="campo"><label for="arquivo">Arquivo (até 30 MB)</label><input id="arquivo" name="arquivo" type="file" accept=".csv,.xlsx" required></div>
            <button type="submit" class="btn btn-primario"><?= Icone::svg('upload') ?> Analisar arquivo</button>
        </div>
    </form>
    <ul class="lista-check" style="margin-top:1.2rem">
        <li>Reenviar o mesmo arquivo não duplica nada: pedidos e notas iguais aos gravados são ignorados.</li>
        <li>Pedido ou nota que voltou diferente aparece na prévia campo a campo e só é atualizado se você marcar (com histórico); senão vira pendência.</li>
        <li>Cliente que não existe é criado como provisório (sem grupo, CNPJ ou frete) e gera pendência. Produto que não existe gera pendência.</li>
        <li>ICMS identificado pela regra exata (0, 4, 7, 12 ou 18%); sem correspondência exata = pendência, sem aproximação.</li>
        <li>Não são gravados: Revenda, nome e e-mail do contato do comprador.</li>
    </ul>
    <p class="sub" style="margin:1rem 0 0">Tabelas de preços: em <a href="<?= $base ?>/comercial/tabelas">Tabelas de preços</a>.
        <?php if ($usuario->ehGestor()): ?> Situações de pedido e NOPs que contam nos indicadores: <a href="<?= $base ?>/comercial/regras">configurar</a>.<?php endif; ?></p>
</section>

<section class="cartao">
    <div class="cabecalho-acoes"><h2 style="margin:0">Importações recentes</h2>
        <?php if ($usuario->pode('comercial.importacoes.ver')): ?><a class="btn" href="<?= $base ?>/comercial/importacoes">Ver histórico completo</a><?php endif; ?></div>
    <?php if ($recentes === []): ?>
        <p class="vazio-texto">Nenhuma importação ainda.</p>
    <?php else: ?>
        <?php $lista = $recentes; require __DIR__ . '/lista.php'; ?>
    <?php endif; ?>
</section>
