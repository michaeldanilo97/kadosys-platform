<?php

declare(strict_types=1);

namespace Hub\Controllers;

use Hub\Core\Auth;
use Hub\Core\Controller;
use Hub\Core\Csrf;
use Hub\Core\MercadoPagoClient;
use Hub\Core\Session;
use Hub\Models\Loja;
use Hub\Models\FaturaLoja;
use Hub\Models\Plano;
use Hub\Models\User;

/**
 * Tela de "pagar pra continuar usando" - pra onde
 * Hub\Core\Middleware\AuthMiddleware manda uma loja em
 * teste gratis vencido, com a primeira cobranca (Pix/cartao) ainda
 * aguardando confirmacao, ou com uma fatura Pix de renovacao vencida.
 * Nao deixa trocar de plano (isso ainda nao existe no Hub) - so
 * cobra o plano que a loja ja tem.
 */
final class AssinaturaController extends Controller
{
    public function index(): void
    {
        $usuario = (new Auth($this->config))->user();
        $loja = $usuario !== null ? Loja::find($usuario->lojaId) : null;

        if ($usuario === null || $loja === null) {
            $this->redirect('/login');
        }

        $fatura = FaturaLoja::ultimaDoLoja($loja->id);

        // Se a ultima fatura Pix expirou (ou nao existe nenhuma ainda) e
        // a loja usa Pix, gera uma cobranca nova na hora - poupa o
        // usuario de esperar o proximo ciclo do cron so pra pagar.
        if ($loja->metodoPagamento === 'pix' && ($fatura === null || $fatura->status === FaturaLoja::STATUS_EXPIRADA)) {
            $fatura = $this->gerarFaturaPix($loja, $usuario);
        }

        echo $this->view('dashboard.assinatura', [
            'pageTitle' => 'Assinatura - KADOSYS Hub',
            'activeMenu' => 'assinatura',
            'errors' => Session::flash('assinatura_errors') ?? [],
            'user' => $usuario,
            'loja' => $loja,
            'fatura' => ($fatura !== null && $fatura->status === FaturaLoja::STATUS_PENDENTE) ? $fatura : null,
        ], 'dashboard');
    }

    /**
     * Endpoint de polling (JS da tela de assinatura) - so devolve o
     * status da ultima fatura Pix, nada sensivel.
     */
    public function status(): void
    {
        $usuario = (new Auth($this->config))->user();
        $fatura = $usuario !== null ? FaturaLoja::ultimaDoLoja($usuario->lojaId) : null;

        $this->jsonResponse([
            'status' => $fatura?->status ?? 'desconhecido',
        ]);
    }

    /**
     * Gera uma cobranca Pix nova sob demanda (o botao "Gerar novo QR
     * Code" da tela de assinatura, pra quem deixou a anterior vencer).
     */
    public function gerarPix(): void
    {
        if (!Csrf::verify($this->request->input('_csrf_token'))) {
            Session::flash('assinatura_errors', ['Sessão expirada. Tente novamente.']);
            $this->redirect('/dashboard/assinatura');
        }

        $usuario = (new Auth($this->config))->user();
        $loja = $usuario !== null ? Loja::find($usuario->lojaId) : null;

        if ($usuario === null || $loja === null) {
            $this->redirect('/login');
        }

        $fatura = $this->gerarFaturaPix($loja, $usuario);

        if ($fatura === null) {
            Session::flash('assinatura_errors', ['Não foi possível gerar a cobrança Pix agora. Tente novamente em instantes.']);
        }

        $this->redirect('/dashboard/assinatura');
    }

    /**
     * Assina (ou reassina) a cobranca recorrente por cartao (Checkout
     * Pro/preapproval) do plano que a loja ja tem - redireciona
     * pro Mercado Pago, nunca retorna em caso de sucesso.
     */
    public function assinarCartao(): void
    {
        if (!Csrf::verify($this->request->input('_csrf_token'))) {
            Session::flash('assinatura_errors', ['Sessão expirada. Tente novamente.']);
            $this->redirect('/dashboard/assinatura');
        }

        $usuario = (new Auth($this->config))->user();
        $loja = $usuario !== null ? Loja::find($usuario->lojaId) : null;

        if ($usuario === null || $loja === null) {
            $this->redirect('/login');
        }

        $mp = new MercadoPagoClient();
        $mpConfig = require dirname(__DIR__, 2) . '/config/mercadopago.php';

        if (!$mp->configurado() || $mpConfig['app_url'] === '') {
            Session::flash('assinatura_errors', ['Pagamento com cartão indisponível no momento. Tente novamente mais tarde.']);
            $this->redirect('/dashboard/assinatura');
        }

        $referenciaExterna = 'kadosys-hub-' . $loja->id . '-' . bin2hex(random_bytes(4));

        try {
            $resposta = $mp->criarAssinatura([
                'reason' => 'KADOSYS Hub - Plano ' . Plano::label($loja->plano),
                'amount' => Plano::valorMensal($loja->plano),
                'payerEmail' => $usuario->email,
                'backUrl' => $mpConfig['app_url'] . $this->url('/dashboard/assinatura'),
                'externalReference' => $referenciaExterna,
            ]);
        } catch (\RuntimeException) {
            Session::flash('assinatura_errors', ['Não foi possível iniciar o pagamento agora. Tente novamente em instantes.']);
            $this->redirect('/dashboard/assinatura');
        }

        if ($resposta['status'] >= 300 || !isset($resposta['body']['init_point'], $resposta['body']['id'])) {
            Session::flash('assinatura_errors', ['O Mercado Pago recusou a assinatura. Tente novamente.']);
            $this->redirect('/dashboard/assinatura');
        }

        Loja::atualizarMpPreapprovalId($loja->id, (string) $resposta['body']['id']);

        header('Location: ' . $resposta['body']['init_point']);
        exit;
    }

    private function gerarFaturaPix(Loja $loja, User $usuario): ?FaturaLoja
    {
        $mp = new MercadoPagoClient();

        if (!$mp->configurado()) {
            return null;
        }

        $vencimento = new \DateTimeImmutable('+3 days');
        $referenciaExterna = 'kadosys-hub-' . $loja->id . '-' . bin2hex(random_bytes(4));

        try {
            $resposta = $mp->criarPagamentoPix([
                'description' => 'KADOSYS Hub - Plano ' . Plano::label($loja->plano),
                'amount' => Plano::valorMensal($loja->plano),
                'payerEmail' => $usuario->email,
                'externalReference' => $referenciaExterna,
                'expiraEm' => $vencimento,
            ]);
        } catch (\RuntimeException) {
            return null;
        }

        $qrCode = $resposta['body']['point_of_interaction']['transaction_data']['qr_code'] ?? null;
        $qrCodeBase64 = $resposta['body']['point_of_interaction']['transaction_data']['qr_code_base64'] ?? null;

        if ($resposta['status'] >= 300 || !isset($resposta['body']['id']) || $qrCode === null) {
            return null;
        }

        $faturaId = FaturaLoja::criar(
            $loja->id,
            $loja->plano,
            FaturaLoja::TIPO_RENOVACAO,
            Plano::valorMensal($loja->plano),
            (string) $resposta['body']['id'],
            $qrCode,
            $qrCodeBase64 !== null ? (string) $qrCodeBase64 : null,
            $vencimento,
        );

        return FaturaLoja::find($faturaId);
    }
}
