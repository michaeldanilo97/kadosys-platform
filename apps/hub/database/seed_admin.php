<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Seed de uma loja + usuario administrador - KADOSYS Hub
|--------------------------------------------------------------------------
|
| Uso (linha de comando, apos configurar config/database.php e rodar
| database/install.sql):
|
|   php database/seed_admin.php "Nome da Loja" "Nome do Admin" "email@dominio" "senha-forte"
|
| Reaproveita a loja se o slug (gerado a partir do nome) ja
| existir, e cria/atualiza o usuario admin vinculado a ele.
|
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script so pode ser executado via linha de comando.');
}

$vendorAutoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($vendorAutoload)) {
    require $vendorAutoload;
}

require_once dirname(__DIR__) . '/src/Core/Database.php';

[$script, $nomeLoja, $nomeAdmin, $email, $password] = array_pad($argv, 5, null);

if (!$nomeLoja || !$nomeAdmin || !$email || !$password) {
    fwrite(STDERR, "Uso: php database/seed_admin.php \"Nome da Loja\" \"Nome do Admin\" \"email@dominio\" \"senha\"\n");
    exit(1);
}

$pdo = \Hub\Core\Database::connection();

$slug = strtolower((string) $nomeLoja);
$slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
$slug = trim($slug, '-');

$lojaExistente = $pdo->prepare('SELECT id FROM lojas WHERE slug = :slug LIMIT 1');
$lojaExistente->execute(['slug' => $slug]);
$lojaId = $lojaExistente->fetchColumn();

if ($lojaId) {
    $lojaId = (int) $lojaId;
} else {
    $criarLoja = $pdo->prepare(
        "INSERT INTO lojas (nome, slug, status, created_at) VALUES (:nome, :slug, 'ativo', NOW())"
    );
    $criarLoja->execute(['nome' => $nomeLoja, 'slug' => $slug]);
    $lojaId = (int) $pdo->lastInsertId();
}

$hash = password_hash($password, PASSWORD_BCRYPT);

$stmt = $pdo->prepare(
    'INSERT INTO users (loja_id, name, email, password, role, active)
     VALUES (:loja_id, :name, :email, :password, "admin", 1)
     ON DUPLICATE KEY UPDATE
        name = :name_update,
        password = :password_update,
        active = 1'
);

$stmt->execute([
    'loja_id' => $lojaId,
    'name' => $nomeAdmin,
    'email' => $email,
    'password' => $hash,
    'name_update' => $nomeAdmin,
    'password_update' => $hash,
]);

echo "Loja \"{$nomeLoja}\" (slug: {$slug}, id: {$lojaId}) e usuario administrador criados/atualizados: {$email}\n";
