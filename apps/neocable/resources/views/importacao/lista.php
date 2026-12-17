<?php
use Neo\Core\Formato;
use Neo\Core\View;
use Neo\Models\Importacao;
use Neo\Models\TabelaPreco;

/** @var array $lista */
$base = $config['base_path'] ?? '';
$podeVer = $usuario->pode('comercial.importacoes.ver');
?>
<div class="tabela-wrap">
    <table class="tabela">
        <thead><tr><th>#</th><th>Quando</th><th>Tipo</th><th>Arquivo</th><th class="num">Linhas</th><th class="num">Novos</th><th class="num">Duplicados ignorados</th><th class="num">Atualizados</th><th class="num">Pendências</th><th class="num">Erros</th><th>Quem</th></tr></thead>
        <tbody>
        <?php foreach ($lista as $i): ?>
            <tr>
                <td><?= $podeVer ? '<a href="' . $base . '/comercial/importacoes/' . (int) $i['id'] . '">' . (int) $i['id'] . '</a>' : (int) $i['id'] ?></td>
                <td><?= View::e(Formato::dataHora($i['concluida_em'] ?? $i['created_at'])) ?><?php if ($i['status'] !== 'concluida'): ?><small><?= View::e($i['status']) ?></small><?php endif; ?></td>
                <td><?= View::e(Importacao::TIPOS[$i['tipo']] ?? $i['tipo']) ?><?php if (!empty($i['competencia'])): ?><small>Competência <?= View::e(TabelaPreco::competenciaTexto($i['competencia'])) ?></small><?php endif; ?></td>
                <td><?= View::e($i['arquivo_nome']) ?><small class="texto-mono"><?= View::e(substr($i['arquivo_hash'], 0, 12)) ?>…</small></td>
                <td class="num"><?= number_format((int) $i['linhas_analisadas'], 0, ',', '.') ?></td>
                <td class="num"><?= number_format((int) $i['novos'], 0, ',', '.') ?></td>
                <td class="num"><?= number_format((int) $i['duplicados_ignorados'], 0, ',', '.') ?></td>
                <td class="num"><?= number_format((int) $i['atualizados'], 0, ',', '.') ?></td>
                <td class="num"><?= number_format((int) $i['com_pendencia'], 0, ',', '.') ?></td>
                <td class="num"><?= number_format((int) $i['erros'], 0, ',', '.') ?></td>
                <td><?= View::e($i['usuario_nome'] ?? '—') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<p class="contagem">Vendas e notas: contagens em documentos (pedidos/notas). Tabela de preços: produtos. Cadastro: produtos.</p>
