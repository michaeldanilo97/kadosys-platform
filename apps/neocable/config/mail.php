<?php

declare(strict_types=1);

/*
| E-mail transacional (recuperacao de senha) via mail() do cPanel.
| Pode ser sobrescrito por "config/mail.local.php" (fora do Git).
*/

$local = __DIR__ . '/mail.local.php';
$overrides = is_file($local) ? require $local : [];

return [
    'from_email' => $overrides['from_email'] ?? (getenv('NEO_MAIL_FROM') ?: 'neo@kadosys.com.br'),
    'from_name' => $overrides['from_name'] ?? 'NeoCable Intelligence',
];
