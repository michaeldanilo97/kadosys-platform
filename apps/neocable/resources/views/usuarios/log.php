<?php use Neo\Core\View; ?>
<section class="cartao">
    <h2>Log de operações</h2>
    <p class="sub">Últimos 200 registros: acessos, acessos negados e alterações de usuários. Nas próximas fases, também importações, cadastros e pendências.</p>
    <div class="tabela-wrap">
        <table class="tabela">
            <thead><tr><th>Quando</th><th>Quem</th><th>Ação</th><th>Alvo</th><th>Detalhes</th><th>IP</th></tr></thead>
            <tbody>
            <?php foreach ($registros as $r): ?>
                <tr>
                    <td><?= View::e(date('d/m/Y H:i:s', strtotime((string) $r['created_at']))) ?></td>
                    <td><?= View::e($r['usuario_nome'] ?? '—') ?></td>
                    <td><span class="etiqueta"><?= View::e($r['acao']) ?></span></td>
                    <td><?= View::e($r['alvo'] ?? '') ?></td>
                    <td><?php if (!empty($r['detalhes']) && $r['detalhes'] !== '[]'): ?><div class="detalhes-log"><?= View::e(json_encode(json_decode((string) $r['detalhes'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></div><?php endif; ?></td>
                    <td><?= View::e($r['ip'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($registros === []): ?><tr><td colspan="6">Nenhum registro ainda.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
