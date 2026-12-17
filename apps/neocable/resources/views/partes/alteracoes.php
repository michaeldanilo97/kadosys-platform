<?php
use Neo\Core\Formato;
use Neo\Core\View;

/** @var array $alteracoes @var array<string,string> $rotulos @var ?callable $formatarValor */
$formatarValor ??= static fn (string $campo, ?string $v): string => $v ?? '—';
?>
<section class="cartao">
    <h2>Histórico de alterações</h2>
    <p class="sub">Cada campo alterado, com o valor anterior, quem alterou e quando.</p>
    <?php if ($alteracoes === []): ?>
        <p class="vazio-texto">Nenhuma alteração registrada.</p>
    <?php else: ?>
        <div class="tabela-wrap">
            <table class="tabela">
                <thead><tr><th>Quando</th><th>Campo</th><th>De</th><th>Para</th><th>Origem</th><th>Quem</th></tr></thead>
                <tbody>
                <?php foreach ($alteracoes as $a): ?>
                    <tr>
                        <td><?= View::e(Formato::dataHora($a['created_at'])) ?></td>
                        <td><?= View::e($rotulos[$a['campo']] ?? $a['campo']) ?></td>
                        <td class="valor-antigo"><?= View::e($formatarValor($a['campo'], $a['valor_anterior'])) ?></td>
                        <td><?= View::e($formatarValor($a['campo'], $a['valor_novo'])) ?></td>
                        <td><span class="etiqueta"><?= $a['origem'] === 'importacao' ? 'Importação' : 'Manual' ?></span></td>
                        <td><?= View::e($a['usuario_nome'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
