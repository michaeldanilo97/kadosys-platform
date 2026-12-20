<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\MktMaterial;

$b = $config['base_path'] ?? '';
$quando = static fn (?string $d) => $d === null ? '—' : date('d/m/Y H:i', (int) strtotime($d));
$abertos = count(array_filter($envios, static fn ($e) => (int) $e['aberturas'] > 0));
?>
<div class="mkt">
<section class="cartao">
    <div class="cartao-cabecalho">
        <div><h2>Meus envios</h2><p class="sub">Cada material que você mandou por link e quando o cliente abriu. Você também é avisado na tela no momento em que ele abre.</p></div>
        <a class="btn" href="<?= $b ?>/comercial/vitrine"><?= Icone::svg('vitrine') ?> Vitrine</a>
    </div>
    <div class="mkt-kpis">
        <div><small>Links enviados</small><strong><?= count($envios) ?></strong></div>
        <div><small>Abertos pelo cliente</small><strong><?= $abertos ?></strong></div>
        <div><small>Taxa de abertura</small><strong><?= $envios === [] ? '—' : number_format($abertos * 100 / count($envios), 1, ',', '.') . '%' ?></strong></div>
    </div>
</section>
<?php if ($envios === []): ?>
    <section class="cartao vazio"><div class="ic"><?= Icone::svg('compartilhar') ?></div><h2>Nenhum envio ainda</h2><p>Na vitrine, toque em “Enviar” num material para gerar o link e mandar por WhatsApp ou e-mail.</p></section>
<?php else: ?>
    <section class="cartao">
        <div class="tabela-wrap"><table class="tabela">
            <thead><tr><th>Para</th><th>Material</th><th>Enviado</th><th>Abriu</th><th>Última abertura</th><th>Baixou</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($envios as $e): [$rot, $ic] = MktMaterial::TIPOS[$e['tipo']] ?? MktMaterial::TIPOS['outro']; ?>
                <tr class="<?= $e['ativo'] ? '' : 'inativo' ?>">
                    <td><strong><?= View::e($e['cliente'] ?: ($e['rotulo'] ?: '—')) ?></strong><?= $e['codigo_uno'] ? '<br><small class="sub">' . View::e($e['codigo_uno']) . '</small>' : '' ?></td>
                    <td><a href="<?= $b ?>/comercial/vitrine/<?= (int) $e['material_id'] ?>"><?= $ic ?> <?= View::e($e['titulo']) ?></a></td>
                    <td><?= $quando($e['created_at']) ?></td>
                    <td><span class="mkt-aberturas<?= (int) $e['aberturas'] > 0 ? ' sim' : '' ?>"><?= (int) $e['aberturas'] > 0 ? '👀 ' . (int) $e['aberturas'] . 'x' : 'não' ?></span></td>
                    <td><?= $quando($e['ultima_abertura']) ?></td>
                    <td><?= (int) $e['downloads'] ?></td>
                    <td class="acoes"><?php if ($e['ativo']): ?>
                        <button type="button" class="botao-icone" data-copiar-valor="<?= View::e($prefixo . $e['token']) ?>" title="Copiar link"><?= Icone::svg('copiar') ?></button>
                        <form method="post" action="<?= $b ?>/comercial/vitrine/envios/<?= (int) $e['id'] ?>/desativar" data-confirmar="Desativar este link? O cliente não conseguirá mais abrir."><?= $csrf ?><button class="botao-icone" title="Desativar link"><?= Icone::svg('lixeira') ?></button></form>
                    <?php else: ?><small class="sub">desativado</small><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
<?php endif; ?>
</div>
