<?php use Neo\Core\View; $base = $config['base_path'] ?? ''; ?>
<p class="etiqueta etiqueta-cobre">Erro <?= (int) $status ?></p>
<h2 style="margin-top:0.8rem"><?= View::e($titulo) ?></h2>
<p class="sub"><?= View::e($mensagem) ?></p>
<a class="btn btn-primario" href="<?= $base ?>/painel">Voltar ao início</a>
