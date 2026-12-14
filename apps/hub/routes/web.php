<?php

declare(strict_types=1);

use Hub\Controllers\AnuncioController;
use Hub\Controllers\AnunciarController;
use Hub\Controllers\AssinaturaController;
use Hub\Controllers\AuthController;
use Hub\Controllers\CadastroController;
use Hub\Controllers\ContaMlController;
use Hub\Controllers\DashboardController;
use Hub\Controllers\FaturaController;
use Hub\Controllers\LandingController;
use Hub\Controllers\WebhookController;
use Hub\Core\Middleware\AuthMiddleware;
use Hub\Core\Middleware\GuestMiddleware;

/** @var \Hub\Core\Router $router */

// Pagina publica de vendas.
$router->get('/', [LandingController::class, 'index']);

// Cadastro publico (loja + admin + plano + pagamento).
$router->get('/cadastro', [CadastroController::class, 'form'], [GuestMiddleware::class]);
$router->post('/cadastro', [CadastroController::class, 'enviar'], [GuestMiddleware::class]);
$router->get('/cadastro/pix/{id}', [CadastroController::class, 'pix']);
$router->get('/cadastro/pix/{id}/status', [CadastroController::class, 'pixStatus']);
$router->get('/cadastro/retorno', [CadastroController::class, 'retorno']);

// Notificacoes assincronas do Mercado Pago (confirmacao de pagamento).
$router->post('/webhooks/mercadopago', [WebhookController::class, 'mercadoPago']);

// Autenticacao.
$router->get('/login', [AuthController::class, 'showLogin'], [GuestMiddleware::class]);
$router->post('/login', [AuthController::class, 'login'], [GuestMiddleware::class]);
$router->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);
$router->get('/esqueci-senha', [AuthController::class, 'showForgotPassword'], [GuestMiddleware::class]);
$router->post('/esqueci-senha', [AuthController::class, 'sendForgotPassword'], [GuestMiddleware::class]);
$router->get('/redefinir-senha/{token}', [AuthController::class, 'showResetPassword'], [GuestMiddleware::class]);
$router->post('/redefinir-senha/{token}', [AuthController::class, 'resetPassword'], [GuestMiddleware::class]);

// Dashboard administrativo (protegido).
$router->get('/dashboard', [DashboardController::class, 'index'], [AuthMiddleware::class]);

// Contas do Mercado Livre (conexao OAuth). A URL do callback tem que ser
// cadastrada EXATAMENTE igual no aplicativo do portal de
// desenvolvedores do Mercado Livre (ver config/mercadolivre.php).
$router->get('/dashboard/contas', [ContaMlController::class, 'index'], [AuthMiddleware::class]);
$router->post('/dashboard/contas/{id}/desconectar', [ContaMlController::class, 'desconectar'], [AuthMiddleware::class]);
$router->get('/dashboard/contas/{id}/diagnostico', [ContaMlController::class, 'diagnostico'], [AuthMiddleware::class]);
$router->get('/dashboard/mercadolivre/conectar', [ContaMlController::class, 'conectar'], [AuthMiddleware::class]);
$router->get('/dashboard/mercadolivre/callback', [ContaMlController::class, 'callback'], [AuthMiddleware::class]);

// Anuncios.
$router->get('/dashboard/anuncios', [AnuncioController::class, 'index'], [AuthMiddleware::class]);
$router->post('/dashboard/anuncios/sincronizar', [AnuncioController::class, 'sincronizar'], [AuthMiddleware::class]);
$router->get('/dashboard/anuncios/{id}', [AnuncioController::class, 'show'], [AuthMiddleware::class]);
$router->post('/dashboard/anuncios/{id}/atualizar', [AnuncioController::class, 'atualizar'], [AuthMiddleware::class]);
$router->post('/dashboard/anuncios/{id}/status', [AnuncioController::class, 'status'], [AuthMiddleware::class]);
$router->post('/dashboard/anuncios/{id}/comparar', [AnuncioController::class, 'comparar'], [AuthMiddleware::class]);
$router->get('/dashboard/anunciar', [AnunciarController::class, 'index'], [AuthMiddleware::class]);
$router->post('/dashboard/anunciar/tarifa', [AnunciarController::class, 'tarifa'], [AuthMiddleware::class]);
$router->get('/dashboard/anunciar/produto/{id}', [AnunciarController::class, 'produto'], [AuthMiddleware::class]);
$router->post('/dashboard/anunciar/produto/{id}', [AnunciarController::class, 'publicar'], [AuthMiddleware::class]);

// Tela de assinatura pendente (trial vencido / fatura Pix vencida / pagamento aguardando confirmacao).
$router->get('/dashboard/assinatura', [AssinaturaController::class, 'index'], [AuthMiddleware::class]);
$router->get('/dashboard/assinatura/status', [AssinaturaController::class, 'status'], [AuthMiddleware::class]);
$router->post('/dashboard/assinatura/pix', [AssinaturaController::class, 'gerarPix'], [AuthMiddleware::class]);
$router->post('/dashboard/assinatura/cartao', [AssinaturaController::class, 'assinarCartao'], [AuthMiddleware::class]);

// Faturas (historico de cobranca - sempre acessivel, mesmo bloqueado).
$router->get('/dashboard/faturas', [FaturaController::class, 'index'], [AuthMiddleware::class]);
