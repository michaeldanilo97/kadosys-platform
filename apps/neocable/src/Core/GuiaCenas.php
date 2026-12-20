<?php

declare(strict_types=1);

namespace Neo\Core;

/**
 * Conteudo do Guia de aplicacao dos cabos: cada cena e uma aplicacao
 * (onde e como o cabo e instalado), com passos interativos e um quiz.
 *
 * Textos de orientacao geral para o vendedor. Especificacao de cada
 * produto (bitola, isolacao, tensao) vem sempre da descricao cadastrada;
 * a escolha final em obra e do projeto/norma da distribuidora.
 *
 * Passo:
 *  - tipo: info | clique (alvo) | escolha (opcoes) | explorar (alvos)
 *  - camera: [x, y, largura, altura] do viewBox (cena base 1200x600)
 *  - foco: ids destacados; estado: classes ligadas na cena ("grupo:valor" troca o valor do grupo)
 */
final class GuiaCenas
{
    public const CENAS = [
        'ramal' => [
            'titulo' => 'Ramal de ligação',
            'subtitulo' => 'Cabo multiplexado: do poste até a casa',
            'cor' => '#F59E0B',
            'icone' => '🏠',
            'resumo' => 'Liga a rede de baixa tensão do poste ao padrão de entrada do cliente. Fases isoladas torcidas em volta do neutro.',
            'passos' => [
                ['tipo' => 'info', 'camera' => [0, 40, 720, 360], 'foco' => ['rede_bt'], 'estado' => [],
                    'titulo' => 'A rede secundária', 'texto' => 'No poste passa a rede secundária, de baixa tensão. É dela que sai a energia para casas e comércios da rua.'],
                ['tipo' => 'info', 'camera' => [0, 0, 1200, 600], 'foco' => ['ramal'], 'estado' => ['cabo-on'],
                    'titulo' => 'O ramal de ligação', 'texto' => 'O trecho de cabo que vai da rede do poste até o ponto de entrega do cliente é o ramal de ligação. Nele se usa o cabo multiplexado: fases isoladas torcidas em volta de um neutro.'],
                ['tipo' => 'clique', 'camera' => [420, 280, 300, 150], 'foco' => [], 'estado' => ['cabo-on', 'zoom-cabo'], 'alvo' => 'neutro',
                    'titulo' => 'Missão: ache o neutro', 'texto' => 'Clique no condutor que sustenta o peso do cabo.',
                    'dica' => 'É o condutor que fica no centro da torção, com os fios de alumínio aparentes.',
                    'acerto' => 'Isso! O neutro funciona como mensageiro: é ele que fica preso nas ancoragens e segura o peso. As fases isoladas vão torcidas em volta dele.',
                    'erros' => ['fase' => 'Essa é uma fase: o condutor de alumínio com isolação preta. A fase leva a energia, mas não é ela que sustenta o cabo.']],
                ['tipo' => 'escolha', 'camera' => [0, 0, 1200, 600], 'foco' => ['ramal'], 'estado' => ['cabo-on'],
                    'titulo' => 'Monte o ramal', 'texto' => 'Este cliente é bifásico: precisa de 2 fases e o neutro. Qual multiplexado atende?',
                    'opcoes' => [
                        ['texto' => 'Duplex', 'detalhe' => '1 fase + neutro', 'certo' => false, 'explica' => 'O duplex tem só 1 fase: atende ligação monofásica.'],
                        ['texto' => 'Triplex', 'detalhe' => '2 fases + neutro', 'certo' => true, 'explica' => 'Certo! Triplex = 2 fases + neutro, para ligação bifásica.', 'estado' => 'fases:2'],
                        ['texto' => 'Quadruplex', 'detalhe' => '3 fases + neutro', 'certo' => false, 'explica' => 'O quadruplex tem 3 fases: é para ligação trifásica.'],
                    ]],
                ['tipo' => 'escolha', 'camera' => [0, 0, 1200, 600], 'foco' => ['corte'], 'estado' => ['cabo-on', 'mostra-corte'],
                    'titulo' => 'Leia a descrição', 'texto' => 'Na descrição "Cabo Triplex 2x1x10+10mm² AL - XLPE - Neutro Nú", o que significa o "+10"?',
                    'opcoes' => [
                        ['texto' => 'O neutro de 10 mm²', 'certo' => true, 'explica' => 'Isso: 2x1x10 são 2 fases de 10 mm² e +10 é o neutro de 10 mm². AL = alumínio; XLPE é a isolação das fases.'],
                        ['texto' => 'Uma terceira fase', 'certo' => false, 'explica' => 'Não: as fases estão no "2x1x10" (duas fases de 10 mm²). O número depois do "+" é o neutro.'],
                        ['texto' => 'A espessura da isolação', 'certo' => false, 'explica' => 'Não: a isolação aparece pelo nome do material (PE, XLPE). O número depois do "+" é a bitola do neutro.'],
                    ]],
                ['tipo' => 'info', 'camera' => [600, 180, 600, 300], 'foco' => ['ancoragem_casa', 'medidor'], 'estado' => ['cabo-on', 'energia', 'luz-on'],
                    'titulo' => 'Chegou na casa', 'texto' => 'Na casa o cabo é ancorado pelo neutro e as fases seguem até o padrão de entrada, onde fica o medidor. Do medidor em diante é a instalação do cliente. Energia ligada! 💡'],
            ],
            'quiz' => [
                ['p' => 'Qual condutor do multiplexado sustenta o peso do ramal?', 'o' => ['O neutro (mensageiro)', 'A fase mais grossa', 'A isolação'], 'c' => 0,
                    'e' => 'O neutro é preso nas ancoragens e sustenta o conjunto.'],
                ['p' => 'Cliente trifásico (3 fases + neutro). Qual multiplexado?', 'o' => ['Duplex', 'Triplex', 'Quadruplex'], 'c' => 2,
                    'e' => 'Quadruplex = 3 fases + neutro.'],
                ['p' => 'Em "3x1x16+16 mm²", quantas fases o cabo tem?', 'o' => ['1', '3', '4'], 'c' => 1,
                    'e' => '3x1x16 = três fases de 16 mm²; +16 é o neutro.'],
            ],
        ],
        'rede_nua' => [
            'titulo' => 'Rede convencional com cabo nu',
            'subtitulo' => 'CA, CAA, CAL e ACAR na distribuição',
            'cor' => '#94A3B8',
            'icone' => '⚡',
            'resumo' => 'Condutores sem cobertura apoiados em isoladores na cruzeta. Quem isola é o ar e os isoladores.',
            'passos' => [
                ['tipo' => 'info', 'camera' => [0, 0, 1200, 600], 'foco' => ['cruzetas'], 'estado' => [],
                    'titulo' => 'Rede convencional', 'texto' => 'Na rede convencional de distribuição, três condutores nus ficam apoiados em isoladores, presos na cruzeta de cada poste.'],
                ['tipo' => 'clique', 'camera' => [420, 30, 360, 180], 'foco' => [], 'estado' => [], 'alvo' => 'isolador',
                    'titulo' => 'Missão: o que isola?', 'texto' => 'O cabo nu não tem cobertura. Clique no que isola o cabo do poste.',
                    'dica' => 'São as peças brancas em cima da cruzeta, onde o cabo se apoia.',
                    'acerto' => 'Isso! Na rede nua quem isola são os isoladores e o ar: por isso os cabos ficam afastados entre si e das pessoas.',
                    'erros' => ['cabo' => 'Esse é o próprio cabo nu: ele não tem nenhuma cobertura.', 'cruzeta' => 'Essa é a cruzeta: a peça que segura os isoladores no poste.', 'poste' => 'Esse é o poste. O que separa o cabo dele fica em cima da cruzeta.']],
                ['tipo' => 'explorar', 'camera' => [0, 0, 1200, 600], 'foco' => ['corte'], 'estado' => ['mostra-corte'], 'alvos' => ['tipo_ca', 'tipo_caa', 'tipo_cal', 'tipo_acar'],
                    'titulo' => 'Por dentro de cada cabo', 'texto' => 'Toque nos quatro cortes para ver a diferença entre eles.',
                    'textos' => [
                        'tipo_ca' => 'CA: todo de alumínio. Leve e bom condutor.',
                        'tipo_caa' => 'CAA: alumínio com alma de aço no centro. O aço dá mais resistência mecânica, para vãos maiores e mais tração.',
                        'tipo_cal' => 'CAL: feito de liga de alumínio, mais resistente que o alumínio puro, sem aço.',
                        'tipo_acar' => 'ACAR: alumínio reforçado com fios de liga de alumínio. Combina condução e resistência, sem aço.',
                    ]],
                ['tipo' => 'escolha', 'camera' => [300, 60, 900, 450], 'foco' => ['vao_rio'], 'estado' => [],
                    'titulo' => 'Travessia do rio', 'texto' => 'Este vão atravessa o rio: é longo e o cabo fica muito tracionado. Entre estes, qual foi feito para mais resistência mecânica?',
                    'opcoes' => [
                        ['texto' => 'CA', 'certo' => false, 'explica' => 'O CA é todo de alumínio: leve, mas com menos resistência mecânica.'],
                        ['texto' => 'CAA', 'certo' => true, 'explica' => 'Isso! A alma de aço do CAA aguenta mais tração. Lembre: quem define o cabo de cada trecho é o projeto da distribuidora.', 'estado' => 'vao:ok'],
                    ]],
                ['tipo' => 'info', 'camera' => [0, 40, 760, 380], 'foco' => ['arvore'], 'estado' => ['vao:ok'],
                    'titulo' => 'Cuidado com as árvores', 'texto' => 'O cabo nu não pode encostar em galhos: a rede convencional precisa de faixa livre e poda. Em ruas muito arborizadas as distribuidoras costumam usar a rede compacta, com cabo coberto.'],
                ['tipo' => 'info', 'camera' => [0, 0, 1200, 600], 'foco' => [], 'estado' => ['vao:ok', 'mostra-nomes'],
                    'titulo' => 'Nome e bitola', 'texto' => 'Os cabos nus costumam ter um nome-código por bitola (ex.: COCHIN, GARIBALDI) e a bitola em MCM ou AWG. Na dúvida, procure o código aqui no guia: a descrição cadastrada traz o tipo e a bitola.'],
            ],
            'quiz' => [
                ['p' => 'O que dá resistência mecânica extra ao CAA?', 'o' => ['A cobertura preta', 'A alma de aço', 'O isolador'], 'c' => 1, 'e' => 'CAA = alumínio com alma de aço.'],
                ['p' => 'Na rede convencional, o que isola o cabo nu do poste?', 'o' => ['A cobertura do cabo', 'Os isoladores e o ar', 'O neutro'], 'c' => 1, 'e' => 'O cabo nu não tem cobertura: isolam os isoladores e a distância (ar).'],
                ['p' => 'Qual destes não tem aço?', 'o' => ['CAA', 'CAL', 'Nenhum dos dois'], 'c' => 1, 'e' => 'O CAL é de liga de alumínio, sem aço.'],
            ],
        ],
        'compacta' => [
            'titulo' => 'Rede compacta (protegida)',
            'subtitulo' => 'Cabo coberto 15, 25 e 35 kV',
            'cor' => '#14B8A6',
            'icone' => '🌳',
            'resumo' => 'Fases com cabo coberto, juntas em espaçadores e penduradas num mensageiro de aço. Usada em ruas arborizadas.',
            'passos' => [
                ['tipo' => 'info', 'camera' => [0, 0, 1200, 600], 'foco' => ['fases_cobertas'], 'estado' => [],
                    'titulo' => 'Rede compacta', 'texto' => 'Na rede compacta, as três fases usam cabo coberto, ficam próximas umas das outras e penduradas num cabo mensageiro de aço.'],
                ['tipo' => 'clique', 'camera' => [380, 60, 400, 200], 'foco' => [], 'estado' => [], 'alvo' => 'espacador',
                    'titulo' => 'Missão: o espaçador', 'texto' => 'Clique na peça que mantém as fases separadas ao longo do vão.',
                    'dica' => 'É a peça em forma de losango, repetida ao longo da rede.',
                    'acerto' => 'Isso! O espaçador mantém a distância entre as fases e as prende ao mensageiro.',
                    'erros' => ['fase' => 'Essa é uma fase com cabo coberto.', 'mensageiro' => 'Esse é o mensageiro. A peça que separa as fases fica pendurada nele.']],
                ['tipo' => 'clique', 'camera' => [380, 60, 400, 200], 'foco' => [], 'estado' => [], 'alvo' => 'mensageiro',
                    'titulo' => 'Missão: quem segura tudo?', 'texto' => 'Agora clique no cabo que sustenta o peso de todo o conjunto.',
                    'dica' => 'É o cabo fino e escuro, por cima de todos.',
                    'acerto' => 'Isso! O mensageiro de aço sustenta o conjunto: os cabos cobertos ficam pendurados nele pelos espaçadores.',
                    'erros' => ['fase' => 'Essa é uma fase: ela fica pendurada, não sustenta o peso.', 'espacador' => 'Esse é o espaçador. Quem segura o peso está acima dele.']],
                ['tipo' => 'info', 'camera' => [520, 40, 680, 340], 'foco' => ['arvore2'], 'estado' => ['galho-toca'],
                    'titulo' => 'Encostou um galho', 'texto' => 'A cobertura reduz os desligamentos quando um galho encosta de vez em quando na rede. Por isso a rede compacta é a escolha comum em ruas arborizadas.'],
                ['tipo' => 'escolha', 'camera' => [520, 40, 680, 340], 'foco' => [], 'estado' => ['galho-toca'],
                    'titulo' => 'Segurança', 'texto' => 'Então uma pessoa pode encostar no cabo coberto?',
                    'opcoes' => [
                        ['texto' => 'Pode, ele é isolado', 'certo' => false, 'explica' => 'Não! Cabo coberto NÃO é cabo isolado. A cobertura protege contra contatos eventuais da rede, não protege pessoas.'],
                        ['texto' => 'Não, coberto não é isolado', 'certo' => true, 'explica' => 'Exato. A cobertura não garante isolamento para contato de pessoas: a rede continua perigosa como qualquer rede de média tensão.'],
                    ]],
                ['tipo' => 'escolha', 'camera' => [0, 0, 1200, 600], 'foco' => ['placa_tensao'], 'estado' => ['mostra-placa'],
                    'titulo' => 'Classe de tensão', 'texto' => 'A rede desta distribuidora é de 13,8 kV. Qual classe de cabo coberto?',
                    'opcoes' => [
                        ['texto' => '15 kV', 'certo' => true, 'explica' => 'Isso! Rede de 13,8 kV usa classe 15 kV. Do mesmo jeito: 23 kV usa classe 25 kV e 34,5 kV usa classe 35 kV.', 'estado' => 'classe:15'],
                        ['texto' => '25 kV', 'certo' => false, 'explica' => 'A classe 25 kV é para redes de 23 kV. Para 13,8 kV a classe é 15 kV.'],
                        ['texto' => '35 kV', 'certo' => false, 'explica' => 'A classe 35 kV é para redes de 34,5 kV. Para 13,8 kV a classe é 15 kV.'],
                    ]],
            ],
            'quiz' => [
                ['p' => 'Na rede compacta, quem sustenta o peso?', 'o' => ['As fases cobertas', 'O mensageiro de aço', 'Os espaçadores'], 'c' => 1, 'e' => 'Os espaçadores penduram as fases no mensageiro, que sustenta tudo.'],
                ['p' => 'Rede de 34,5 kV: qual classe de cabo coberto?', 'o' => ['15 kV', '25 kV', '35 kV'], 'c' => 2, 'e' => '34,5 kV usa classe 35 kV.'],
                ['p' => 'Cabo coberto é o mesmo que cabo isolado?', 'o' => ['Sim', 'Não'], 'c' => 1, 'e' => 'Não: a cobertura não protege pessoas.'],
            ],
        ],
        'solar' => [
            'titulo' => 'Energia solar',
            'subtitulo' => 'Cabo flexível solar no lado CC',
            'cor' => '#EAB308',
            'icone' => '☀️',
            'resumo' => 'Liga os módulos fotovoltaicos entre si e leva a corrente contínua até o inversor.',
            'passos' => [
                ['tipo' => 'info', 'camera' => [0, 0, 1200, 600], 'foco' => ['paineis'], 'estado' => ['sol-on'],
                    'titulo' => 'Os módulos', 'texto' => 'Os módulos fotovoltaicos no telhado transformam a luz do sol em energia elétrica em corrente contínua (CC).'],
                ['tipo' => 'info', 'camera' => [0, 0, 1200, 600], 'foco' => ['cabos_cc'], 'estado' => ['sol-on', 'cc-on'],
                    'titulo' => 'O cabo solar', 'texto' => 'O cabo flexível solar liga os módulos entre si e leva a energia até o inversor: é o lado de corrente contínua do sistema (o positivo e o negativo).'],
                ['tipo' => 'clique', 'camera' => [480, 170, 640, 320], 'foco' => [], 'estado' => ['sol-on', 'cc-on'], 'alvo' => 'inversor',
                    'titulo' => 'Missão: o inversor', 'texto' => 'Clique no equipamento que transforma a corrente contínua em corrente alternada.',
                    'dica' => 'É a caixa na parede onde chegam os cabos do telhado.',
                    'acerto' => 'Isso! O inversor converte a CC em corrente alternada (CA), que é a usada na casa e na rede.',
                    'erros' => ['quadro' => 'Esse é o quadro/medidor: ele recebe a energia já em CA, depois do inversor.', 'painel' => 'Esse é um módulo: ele gera a CC.']],
                ['tipo' => 'info', 'camera' => [0, 0, 1200, 600], 'foco' => ['cabos_cc'], 'estado' => ['sol-on', 'cc-on', 'ca-on'],
                    'titulo' => 'Por que um cabo próprio?', 'texto' => 'No telhado o cabo fica exposto ao sol, ao calor e à chuva, e precisa dobrar bem na montagem. Por isso existe o cabo solar, próprio para CC. Confira a tensão na descrição do produto (ex.: 1,8 kV CC).'],
                ['tipo' => 'escolha', 'camera' => [0, 0, 1200, 600], 'foco' => [], 'estado' => ['sol-on', 'cc-on', 'ca-on'],
                    'titulo' => 'Onde vai?', 'texto' => 'Em qual trecho entra o cabo flexível solar?',
                    'opcoes' => [
                        ['texto' => 'Dos módulos até o inversor', 'certo' => true, 'explica' => 'Isso: o lado CC, entre os módulos e o inversor.'],
                        ['texto' => 'Do poste até a casa', 'certo' => false, 'explica' => 'Do poste até a casa é o ramal de ligação: lá se usa o cabo multiplexado.'],
                        ['texto' => 'Na rede da rua', 'certo' => false, 'explica' => 'A rede da rua usa cabos nus, cobertos ou multiplexados, não o cabo solar.'],
                    ]],
            ],
            'quiz' => [
                ['p' => 'O que o inversor faz?', 'o' => ['Converte CC em CA', 'Guarda energia', 'Mede o consumo'], 'c' => 0, 'e' => 'O inversor converte a corrente contínua dos módulos em corrente alternada.'],
                ['p' => 'Os módulos solares geram corrente…', 'o' => ['Alternada (CA)', 'Contínua (CC)'], 'c' => 1, 'e' => 'Os módulos geram CC; por isso o cabo solar é para CC.'],
            ],
        ],
        'bt_isolado' => [
            'titulo' => 'Baixa tensão isolada',
            'subtitulo' => 'Flexível e singelo em quadros e alimentadores',
            'cor' => '#3B82F6',
            'icone' => '🔌',
            'resumo' => 'Cabos isolados de baixa tensão que ligam transformador, quadros e equipamentos.',
            'passos' => [
                ['tipo' => 'info', 'camera' => [0, 0, 1200, 600], 'foco' => ['alimentador'], 'estado' => ['bt-on'],
                    'titulo' => 'Do transformador ao quadro', 'texto' => 'Cabos isolados de baixa tensão levam a energia do transformador até os quadros e dos quadros até os equipamentos.'],
                ['tipo' => 'explorar', 'camera' => [0, 0, 1200, 600], 'foco' => ['corte'], 'estado' => ['bt-on', 'mostra-corte'], 'alvos' => ['corte_flex', 'corte_rigido'],
                    'titulo' => 'Flexível × rígido', 'texto' => 'Toque nos dois cortes para comparar.',
                    'textos' => [
                        'corte_flex' => 'Flexível: muitos fios bem finos. Dobra com facilidade, ajuda em curvas apertadas, painéis e ligações de transformadores.',
                        'corte_rigido' => 'Menos fios e mais grossos: o cabo fica mais firme e precisa de curvas mais abertas.',
                    ]],
                ['tipo' => 'clique', 'camera' => [360, 110, 560, 280], 'foco' => [], 'estado' => ['bt-on'], 'alvo' => 'curva',
                    'titulo' => 'Missão: a curva apertada', 'texto' => 'Clique no trecho em que o cabo faz a curva mais fechada para entrar no painel.',
                    'dica' => 'Procure o cabo fazendo um "S" na entrada do quadro.',
                    'acerto' => 'Isso! Em curvas assim o cabo flexível facilita muito a montagem.',
                    'erros' => ['reto' => 'Esse trecho é reto, dentro da eletrocalha. A curva apertada fica na entrada do quadro.']],
                ['tipo' => 'info', 'camera' => [0, 0, 1200, 600], 'foco' => ['singelos'], 'estado' => ['bt-on'],
                    'titulo' => 'Singelo', 'texto' => 'Singelo é o cabo de um condutor só, com sua isolação: em um circuito vai um cabo por fase e um para o neutro. A descrição traz o material (ex.: AL = alumínio), a bitola e a isolação (ex.: XLPE).'],
                ['tipo' => 'escolha', 'camera' => [0, 0, 1200, 600], 'foco' => [], 'estado' => ['bt-on'],
                    'titulo' => 'Qual oferecer?', 'texto' => 'O cliente vai montar um painel com pouco espaço e muitas curvas. Qual cabo facilita a montagem?',
                    'opcoes' => [
                        ['texto' => 'Flexível', 'certo' => true, 'explica' => 'Isso: os fios finos deixam o cabo maleável nas curvas. Confira a bitola e a tensão na descrição do produto.'],
                        ['texto' => 'Cabo nu', 'certo' => false, 'explica' => 'O cabo nu não tem isolação: é para redes aéreas em isoladores, não para dentro de painéis.'],
                    ]],
            ],
            'quiz' => [
                ['p' => 'O que deixa o cabo flexível mais maleável?', 'o' => ['Isolação mais grossa', 'Muitos fios bem finos', 'Alma de aço'], 'c' => 1, 'e' => 'Muitos fios finos = cabo que dobra com facilidade.'],
                ['p' => 'Singelo é um cabo com…', 'o' => ['Um condutor só, isolado', 'Três fases torcidas', 'Fios nus'], 'c' => 0, 'e' => 'Singelo = um condutor isolado por cabo.'],
            ],
        ],
    ];

    public static function existe(?string $cena): bool
    {
        return $cena !== null && isset(self::CENAS[$cena]);
    }

    /** Classe CSS de um estado ("grupo:valor" vira "grupo-valor"). */
    public static function classe(string $estado): string
    {
        return str_replace(':', '-', $estado);
    }

    /** Estado com tudo ligado (miniatura da cena). */
    public static function estadoFinal(string $id): string
    {
        $grupos = [];

        foreach (self::CENAS[$id]['passos'] as $p) {
            $lista = $p['estado'];
            foreach ($p['opcoes'] ?? [] as $o) {
                if (!empty($o['certo']) && isset($o['estado'])) {
                    $lista[] = $o['estado'];
                }
            }
            foreach ($lista as $e) {
                $grupos[explode(':', $e)[0]] = self::classe($e);
            }
        }

        unset($grupos['mostra-corte'], $grupos['zoom-cabo']);

        return implode(' ', $grupos);
    }

    /** Desafio geral: perguntas de todas as cenas, com a cena de origem. */
    public static function desafio(): array
    {
        $todas = [];

        foreach (self::CENAS as $id => $c) {
            foreach ($c['quiz'] as $q) {
                $todas[] = $q + ['cena' => $id];
            }
        }

        return $todas;
    }
}
