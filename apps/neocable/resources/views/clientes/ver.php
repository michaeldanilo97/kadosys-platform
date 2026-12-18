<?php
use Neo\Core\Formato;
use Neo\Core\View;

$base = $config['base_path'] ?? '';
$editar = $usuario->pode('comercial.clientes.editar');
$c = $cliente;
$falta = static fn (?string $valor, string $texto = 'Não informado'): string => $valor !== null && $valor !== ''
    ? '<dd>' . View::e($valor) . '</dd>' : '<dd class="falta">' . $texto . '</dd>';
$rotulos = [
    'codigo_uno' => 'Código UNO', 'cnpj' => 'CNPJ', 'razao_social' => 'Razão social', 'nome_fantasia' => 'Nome fantasia',
    'grupo_economico_id' => 'Grupo econômico', 'cep' => 'CEP', 'logradouro' => 'Logradouro', 'numero' => 'Número',
    'complemento' => 'Complemento', 'bairro' => 'Bairro', 'cidade' => 'Cidade', 'uf' => 'Estado', 'percentual_frete' => '% de frete',
    'aliquota_contingencia' => 'ICMS do cliente', 'ativo' => 'Situação',
];
$formatarValor = static function (string $campo, ?string $valor) use ($grupos): string {
    if ($valor === null) {
        return '—';
    }

    return match ($campo) {
        'grupo_economico_id' => $grupos[(int) $valor] ?? ('#' . $valor),
        'percentual_frete', 'aliquota_contingencia' => Formato::numero($valor) . '%',
        'cnpj' => Formato::cnpj($valor),
        'ativo' => $valor === '1' ? 'Ativo' : 'Inativo',
        default => $valor,
    };
};
?>
<p><a href="<?= $base ?>/comercial/clientes">‹ Clientes</a></p>

<section class="cartao">
    <div class="cabecalho-acoes">
        <div>
            <h2><?= View::e($c['razao_social']) ?></h2>
            <p class="sub" style="margin:0">Código UNO <strong class="texto-mono"><?= View::e($c['codigo_uno']) ?></strong> ·
                <span class="etiqueta <?= $c['cadastro_status'] === 'completo' ? 'etiqueta-ok' : 'etiqueta-cobre' ?>"><?= $c['cadastro_status'] === 'completo' ? 'Cadastro completo' : 'Cadastro provisório' ?></span>
                <?php if (!$c['ativo']): ?><span class="etiqueta etiqueta-off">Inativo</span><?php endif; ?></p>
        </div>
        <div class="linha-acoes">
            <?php if ($usuario->pode('comercial.vendas')): ?><a class="btn" href="<?= $base ?>/comercial/clientes/<?= (int) $c['id'] ?>/consumo">Análise de consumo</a><?php endif; ?>
            <?php if ($editar): ?><a class="btn btn-primario" href="<?= $base ?>/comercial/clientes/<?= (int) $c['id'] ?>/editar">Editar</a><?php endif; ?>
        </div>
    </div>

    <dl class="dados">
        <div><dt>CNPJ</dt><?= $falta($c['cnpj'] ? Formato::cnpj($c['cnpj']) : null) ?></div>
        <div><dt>Nome fantasia</dt><dd><?= View::e($c['nome_fantasia'] ?? '—') ?></dd></div>
        <div><dt>Grupo econômico</dt><?= $c['grupo_nome'] ? '<dd><a href="' . $base . '/comercial/grupos/' . (int) $c['grupo_economico_id'] . '">' . View::e($c['grupo_nome']) . '</a></dd>' : '<dd class="falta">Sem grupo</dd>' ?></div>
        <?php $endereco = trim(implode(', ', array_filter([$c['logradouro'] ?? null, $c['numero'] ?? null, $c['complemento'] ?? null, $c['bairro'] ?? null], static fn ($x) => $x !== null && $x !== ''))); ?>
        <div><dt>Endereço</dt><dd><?= $endereco !== '' ? View::e($endereco) : '—' ?><?= !empty($c['cep']) ? '<small>CEP ' . View::e(substr($c['cep'], 0, 5) . '-' . substr($c['cep'], 5)) . '</small>' : '' ?></dd></div>
        <div><dt>Cidade / UF</dt><dd><?= View::e(trim(($c['cidade'] ?? '') . ' / ' . ($c['uf'] ?? ''), ' /')) ?: '—' ?></dd></div>
        <div><dt>% de frete</dt><?= $falta($c['percentual_frete'] !== null ? Formato::numero($c['percentual_frete']) . '%' : null) ?></div>
        <div><dt>ICMS do cliente</dt><dd><?= $c['aliquota_contingencia'] !== null ? View::e(Formato::numero($c['aliquota_contingencia'])) . '%' : 'Não configurado' ?></dd></div>
    </dl>

    <?php if ($c['cadastro_status'] === 'provisorio'): ?>
        <div class="alerta alerta-info" style="margin:1.2rem 0 0">
            Para completar o cadastro:
            <ul class="lista-check">
                <li class="<?= $c['cnpj'] ? '' : 'falta' ?>">CNPJ</li>
                <li class="<?= $c['grupo_economico_id'] ? '' : 'falta' ?>">Grupo econômico</li>
                <li class="<?= $c['percentual_frete'] !== null ? '' : 'falta' ?>">Percentual de frete</li>
            </ul>
        </div>
    <?php endif; ?>
</section>

<div class="duas-colunas" style="margin-top:1.25rem">
    <section class="cartao">
        <h2>Histórico de grupo</h2>
        <p class="sub">Período em que o cliente ficou em cada grupo.</p>
        <table class="tabela">
            <thead><tr><th>Grupo</th><th>De</th><th>Até</th></tr></thead>
            <tbody>
            <?php foreach ($historicoGrupo as $h): ?>
                <tr><td><?= View::e($h['grupo_nome'] ?? 'Sem grupo') ?><small><?= View::e($h['usuario_nome'] ?? '') ?></small></td>
                    <td><?= View::e(Formato::dataHora($h['vigente_desde'])) ?></td><td><?= $h['vigente_ate'] ? View::e(Formato::dataHora($h['vigente_ate'])) : '<span class="etiqueta etiqueta-ok">Atual</span>' ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
    <section class="cartao">
        <h2>Histórico de frete</h2>
        <p class="sub">A regra de qual percentual vale para cada documento será definida na Fase 4.</p>
        <table class="tabela">
            <thead><tr><th>Frete</th><th>De</th><th>Até</th></tr></thead>
            <tbody>
            <?php foreach ($historicoFrete as $h): ?>
                <tr><td><?= $h['percentual_frete'] !== null ? View::e(Formato::numero($h['percentual_frete'])) . '%' : 'Não informado' ?><small><?= View::e($h['usuario_nome'] ?? '') ?></small></td>
                    <td><?= View::e(Formato::dataHora($h['vigente_desde'])) ?></td><td><?= $h['vigente_ate'] ? View::e(Formato::dataHora($h['vigente_ate'])) : '<span class="etiqueta etiqueta-ok">Atual</span>' ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</div>

<div style="margin-top:1.25rem"><?php require __DIR__ . '/../partes/alteracoes.php'; ?></div>

<?php if ($editar && $podeExcluir): ?>
    <form method="post" action="<?= $base ?>/comercial/clientes/<?= (int) $c['id'] ?>/excluir" data-confirmar="Excluir o cliente <?= View::e($c['codigo_uno']) ?>? Use só para cadastro feito por engano." style="margin-top:1.25rem">
        <?= $csrf ?><button type="submit" class="btn btn-perigo">Excluir cliente</button>
    </form>
<?php endif; ?>
