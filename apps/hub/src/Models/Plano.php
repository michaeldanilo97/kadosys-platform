<?php

declare(strict_types=1);

namespace Hub\Models;

/**
 * Planos anunciados na pagina de vendas (ver resources/views/landing/
 * home.php). Mesmos nomes do KADOSYS Igrejas/Barbearias/Academias
 * (Essencial/Plus/Premium), precos combinados com o usuario pra faixa
 * de R$49,90 a R$99,99 (mesma faixa do Food).
 *
 * Nesta Fase 1 a unica diferenca real entre os planos e quantas contas
 * do Mercado Livre podem ser conectadas ao mesmo tempo
 * (LIMITE_CONTAS_ML) - os modulos das proximas fases entram aqui com o
 * mesmo padrao de Igrejas\Models\Plano::MODULO_MINIMO/disponivel()
 * quando algum deles for restrito por plano.
 */
final class Plano
{
    public const ESSENCIAL = 'essencial';
    public const PREMIUM = 'premium';
    public const ENTERPRISE = 'enterprise';

    /**
     * Dias de teste gratis no cadastro publico, sem pedir pagamento -
     * ver CadastroController e AuthMiddleware::bloquearSePagamentoPendente().
     */
    public const TRIAL_DIAS = 7;

    /**
     * @var array<string, string>
     */
    public const LABELS = [
        self::ESSENCIAL => 'Essencial',
        self::PREMIUM => 'Plus',
        self::ENTERPRISE => 'Premium',
    ];

    /**
     * Valor mensal dos 3 planos - todos autoatendidos (cadastro publico
     * + checkout automatico via Mercado Pago, cartao ou Pix).
     *
     * @var array<string, float>
     */
    public const VALOR_MENSAL = [
        self::ESSENCIAL => 49.90,
        self::PREMIUM => 74.90,
        self::ENTERPRISE => 99.99,
    ];

    /**
     * O que cada plano inclui - usado tanto na pagina de vendas
     * (landing/home.php) quanto na troca de plano dentro da dashboard
     * (dashboard/configuracoes/index.php).
     *
     * @var array<string, array<int, string>>
     */
    public const FEATURES = [
        self::ESSENCIAL => [
            '1 conta do Mercado Livre conectada',
            'Sincronização de todos os anúncios',
            'Edição rápida de preço e estoque',
            'Pausar/reativar anúncios em 1 clique',
            'Histórico de alterações por anúncio',
        ],
        self::PREMIUM => [
            'Tudo do Essencial',
            'Até 3 contas do Mercado Livre',
            'Ideal pra quem vende em mais de uma conta',
            'Suporte por WhatsApp',
        ],
        self::ENTERPRISE => [
            'Tudo do Plus',
            'Até 10 contas do Mercado Livre',
            'Pensado pra agências e operações maiores',
            'Suporte prioritário',
        ],
    ];

    /**
     * Quantas contas do Mercado Livre cada plano pode conectar ao
     * mesmo tempo (ver Hub\Controllers\ContaMlController::conectar).
     *
     * @var array<string, int>
     */
    public const LIMITE_CONTAS_ML = [
        self::ESSENCIAL => 1,
        self::PREMIUM => 3,
        self::ENTERPRISE => 10,
    ];

    public static function label(string $plano): string
    {
        return self::LABELS[$plano] ?? self::LABELS[self::ESSENCIAL];
    }

    public static function valorMensal(string $plano): float
    {
        return self::VALOR_MENSAL[$plano] ?? self::VALOR_MENSAL[self::ESSENCIAL];
    }

    /** @return array<int, string> */
    public static function features(string $plano): array
    {
        return self::FEATURES[$plano] ?? self::FEATURES[self::ESSENCIAL];
    }

    public static function limiteContasMl(string $plano): int
    {
        return self::LIMITE_CONTAS_ML[$plano] ?? self::LIMITE_CONTAS_ML[self::ESSENCIAL];
    }

    public static function valido(string $plano): bool
    {
        return array_key_exists($plano, self::VALOR_MENSAL);
    }
}
