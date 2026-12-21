<?php

declare(strict_types=1);

namespace Neo\Core;

/**
 * Categorias de aplicacao do cabo (onde ele e usado). Cada familia e ligada
 * a uma categoria pelo gestor; a categoria aponta as linhas do catalogo que
 * a atendem e, quando existe, a animacao (cena) que mostra a instalacao.
 *
 * Os ids das categorias que tem cena sao os mesmos ids das cenas, para que
 * os vinculos gravados antes (guia_familias.cena) continuem valendo.
 */
final class GuiaCategorias
{
    public const CATEGORIAS = [
        'rede_secundaria' => [
            'titulo' => 'Rede secundária de distribuição (BT)',
            'curto' => 'Rede secundária',
            'icone' => '🏙️',
            'cor' => '#F97316',
            'cena' => null,
            'resumo' => 'Rede aérea de baixa tensão que segue de poste em poste nas ruas, a partir do transformador. Nas distribuidoras usa o multiplexado de bitolas maiores.',
            'texto' => [
                'É a rede de baixa tensão (127/220 V ou 220/380 V, conforme a região) que corre pelos postes da rua e alimenta os ramais das casas e comércios.',
                'O site da Neocable indica os multiplexados para "redes aéreas de baixa tensão, incluindo circuitos secundários de distribuição de energia".',
                'Nas distribuidoras, a rede secundária usa o multiplexado de bitolas maiores (o "multiplexado grosso", geralmente 70 mm², 120 mm² ou superiores), e não o dos ramais de casas comuns. A bitola de cada trecho é definida pelo projeto e pelo padrão da distribuidora.',
            ],
            'linhas' => ['multiplexados'],
        ],
        'ramal' => [
            'titulo' => 'Ramal de ligação / entrada de serviço',
            'curto' => 'Ramal de ligação',
            'icone' => '🏠',
            'cor' => '#F59E0B',
            'cena' => 'ramal',
            'resumo' => 'Trecho que leva a energia da rede secundária, no poste, até o padrão de entrada do cliente. Usa multiplexado duplex, triplex ou quadruplex.',
            'texto' => [
                'O ramal de ligação sai da rede secundária no poste e vai até o ponto de entrega do consumidor.',
                'O site da Neocable indica os multiplexados para "entradas de serviço e ligação de consumidores".',
                'O número de fases do cliente define o multiplexado: duplex (1 fase + neutro), triplex (2 fases + neutro) ou quadruplex (3 fases + neutro).',
            ],
            'linhas' => ['multiplexados'],
        ],
        'compacta' => [
            'titulo' => 'Rede compacta protegida (média tensão)',
            'curto' => 'Rede compacta',
            'icone' => '🌳',
            'cor' => '#0EA5E9',
            'cena' => 'compacta',
            'resumo' => 'Rede primária de 15, 25 ou 35 kV com cabo coberto e espaçadores. Fases mais próximas, menos desligamentos por galhos e menos podas.',
            'texto' => [
                'Os cabos protegidos são indicados pelo site "para redes aéreas compactas de distribuição primária em áreas urbanas, arborizadas e costeiras".',
                'A cobertura permite reduzir o espaçamento entre fases com espaçadores e tolera contatos eventuais com vegetação.',
                'Camada simples (XLPE), dupla (XLPE + HDPE ou semicondutora + XLPE) ou tripla (semicondutora + XLPE + HDPE). A tripla camada é indicada pelo site para alta continuidade de serviço, zonas costeiras e poluição severa.',
            ],
            'linhas' => ['protegido-camada-simples', 'protegido-dupla-xlpe-hdpe', 'protegido-dupla-semicondutora-35kv', 'protegido-tripla-camada'],
        ],
        'rede_nua' => [
            'titulo' => 'Rede aérea com cabo nu (distribuição e transmissão)',
            'curto' => 'Rede com cabo nu',
            'icone' => '⚡',
            'cor' => '#64748B',
            'cena' => 'rede_nua',
            'resumo' => 'Cabos sem cobertura em redes aéreas de distribuição e linhas de transmissão. A escolha entre CA, CAA, CAL, ACAR e CALA depende do vão e do esforço mecânico.',
            'texto' => [
                'CA: vãos curtos, sem exigência de alta resistência mecânica. CAA (alma de aço): vãos longos e condições severas.',
                'CAL (liga 6201 ou 1120): resistência mecânica e à corrosão, litoral, poluição, usinas solares e eólicas. ACAR: alta condutividade com reforço de liga 6201.',
                'CALA: liga 6201 com alma de aço, para grandes vãos onde não dá para colocar estruturas intermediárias.',
            ],
            'linhas' => ['nu-ca', 'nu-caa', 'nu-cal-6201', 'nu-cal-1120', 'nu-acar', 'nu-cala'],
        ],
        'solar' => [
            'titulo' => 'Usina fotovoltaica (corrente contínua)',
            'curto' => 'Fotovoltaico',
            'icone' => '☀️',
            'cor' => '#EAB308',
            'cena' => 'solar',
            'resumo' => 'Circuitos em corrente contínua (CC) da usina solar: ligação dos módulos e da string-box ao inversor.',
            'texto' => [
                'Os cabos flexíveis solares (1,8 kVcc, 6 a 25 mm²) fazem a ligação dos módulos fotovoltaicos em corrente contínua.',
                'O singelo fotovoltaico XLPE + ST7 (1,8 kVcc) é usado principalmente na ligação da string-box ao inversor e pode ser enterrado.',
                'Depois do inversor a energia passa a ser alternada (CA) e segue por cabos de baixa ou média tensão.',
            ],
            'linhas' => ['flexivel-solar', 'singelo-fotovoltaico-st7'],
        ],
        'bt_isolado' => [
            'titulo' => 'Instalações de baixa tensão (quadros e alimentadores)',
            'curto' => 'Instalações BT',
            'icone' => '🏭',
            'cor' => '#8B5CF6',
            'cena' => 'bt_isolado',
            'resumo' => 'Alimentação de quadros, máquinas e prédios em até 1 kV: em eletrodutos, calhas, bandejas, leitos ou enterrado.',
            'texto' => [
                'Singelo XLPE: instalações fixas ao ar livre, em dutos, calhas e bandejas. XLPE + PVC: protege da umidade e pode ser enterrado direto.',
                'HEPR + ST8 e Neoflex Atox: coberturas livres de halogênio, para locais com muitas pessoas (data centers, shoppings, centros logísticos).',
                'Neoflex (classe 5): flexível, faz curvas fechadas e facilita a montagem de painéis.',
            ],
            'linhas' => ['singelo-xlpe', 'singelo-xlpe-pvc', 'singelo-hepr-st8', 'flexivel-neoflex', 'flexivel-neoflex-atox'],
        ],
    ];

    public static function existe(?string $id): bool
    {
        return $id !== null && isset(self::CATEGORIAS[$id]);
    }

    /** Categorias que atendem uma linha do catalogo. */
    public static function daLinha(string $slug): array
    {
        return array_keys(array_filter(self::CATEGORIAS, static fn ($c) => in_array($slug, $c['linhas'], true)));
    }
}
