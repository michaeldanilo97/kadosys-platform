<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Familia;

$base = $config['base_path'] ?? '';
$abaAtiva = 'familias';
$fotoEl = static fn (?string $foto): string => $foto
    ? '<div class="foto" style="background-image:url(\'' . $base . '/uploads/familias/' . View::e($foto) . '\')"></div>'
    : '<div class="foto foto-vazia">' . Icone::svg('cabo') . '</div>';
?>
<?php require __DIR__ . '/../partes/abas-produtos.php'; ?>

<section class="cartao" style="margin-bottom:1.25rem">
    <h2>Famílias de cabos</h2>
    <p class="sub" style="margin:0">Organizadas como na planilha: <strong>Subgrupo</strong> › <strong>Subgrupo 02</strong> › <strong>Seção</strong>.
        As fotos são próprias da Neocable, enviadas na página de cada família (nenhuma imagem é colocada automaticamente).
        Quantidade vendida, faturamento e clientes por família entram na Fase 5.</p>
</section>

<?php if ($arvore === []): ?>
    <section class="cartao vazio"><div class="ic"><?= Icone::svg('cabo') ?></div><h2>Nenhuma família ainda</h2><p>As famílias são criadas pela importação do cadastro de produtos.</p></section>
<?php endif; ?>

<?php foreach ($arvore as $subgrupo => $sg): ?>
    <section class="arvore-sg cartao">
        <header>
            <h2><?= View::e($subgrupo) ?></h2>
            <span class="etiqueta"><?= (int) $sg['produtos'] ?> produtos</span>
        </header>
        <div class="grade-familias">
            <?php foreach ($sg['itens'] as $subgrupo02 => $item): ?>
                <?php $primeira = $item['familias'][0]; ?>
                <div class="familia-card">
                    <?= $fotoEl($item['foto'] ?? $sg['foto']) ?>
                    <div class="corpo">
                        <strong><?= View::e($subgrupo02) ?></strong>
                        <small><?= (int) $item['produtos'] ?> produtos · <?= count($item['familias']) ?> seç<?= count($item['familias']) === 1 ? 'ão' : 'ões' ?></small>
                        <div class="secoes" style="margin-top:0.6rem">
                            <?php foreach ($item['familias'] as $f): ?>
                                <a href="<?= $base ?>/comercial/familias/<?= (int) $f['id'] ?>" title="<?= View::e(Familia::nome($f)) ?>"><?= View::e($f['nome_exibicao'] ?: $f['secao']) ?> <small>(<?= (int) $f['produtos'] ?>)</small></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>
