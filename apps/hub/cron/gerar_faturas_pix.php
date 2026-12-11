<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Cron - Renovacao mensal das cobrancas Pix (KADOSYS Hub)
|--------------------------------------------------------------------------
|
| Roda uma vez por dia (configurar no "Cron Jobs" do cPanel, ex.:
| php /home/kadosys1/public_html/apps/hub/cron/gerar_faturas_pix.php). So
| afeta lojas com metodo_pagamento = "pix" (quem paga por cartao
| renova sozinho via preapproval do Mercado Pago, sem passar por aqui).
|
| Bem mais simples que o equivalente em Igrejas (nao precisa conectar
| num banco por tenant pra achar o e-mail do admin - e tudo a mesma
| tabela `users`, so filtrada por loja_id).
|
| Pra cada loja ativo:
|   - fatura paga e faltam poucos dias pro proximo vencimento -> gera a
|     fatura do proximo ciclo (o aviso no painel aparece a partir dai).
|   - fatura pendente e ainda dentro do prazo -> nao faz nada.
|   - fatura pendente vencida -> marcarExpiradasVencidas() (chamada
|     antes do loop) ja marcou como expirada nesta mesma rodada.
|   - fatura expirada -> gera uma cobranca nova (o acesso fica
|     bloqueado ate essa nova cobranca ser paga - ver AuthMiddleware).
|
*/

require dirname(__DIR__) . '/vendor/autoload.php';

use Hub\Core\MercadoPagoClient;
use Hub\Models\Loja;
use Hub\Models\FaturaLoja;
use Hub\Models\Plano;
use Hub\Models\User;

const DIAS_ANTECEDENCIA_AVISO = 7;
const DIAS_PRAZO_COBRANCA_PIX = 3;

function log_cron(string $mensagem): void
{
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] ' . $mensagem . "\n");
}

function buscarEmailAdmin(Loja $loja): ?string
{
    foreach (User::doLoja($loja->id) as $usuario) {
        if ($usuario->role === User::ROLE_ADMIN && $usuario->active) {
            return $usuario->email;
        }
    }

    return null;
}

function gerarFatura(Loja $loja, MercadoPagoClient $mp, \DateTimeImmutable $vencimento): void
{
    $adminEmail = buscarEmailAdmin($loja);

    if ($adminEmail === null) {
        log_cron("Loja {$loja->slug}: nenhum administrador ativo encontrado, pulando.");

        return;
    }

    $valor = Plano::VALOR_MENSAL[$loja->plano] ?? null;

    if ($valor === null) {
        log_cron("Loja {$loja->slug}: plano '{$loja->plano}' sem valor mensal definido, pulando.");

        return;
    }

    $referencia = 'kadosys-hub-renovacao-' . $loja->id . '-' . bin2hex(random_bytes(4));

    try {
        $resposta = $mp->criarPagamentoPix([
            'description' => 'KADOSYS Hub - Renovação ' . Plano::label($loja->plano),
            'amount' => $valor,
            'payerEmail' => $adminEmail,
            'externalReference' => $referencia,
            'expiraEm' => $vencimento,
        ]);
    } catch (\RuntimeException $exception) {
        log_cron("Loja {$loja->slug}: falha ao comunicar com o Mercado Pago - {$exception->getMessage()}");

        return;
    }

    $qrCode = $resposta['body']['point_of_interaction']['transaction_data']['qr_code'] ?? null;
    $qrCodeBase64 = $resposta['body']['point_of_interaction']['transaction_data']['qr_code_base64'] ?? null;

    if ($resposta['status'] >= 300 || !isset($resposta['body']['id']) || $qrCode === null) {
        log_cron("Loja {$loja->slug}: Mercado Pago recusou a cobrança Pix de renovação (status {$resposta['status']}).");

        return;
    }

    FaturaLoja::criar(
        $loja->id,
        $loja->plano,
        FaturaLoja::TIPO_RENOVACAO,
        $valor,
        (string) $resposta['body']['id'],
        $qrCode,
        $qrCodeBase64 !== null ? (string) $qrCodeBase64 : null,
        $vencimento,
    );

    log_cron("Loja {$loja->slug}: nova fatura Pix gerada, vencimento em " . $vencimento->format('d/m/Y') . '.');
}

function processarLoja(Loja $loja, MercadoPagoClient $mp, \DateTimeImmutable $agora): void
{
    // Assinatura cancelada (ver ConfiguracaoController::cancelarAssinatura)
    // - nao gera fatura nova, so deixa o acesso terminar no fim do ciclo
    // ja pago (o cron suspender_assinaturas_canceladas.php cuida disso).
    if ($loja->canceladoEm !== null) {
        return;
    }

    $ultima = FaturaLoja::ultimaDoLoja($loja->id);

    if ($ultima === null) {
        // Nao deveria acontecer - a fatura inicial e criada no proprio
        // cadastro publico (ver CadastroController::criarCobrancaPix).
        return;
    }

    if ($ultima->status === FaturaLoja::STATUS_PAGA) {
        $proximoVencimento = (new \DateTimeImmutable($ultima->vencimento))->modify('+1 month');
        $inicioJanelaAviso = $proximoVencimento->modify('-' . DIAS_ANTECEDENCIA_AVISO . ' days');

        if ($agora >= $inicioJanelaAviso) {
            gerarFatura($loja, $mp, $proximoVencimento);
        }

        return;
    }

    if ($ultima->status === FaturaLoja::STATUS_PENDENTE) {
        // Ainda dentro do prazo - marcarExpiradasVencidas() (chamado
        // antes do loop) cuida do caso de ja ter vencido.
        return;
    }

    if ($ultima->status === FaturaLoja::STATUS_EXPIRADA) {
        gerarFatura($loja, $mp, $agora->modify('+' . DIAS_PRAZO_COBRANCA_PIX . ' days'));
    }

    // 'cancelada': sem fluxo de cancelamento manual ainda - ignora.
}

// Guarda de execucao: so roda a rotina principal quando este arquivo e
// chamado diretamente (via cron/CLI), nunca quando e "require"-ado por
// um script de teste que so quer reusar as funcoes acima.
if (realpath($argv[0] ?? '') === __FILE__) {
    $mp = new MercadoPagoClient();

    if (!$mp->configurado()) {
        log_cron('Mercado Pago nao configurado neste servidor - abortando.');
        exit(1);
    }

    FaturaLoja::marcarExpiradasVencidas();

    $lojas = Loja::ativosComPagamentoPix();
    $agora = new \DateTimeImmutable();

    log_cron(sprintf('Verificando %d loja(s) com pagamento via Pix.', count($lojas)));

    foreach ($lojas as $loja) {
        try {
            processarLoja($loja, $mp, $agora);
        } catch (\Throwable $exception) {
            log_cron("Loja {$loja->slug}: erro inesperado - {$exception->getMessage()}");
        }
    }

    log_cron('Concluido.');
}
