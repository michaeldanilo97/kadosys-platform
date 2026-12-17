<?php
use Neo\Core\Icone;
use Neo\Core\View;

$base = $config['base_path'] ?? '';
$primeiro = explode(' ', trim($usuario->nome))[0];
$fases = [1 => 'Acesso e usuários', 2 => 'Clientes, grupos e produtos', 3 => 'Importação e pendências', 4 => 'Análise de preços', 5 => 'Dashboards', 6 => 'Inteligência Comercial', 7 => 'Refinamentos'];
?>
<section class="saudacao">
    <h2>Olá, <?= View::e($primeiro) ?>.</h2>
    <p>Este é o NeoCable Intelligence. Os módulos são liberados fase a fase, sempre com dados reais importados do UNO.</p>
</section>

<section class="cartao">
    <h2>Andamento do projeto</h2>
    <p class="sub">Fases 1 e 2 entregues: acesso e permissões; clientes, grupos econômicos, produtos e famílias. As próximas fases dependem da sua validação.</p>
    <div class="fases">
        <?php foreach ($fases as $n => $nome): ?>
            <div class="fase-item<?= $n <= \Neo\Core\Menu::FASE_ATUAL ? ' atual' : '' ?>"><b>Fase <?= $n ?></b><?= View::e($nome) ?></div>
        <?php endforeach; ?>
    </div>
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
