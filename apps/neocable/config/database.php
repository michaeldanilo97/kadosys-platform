<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Banco de dados - NeoCable Intelligence
|--------------------------------------------------------------------------
|
| Banco PROPRIO da Neocable (kadosys1_neo), separado dos bancos das
| demais aplicacoes Kadosys. Use um usuario MySQL com acesso somente a
| este banco.
|
| A senha nunca fica no Git: crie "config/database.local.php" no
| servidor (Gerenciador de Arquivos do cPanel) com:
|
|   <?php
|   return [
|       'username' => 'kadosys1_neo',
|       'password' => '...',
|   ];
|
*/

$local = __DIR__ . '/database.local.php';
$overrides = is_file($local) ? require $local : [];

return [
    'driver' => 'mysql',
    'host' => $overrides['host'] ?? (getenv('NEO_DB_HOST') ?: 'localhost'),
    'port' => $overrides['port'] ?? (getenv('NEO_DB_PORT') ?: '3306'),
    'database' => $overrides['database'] ?? (getenv('NEO_DB_DATABASE') ?: 'kadosys1_neo'),
    'username' => $overrides['username'] ?? (getenv('NEO_DB_USERNAME') ?: 'kadosys1_neo'),
    'password' => $overrides['password'] ?? (getenv('NEO_DB_PASSWORD') ?: ''),
    'charset' => 'utf8mb4',
];
