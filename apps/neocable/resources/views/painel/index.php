<?php
use Neo\Core\Icone;
use Neo\Core\View;

$base = $config['base_path'] ?? '';
$primeiro = explode(' ', trim($usuario->nome))[0];
?>
<section class="saudacao">
    <h2>Olá, <?= View::e($primeiro) ?>.</h2>
    <p>Este é o NeoCable Intelligence: vendas, faturamento, preços e clientes com dados reais importados do UNO.</p>
</section>

<?php foreach ($modulos as $modulo): ?>
    <section class="cartao">
        <h2><?= View::e($modulo['titulo']) ?><?php if (!empty($modulo['em_desenvolvimento'])): ?> <span class="selo-dev">Em desenvolvimento</span><?php endif; ?></h2>
        <p class="sub"><?= !empty($modulo['em_desenvolvimento']) ? 'Módulo previsto para depois do Comercial.' : 'Módulos liberados para o seu acesso.' ?></p>
        <div class="grade-modulos">
            <?php foreach ($modulo['itens'] as $item): ?>
                <a class="modulo" href="<?= $base . $item['url'] ?>">
                    <span class="ic"><?= Icone::svg($item['icone']) ?></span>
                    <?php if (!\Neo\Core\Menu::entregue($item)): ?><span class="fase">Fase <?= (int) $item['fase'] ?></span><?php endif; ?>
                    <strong><?= View::e($item['rotulo']) ?></strong>
                    <p><?= View::e($item['descricao']) ?></p>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>
