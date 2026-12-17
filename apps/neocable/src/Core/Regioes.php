<?php

declare(strict_types=1);

namespace Neo\Core;

/**
 * Regioes do IBGE pela UF do cliente (a coluna "Regiao" dos relatorios do
 * UNO vem vazia). EX = cliente no exterior.
 */
final class Regioes
{
    public const POR_UF = [
        'AC' => 'Norte', 'AP' => 'Norte', 'AM' => 'Norte', 'PA' => 'Norte', 'RO' => 'Norte', 'RR' => 'Norte', 'TO' => 'Norte',
        'AL' => 'Nordeste', 'BA' => 'Nordeste', 'CE' => 'Nordeste', 'MA' => 'Nordeste', 'PB' => 'Nordeste', 'PE' => 'Nordeste',
        'PI' => 'Nordeste', 'RN' => 'Nordeste', 'SE' => 'Nordeste',
        'DF' => 'Centro-Oeste', 'GO' => 'Centro-Oeste', 'MT' => 'Centro-Oeste', 'MS' => 'Centro-Oeste',
        'ES' => 'Sudeste', 'MG' => 'Sudeste', 'RJ' => 'Sudeste', 'SP' => 'Sudeste',
        'PR' => 'Sul', 'RS' => 'Sul', 'SC' => 'Sul',
        'EX' => 'Exterior',
    ];

    public const NOMES = ['Norte', 'Nordeste', 'Centro-Oeste', 'Sudeste', 'Sul', 'Exterior'];

    /** Expressao SQL: regiao da UF da coluna $coluna ('Sem UF' se vazia ou desconhecida). */
    public static function sql(string $coluna): string
    {
        $casos = '';

        foreach (self::POR_UF as $uf => $regiao) {
            $casos .= " WHEN '$uf' THEN '$regiao'";
        }

        return "(CASE UPPER($coluna)$casos ELSE 'Sem UF' END)";
    }
}
