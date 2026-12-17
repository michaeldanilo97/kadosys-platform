<?php
/** @var string $abaAtiva */
$base = $config['base_path'] ?? '';
$abas = ['produtos' => ['/comercial/produtos', 'Produtos'], 'familias' => ['/comercial/familias', 'Famílias']];

if ($usuario->pode('comercial.produtos.editar')) {
    $abas['importar'] = ['/comercial/produtos/importar', 'Importar cadastro'];
}
?>
<nav class="abas">
    <?php foreach ($abas as $chave => [$url, $rotulo]): ?>
        <a href="<?= $base . $url ?>"<?= $chave === $abaAtiva ? ' class="ativa" aria-current="page"' : '' ?>><?= $rotulo ?></a>
    <?php endforeach; ?>
</nav>
