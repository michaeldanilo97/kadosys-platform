<?php

declare(strict_types=1);

namespace Hub\Controllers;

use Hub\Core\Auth;
use Hub\Core\Controller;
use Hub\Core\MercadoPagoClient;
use Hub\Models\Loja;
use Hub\Models\FaturaLoja;
use Hub\Models\Plano;

/**
 * Historico de cobranca - so leitura, sem create/update/delete. Cartao
 * nao guarda cobranca no nosso banco (o Mercado Pago debita sozinho a
 * cada ciclo, sem passar pelo nosso webhook de novo depois da primeira
 * autorizacao), entao o extrato de cartao e buscado ao vivo na API a
 * cada carregamento da pagina - por isso essa tela NAO fica atras do
 * bloqueio de trial/fatura vencida (ver rotas), senao quem esta
 * bloqueado nem conseguiria ver o motivo/pagar de novo.
 */
final class FaturaController extends Controller
{
    public function index(): void
    {
        $usuario = (new Auth($this->config))->user();
        $loja = $usuario !== null ? Loja::find($usuario->lojaId) : null;

        if ($usuario === null || $loja === null) {
            $this->redirect('/login');
        }

        $cobrancasCartao = null;

        if ($loja->metodoPagamento === 'cartao' && $loja->mpPreapprovalId !== null) {
            $cobrancasCartao = $this->buscarCobrancasCartao($loja->mpPreapprovalId);
        }

        echo $this->view('dashboard.faturas.index', [
            'pageTitle' => 'Faturas - KADOSYS Hub',
            'activeMenu' => 'faturas',
            'user' => $usuario,
            'loja' => $loja,
            'faturasPix' => FaturaLoja::todasDoLoja($loja->id),
            'cobrancasCartao' => $cobrancasCartao,
            'planoLabel' => Plano::label($loja->plano),
            'planoValor' => Plano::valorMensal($loja->plano),
        ], 'dashboard');
    }

    /** @return array<int, array>|null */
    private function buscarCobrancasCartao(string $preapprovalId): ?array
    {
        $mp = new MercadoPagoClient();

        if (!$mp->configurado()) {
            return null;
        }

        try {
            $resposta = $mp->buscarPagamentosAssinatura($preapprovalId);
        } catch (\RuntimeException) {
            return null;
        }

        if ($resposta['status'] !== 200) {
            return null;
        }

        return $resposta['body']['results'] ?? [];
    }
}
