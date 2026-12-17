<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Testes automatizados - NeoCable Intelligence (Fase 7)
|--------------------------------------------------------------------------
|
| Roda so em linha de comando, num banco PROPRIO de testes (o nome precisa
| terminar em "_teste"): o banco e apagado e recriado a cada execucao.
| Nunca aponte para o banco de producao. Os dados sao ficticios, montados
| pelos proprios testes (nenhum relatorio real fica no repositorio).
|
|   NEO_TESTE_DB=kadosys1_neo_teste NEO_TESTE_USUARIO=... NEO_TESTE_SENHA=... \
|       php tests/rodar.php [filtro]
|
| NEO_TESTE_HOST (padrao 127.0.0.1) e NEO_TESTE_PORTA (padrao 3306) opcionais.
| [filtro] roda so os testes cujo nome contem o texto.
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/apoio.php';

date_default_timezone_set('America/Sao_Paulo');

$banco = (string) getenv('NEO_TESTE_DB');

if (!preg_match('/^[A-Za-z0-9_]+_teste$/', $banco)) {
    fwrite(STDERR, "Defina NEO_TESTE_DB com um banco so de testes (o nome precisa terminar em _teste). Ele sera apagado e recriado.\n");
    exit(2);
}

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('NEO_TESTE_HOST') ?: '127.0.0.1', getenv('NEO_TESTE_PORTA') ?: '3306', $banco),
        (string) getenv('NEO_TESTE_USUARIO'),
        (string) getenv('NEO_TESTE_SENHA'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
    );
} catch (PDOException $e) {
    fwrite(STDERR, 'Sem conexao com o banco de testes: ' . $e->getMessage() . "\n");
    exit(2);
}

// Segunda trava: confere o banco realmente conectado.
if (!str_ends_with((string) $pdo->query('SELECT DATABASE()')->fetchColumn(), '_teste')) {
    fwrite(STDERR, "O banco conectado nao termina em _teste. Nada foi feito.\n");
    exit(2);
}

$pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '" . date('P') . "'");
Neo\Core\Database::usar($pdo);

// Banco do zero: esquema completo do install.sql + migracoes marcadas.
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tabela) {
    $pdo->exec('DROP TABLE `' . $tabela . '`');
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
foreach (Neo\Core\Migrador::comandos((string) file_get_contents(dirname(__DIR__) . '/database/install.sql')) as $comando) {
    $pdo->exec($comando);
}
Neo\Core\Migrador::marcarTodasAplicadas();

foreach (glob(__DIR__ . '/casos/*.php') ?: [] as $arquivo) {
    require $arquivo;
}

exit(Teste::rodar($argv[1] ?? ''));
