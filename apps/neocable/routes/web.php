<?php

declare(strict_types=1);

/*
| Rotas - NeoCable Intelligence
|
| Toda rota interna tem AuthMiddleware e a permissao exigida ("perm:..."
| ou "gestor"), checadas no backend. Todo POST exige o token CSRF
| (verificado no Router).
*/

use Neo\Controllers\AuthController;
use Neo\Controllers\InstalacaoController;
use Neo\Controllers\PainelController;
use Neo\Controllers\PerfilController;
use Neo\Controllers\UsuarioController;
use Neo\Core\Menu;
use Neo\Core\Middleware\AuthMiddleware;
use Neo\Core\Middleware\GuestMiddleware;

/** @var Neo\Core\Router $router */

$router->get('/', [AuthController::class, 'inicio']);

// Acesso
$router->get('/login', [AuthController::class, 'mostrarLogin'], [GuestMiddleware::class]);
$router->post('/login', [AuthController::class, 'login'], [GuestMiddleware::class]);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/esqueci-senha', [AuthController::class, 'mostrarEsqueci'], [GuestMiddleware::class]);
$router->post('/esqueci-senha', [AuthController::class, 'enviarEsqueci'], [GuestMiddleware::class]);
$router->get('/redefinir-senha/{token}', [AuthController::class, 'mostrarRedefinir'], [GuestMiddleware::class]);
$router->post('/redefinir-senha/{token}', [AuthController::class, 'redefinir'], [GuestMiddleware::class]);
$router->get('/instalacao', [InstalacaoController::class, 'mostrar']);
$router->post('/instalacao', [InstalacaoController::class, 'instalar']);

// Painel
$router->get('/painel', [PainelController::class, 'index'], [AuthMiddleware::class]);
$router->get('/perfil', [PerfilController::class, 'mostrar'], [AuthMiddleware::class]);
$router->post('/perfil/senha', [PerfilController::class, 'trocarSenha'], [AuthMiddleware::class]);

// Comercial: cada pagina com a permissao do item do menu (paginas das
// proximas fases ainda mostram "em construcao").
foreach (Menu::MODULOS['comercial']['itens'] as $chave => $item) {
    $router->get($item['url'], [PainelController::class, 'modulo', $chave], [AuthMiddleware::class, 'perm:' . $item['perm']]);
}

// Logistica (em desenvolvimento)
$router->get('/logistica', [PainelController::class, 'logistica'], [AuthMiddleware::class]);

// Gestor: usuarios, permissoes e log
$router->get('/usuarios', [UsuarioController::class, 'index'], [AuthMiddleware::class, 'gestor']);
$router->get('/usuarios/novo', [UsuarioController::class, 'novo'], [AuthMiddleware::class, 'gestor']);
$router->post('/usuarios', [UsuarioController::class, 'criar'], [AuthMiddleware::class, 'gestor']);
$router->get('/usuarios/{id}', [UsuarioController::class, 'editar'], [AuthMiddleware::class, 'gestor']);
$router->post('/usuarios/{id}', [UsuarioController::class, 'atualizar'], [AuthMiddleware::class, 'gestor']);
$router->get('/log', [UsuarioController::class, 'log'], [AuthMiddleware::class, 'gestor']);
