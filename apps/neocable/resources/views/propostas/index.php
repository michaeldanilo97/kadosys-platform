<?php
/** @var array $lista @var string $q @var int $pagina @var ?array $vigente */
use Neo\Core\Formato;
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Proposta;
use Neo\Models\TabelaPreco;

$base = $config['base_path'] ?? '';
$paginas = max(1, (int) ceil($lista['total'] / 30));
?>
<section class="cartao">
    <div class="cabecalho-acoes">
        <div><h2>Propostas</h2>
            <p class="sub" style="margin:0"><?= $usuario->ehGestor() ? 'Todas as propostas da equipe.' : 'As propostas que você montou.' ?>
                Tabela vigente: <b><?= $vigente ? View::e(TabelaPreco::competenciaTexto($vigente['competencia'])) : 'nenhuma importada' ?></b>.</p></div>
        <a class="btn btn-primario" href="<?= $base ?>/comercial/propostas/nova"><?= Icone::svg('mais') ?> Nova proposta</a>
    </div>
    <form class="filtros" method="get">
        <div class="campo largo"><label for="q">Pesquisar</label><input id="q" name="q" value="<?= View::e($q) ?>" placeholder="Número, cliente ou código de produto"></div>
        <button class="btn" type="submit">Pesquisar</button>
        <?php if ($q !== ''): ?><a class="btn btn-texto" href="<?= $base ?>/comercial/propostas">Limpar</a><?php endif; ?>
    </form>
    <div class="tabela-wrap"><table class="tabela">
        <thead><tr><th>Nº</th><th>Cliente</th><th class="num">Linhas</th><th class="num">Total</th><th>ICMS</th><th>Tabela</th><th>Validade</th><?= $usuario->ehGestor() ? '<th>Criada por</th>' : '' ?><th>Atualizada</th></tr></thead>
        <tbody>
        <?php foreach ($lista['itens'] as $pr): ?>
            <tr>
                <td><a href="<?= $base ?>/comercial/propostas/<?= (int) $pr['id'] ?>"><b><?= Proposta::numero((int) $pr['id']) ?></b></a></td>
                <td><?= View::e($pr['cliente_nome']) ?><?= $pr['cliente_codigo'] !== null ? '<small>Código ' . View::e($pr['cliente_codigo']) . '</small>' : '<small>Fora do cadastro</small>' ?></td>
                <td class="num"><?= (int) $pr['linhas'] ?></td>
                <td class="num">R$ <?= Formato::valor($pr['total']) ?></td>
                <td><?= View::e(TabelaPreco::COLUNAS[$pr['coluna_icms']] ?? $pr['coluna_icms']) ?></td>
                <td><?= View::e(TabelaPreco::competenciaTexto($pr['tabela_competencia'])) ?></td>
                <td><?= $pr['validade'] ? date('d/m/Y', strtotime($pr['validade'])) : '—' ?><?= $pr['validade'] && $pr['validade'] < date('Y-m-d') ? '<small class="pct-abaixo">vencida</small>' : '' ?></td>
                <?= $usuario->ehGestor() ? '<td>' . View::e((string) $pr['usuario_nome']) . '</td>' : '' ?>
                <td><?= Formato::dataHora($pr['updated_at']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($lista['itens'] === []): ?><tr><td colspan="9" class="vazio-texto"><?= $q !== '' ? 'Nenhuma proposta encontrada.' : 'Nenhuma proposta ainda. Clique em "Nova proposta" ou pesquise um código no topo.' ?></td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <?php if ($paginas > 1): ?>
        <div class="paginacao">
            <?php if ($pagina > 1): ?><a class="btn btn-pequeno" href="?<?= http_build_query(['q' => $q, 'pagina' => $pagina - 1]) ?>">Anterior</a><?php endif; ?>
            <span>Página <?= $pagina ?> de <?= $paginas ?> · <?= $lista['total'] ?> propostas</span>
            <?php if ($pagina < $paginas): ?><a class="btn btn-pequeno" href="?<?= http_build_query(['q' => $q, 'pagina' => $pagina + 1]) ?>">Próxima</a><?php endif; ?>
        </div>
    <?php endif; ?>
</section>
