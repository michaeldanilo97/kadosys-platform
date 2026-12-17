<?php
use Neo\Core\Formato;
use Neo\Core\Icone;
use Neo\Core\View;

$base = $config['base_path'] ?? '';
$editar = $usuario->pode('comercial.clientes.editar');
$link = static fn (array $f): string => $base . '/comercial/clientes?' . http_build_query($f);
?>
<div class="kpis">
    <a class="kpi" href="<?= $link([]) ?>"><span>Clientes ativos</span><strong><?= (int) ($resumo['total'] ?? 0) ?></strong></a>
    <a class="kpi<?= ($resumo['provisorios'] ?? 0) > 0 ? ' atencao' : '' ?>" href="<?= $link(['situacao' => 'provisorio']) ?>"><span>Cadastro provisório</span><strong><?= (int) ($resumo['provisorios'] ?? 0) ?></strong><small>faltam CNPJ, grupo ou frete</small></a>
    <a class="kpi<?= ($resumo['sem_grupo'] ?? 0) > 0 ? ' atencao' : '' ?>" href="<?= $link(['grupo' => 'sem']) ?>"><span>Sem grupo econômico</span><strong><?= (int) ($resumo['sem_grupo'] ?? 0) ?></strong></a>
    <a class="kpi<?= ($resumo['sem_frete'] ?? 0) > 0 ? ' atencao' : '' ?>" href="<?= $link(['situacao' => 'sem_frete']) ?>"><span>Sem % de frete</span><strong><?= (int) ($resumo['sem_frete'] ?? 0) ?></strong></a>
</div>

<section class="cartao">
    <div class="cabecalho-acoes">
        <div>
            <h2>Clientes</h2>
            <p class="sub" style="margin:0">O Código UNO é a chave usada para cruzar com os relatórios de venda e de notas.</p>
        </div>
        <?php if ($editar): ?><a class="btn btn-primario" href="<?= $base ?>/comercial/clientes/novo"><?= Icone::svg('mais') ?> Novo cliente</a><?php endif; ?>
    </div>

    <form class="filtros" method="get" action="<?= $base ?>/comercial/clientes">
        <div class="campo largo"><label for="q">Buscar</label><input id="q" name="q" value="<?= View::e($filtros['q']) ?>" placeholder="Código, razão social, fantasia, cidade ou CNPJ"></div>
        <div class="campo"><label for="grupo">Grupo</label>
            <select id="grupo" name="grupo">
                <option value="">Todos</option>
                <option value="sem"<?= $filtros['grupo'] === 'sem' ? ' selected' : '' ?>>Sem grupo</option>
                <?php foreach ($grupos as $g): ?><option value="<?= (int) $g['id'] ?>"<?= $filtros['grupo'] === (string) $g['id'] ? ' selected' : '' ?>><?= View::e($g['nome']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="campo"><label for="uf">UF</label>
            <select id="uf" name="uf"><option value="">Todas</option><?php foreach (Formato::UFS as $uf): ?><option<?= $filtros['uf'] === $uf ? ' selected' : '' ?>><?= $uf ?></option><?php endforeach; ?></select>
        </div>
        <div class="campo"><label for="situacao">Situação</label>
            <select id="situacao" name="situacao">
                <?php foreach (['' => 'Todas', 'provisorio' => 'Cadastro provisório', 'completo' => 'Cadastro completo', 'sem_frete' => 'Sem % de frete', 'inativo' => 'Inativos'] as $v => $r): ?>
                    <option value="<?= $v ?>"<?= $filtros['situacao'] === $v ? ' selected' : '' ?>><?= $r ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn">Filtrar</button>
    </form>

    <?php if ($resultado['itens'] === []): ?>
        <p class="vazio-texto">Nenhum cliente encontrado.<?= $editar && $resultado['total'] === 0 && implode('', $filtros) === '' ? ' Cadastre o primeiro ou aguarde a importação dos relatórios (Fase 3), que cria os clientes como provisórios.' : '' ?></p>
    <?php else: ?>
        <div class="tabela-wrap">
            <table class="tabela">
                <thead><tr><th>Código UNO</th><th>Cliente</th><th>Grupo</th><th>Cidade / UF</th><th>Frete</th><th>Cadastro</th></tr></thead>
                <tbody>
                <?php foreach ($resultado['itens'] as $c): ?>
                    <tr>
                        <td class="texto-mono"><?= View::e($c['codigo_uno']) ?></td>
                        <td><a href="<?= $base ?>/comercial/clientes/<?= (int) $c['id'] ?>"><?= View::e($c['razao_social']) ?></a>
                            <small><?= View::e($c['nome_fantasia'] ?? '') ?><?= $c['cnpj'] ? ' · ' . View::e(Formato::cnpj($c['cnpj'])) : '' ?></small></td>
                        <td><?= $c['grupo_nome'] ? View::e($c['grupo_nome']) : '<span class="etiqueta etiqueta-cobre">Sem grupo</span>' ?></td>
                        <td><?= View::e(trim(($c['cidade'] ?? '') . ' / ' . ($c['uf'] ?? ''), ' /')) ?: '—' ?></td>
                        <td><?= $c['percentual_frete'] !== null ? View::e(Formato::numero($c['percentual_frete'])) . '%' : '—' ?></td>
                        <td>
                            <span class="etiqueta <?= $c['cadastro_status'] === 'completo' ? 'etiqueta-ok' : 'etiqueta-cobre' ?>"><?= $c['cadastro_status'] === 'completo' ? 'Completo' : 'Provisório' ?></span>
                            <?php if (!$c['ativo']): ?><span class="etiqueta etiqueta-off">Inativo</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php $total = $resultado['total']; $urlBase = $base . '/comercial/clientes'; require __DIR__ . '/../partes/paginacao.php'; ?>
</section>
