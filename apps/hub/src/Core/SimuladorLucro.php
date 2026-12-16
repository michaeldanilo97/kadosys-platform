<?php

declare(strict_types=1);

namespace Hub\Core;

/**
 * Conta de lucro de um anuncio antes de publicar:
 *
 *   preco - tarifa de venda - frete gratis pago pelo vendedor
 *         - impostos (%) - seu custo - outros custos = lucro
 *
 * Tarifa e frete vem da API oficial do Mercado Livre
 * (/sites/{site}/listing_prices e /users/{id}/shipping_options/free).
 * Tambem acha o preco minimo sem prejuizo e o preco pra margem desejada
 * - como tarifa e frete mudam com o preco (faixas de tarifa fixa, frete
 * gratis obrigatorio a partir de R$ 79), o calculo e repetido ate o
 * preco parar de mudar.
 *
 * Cada consulta fica guardada por algumas horas (mesma categoria, tipo,
 * preco, medidas e logistica), pra nao repetir chamadas a cada tecla.
 */
final class SimuladorLucro
{
    /** No MLB o frete gratis e obrigatorio (e pago pelo vendedor) a partir deste preco. */
    public const FRETE_GRATIS_OBRIGATORIO = 79.0;

    public const LOGISTICAS = [
        'drop_off' => 'Agência / ponto de coleta',
        'cross_docking' => 'Coleta no seu endereço',
        'xd_drop_off' => 'Mercado Envios Places',
        'fulfillment' => 'Full (armazém do Mercado Livre)',
    ];

    private const CACHE_TTL = 6 * 3600;
    private const PASTA_CACHE = 'kadosys_hub_lucro';
    private const MAX_REPETICOES = 6;

    /** @var array<string, array> */
    private array $memoria = [];

    /**
     * @param array{0: int, 1: int, 2: int, 3: int}|null $medidas altura, largura, comprimento (cm) e peso (g)
     */
    public function __construct(
        private readonly MercadoLivreClient $api,
        private readonly AnuncioCatalogo $catalogo,
        private readonly int $userId,
        private readonly string $categoriaId,
        private readonly string $tipo,
        private readonly string $condicao,
        private readonly bool $freteGratis,
        private readonly ?array $medidas,
        private readonly string $logistica,
        private readonly ?string $pastaCache = null,
    ) {
    }

    /**
     * @param array{custo: float, outros: float, imposto: float, margem: float} $custos imposto e margem em %
     */
    public function simular(float $preco, array $custos): array
    {
        $atual = $this->conta($preco, $custos);

        if (!$atual['ok']) {
            return $atual;
        }

        $temCusto = $custos['custo'] > 0 || $custos['outros'] > 0;
        $atual['preco_minimo'] = $temCusto ? $this->precoPara(0.0, $preco, $custos) : null;
        $atual['preco_alvo'] = $temCusto && $custos['margem'] > 0 ? $this->precoPara($custos['margem'], $preco, $custos) : null;
        $atual['frete_alvo'] = null;
        $atual['abaixo_limite'] = null;

        if ($atual['preco_alvo'] !== null) {
            $alvo = $this->conta($atual['preco_alvo'], $custos);
            $atual['frete_alvo'] = $alvo['ok'] ? $alvo['frete'] : null;
        }

        // Sem frete gratis por opcao, abaixo de R$ 79 quem paga o frete e o
        // comprador: mostra o melhor lucro possivel nessa faixa, pra ficar
        // claro por que o preco alvo pode pular bem acima de R$ 79.
        if ($temCusto && !$this->freteGratis) {
            $teto = round(self::FRETE_GRATIS_OBRIGATORIO - 0.01, 2);
            $conta = $this->conta($teto, $custos);

            if ($conta['ok']) {
                $atual['abaixo_limite'] = ['preco' => $teto, 'lucro' => $conta['lucro'], 'margem' => $conta['margem']];
            }
        }

        return $atual;
    }

    /** Lucro num preco: cada parcela da conta. */
    private function conta(float $preco, array $custos): array
    {
        $tarifa = $this->tarifa($preco);

        if (!$tarifa['ok']) {
            return $tarifa;
        }

        $frete = $this->frete($preco);
        $imposto = round($preco * $custos['imposto'] / 100, 2);
        $recebe = round($preco - $tarifa['valor'] - ($frete['valor'] ?? 0), 2);
        $lucro = round($recebe - $imposto - $custos['custo'] - $custos['outros'], 2);

        return [
            'ok' => true,
            'preco' => $preco,
            'tarifa' => $tarifa['valor'],
            'tarifa_percentual' => $tarifa['percentual'],
            'tarifa_fixa' => $tarifa['fixa'],
            'frete' => $frete['valor'],
            'frete_texto' => $frete['texto'],
            'frete_gratis' => $frete['gratis'],
            'imposto' => $imposto,
            'custo' => $custos['custo'],
            'outros' => $custos['outros'],
            'recebe' => $recebe,
            'lucro' => $lucro,
            'margem' => $preco > 0 ? round($lucro / $preco * 100, 1) : null,
            'completo' => $frete['valor'] !== null,
        ];
    }

    /**
     * Menor preco (em centavos) com lucro >= $margem% do preco.
     * null se nao existir (tarifa + impostos + margem >= 100%) ou se o
     * frete nao puder ser calculado.
     *
     * Tarifa e frete mudam aos saltos com o preco (no MLB, a partir de
     * R$ 79 o frete gratis passa a ser obrigatorio e a tarifa fixa
     * some), entao a conta e feita partindo de cada lado desse limite e
     * fica o menor preco que realmente fecha a conta.
     */
    private function precoPara(float $margem, float $chute, array $custos): ?float
    {
        $candidatos = [self::FRETE_GRATIS_OBRIGATORIO];

        foreach ([$chute, 1.0, self::FRETE_GRATIS_OBRIGATORIO] as $inicio) {
            $achado = $this->pontoFixo($margem, max(1.0, $inicio), $custos);

            if ($achado !== null) {
                $candidatos[] = $achado;
            }
        }

        $melhor = null;

        foreach (array_unique($candidatos, SORT_REGULAR) as $candidato) {
            $conferido = $this->conferir($candidato, $margem, $custos);

            if ($conferido !== null && ($melhor === null || $conferido < $melhor)) {
                $melhor = $conferido;
            }
        }

        return $melhor;
    }

    /** preco = (custos + tarifa fixa + frete) / (1 - tarifa% - impostos% - margem%), repetido ate estabilizar. */
    private function pontoFixo(float $margem, float $preco, array $custos): ?float
    {
        $vistos = [];

        for ($i = 0; $i < self::MAX_REPETICOES; $i++) {
            $tarifa = $this->tarifa($preco);
            $frete = $this->frete($preco);

            if (!$tarifa['ok'] || $frete['valor'] === null) {
                return null;
            }

            $percentual = $tarifa['percentual'] !== null ? $tarifa['percentual'] / 100 : $tarifa['valor'] / $preco;
            $fixa = max(0.0, $tarifa['valor'] - $percentual * $preco);
            $sobra = 1 - $percentual - $custos['imposto'] / 100 - $margem / 100;

            if ($sobra <= 0.01) {
                return null;
            }

            $novo = max(0.01, ceil(($custos['custo'] + $custos['outros'] + $fixa + $frete['valor']) / $sobra * 100) / 100);

            if (abs($novo - $preco) < 0.01 || in_array($novo, $vistos, true)) {
                return $novo;
            }

            $vistos[] = $preco;
            $preco = $novo;
        }

        return $preco;
    }

    /** O preco fecha a conta? Sobe alguns centavos se o arredondamento faltou; null se nao fechar. */
    private function conferir(float $preco, float $margem, array $custos): ?float
    {
        for ($j = 0; $j < 3; $j++) {
            $conta = $this->conta($preco, $custos);

            if (!$conta['ok'] || $conta['frete'] === null) {
                return null;
            }

            $falta = round($preco * $margem / 100, 2) - $conta['lucro'];

            if ($falta <= 0.005) {
                return $preco;
            }

            if ($falta > $preco * 0.05) {
                return null;
            }

            $preco = round($preco + max(0.01, $falta), 2);
        }

        return null;
    }

    /** @return array{ok: bool, erro?: string, valor?: float, percentual?: ?float, fixa?: ?float} */
    private function tarifa(float $preco): array
    {
        $tarifas = $this->guardado('tarifa|' . $this->categoriaId . '|' . number_format($preco, 2, '.', ''), fn () => $this->catalogo->tarifas($preco, $this->categoriaId));

        if (!$tarifas['ok']) {
            return $tarifas;
        }

        $linha = $tarifas['tarifas'][$this->tipo] ?? null;

        if ($linha === null) {
            return ['ok' => false, 'erro' => 'Tarifa indisponível para o tipo ' . (AnuncioCatalogo::TIPOS[$this->tipo] ?? $this->tipo) . '.'];
        }

        return ['ok' => true, 'valor' => $linha['tarifa'], 'percentual' => $linha['percentual'], 'fixa' => $linha['fixa']];
    }

    /** @return array{valor: ?float, texto: string, gratis: bool} */
    private function frete(float $preco): array
    {
        $obrigatorio = $preco >= self::FRETE_GRATIS_OBRIGATORIO;

        if (!$this->freteGratis && !$obrigatorio) {
            return ['valor' => 0.0, 'texto' => 'Comprador paga o frete', 'gratis' => false];
        }

        $motivo = $this->freteGratis ? 'Frete grátis' : 'Frete grátis obrigatório a partir de R$ 79';

        if ($this->medidas === null) {
            return ['valor' => null, 'texto' => $motivo . ' - informe as medidas do pacote para calcular', 'gratis' => true];
        }

        [$altura, $largura, $comprimento, $peso] = $this->medidas;
        $resposta = $this->guardado(
            'frete|' . implode('x', $this->medidas) . '|' . $this->tipo . '|' . $this->logistica . '|' . $this->condicao . '|' . number_format($preco, 2, '.', ''),
            fn () => $this->api->custoFreteGratis($this->userId, [
                'dimensions' => "{$altura}x{$largura}x{$comprimento},{$peso}",
                'item_price' => number_format($preco, 2, '.', ''),
                'listing_type_id' => $this->tipo,
                'mode' => 'me2',
                'condition' => $this->condicao,
                'logistic_type' => $this->logistica,
                'free_shipping' => 'true',
                'verbose' => 'true',
            ])
        );

        $custo = $resposta['body']['coverage']['all_country']['list_cost'] ?? null;

        if ($resposta['status'] !== 200 || !is_numeric($custo)) {
            return ['valor' => null, 'texto' => $motivo . ' - custo indisponível: ' . MercadoLivreClient::mensagemErro($resposta), 'gratis' => true];
        }

        return ['valor' => round((float) $custo, 2), 'texto' => $motivo . ' (pago por você)', 'gratis' => true];
    }

    /** Resposta guardada em memoria e em arquivo; respostas com erro nao vao pro arquivo. */
    private function guardado(string $chave, callable $buscar): array
    {
        if (isset($this->memoria[$chave])) {
            return $this->memoria[$chave];
        }

        $pasta = $this->pastaCache ?? sys_get_temp_dir() . DIRECTORY_SEPARATOR . self::PASTA_CACHE;
        $arquivo = $pasta . DIRECTORY_SEPARATOR . sha1($this->userId . '|' . $chave) . '.json';

        if (is_file($arquivo) && filemtime($arquivo) > time() - self::CACHE_TTL) {
            $lido = json_decode((string) file_get_contents($arquivo), true);

            if (is_array($lido)) {
                return $this->memoria[$chave] = $lido;
            }
        }

        $resultado = $buscar();
        $deuCerto = ($resultado['ok'] ?? null) === true || ($resultado['status'] ?? 0) === 200;

        if ($deuCerto && (is_dir($pasta) || @mkdir($pasta, 0700, true))) {
            @file_put_contents($arquivo, json_encode($resultado, JSON_UNESCAPED_UNICODE), LOCK_EX);
        }

        return $this->memoria[$chave] = $resultado;
    }
}
