<?php

declare(strict_types=1);

/*
| Conteudo do site: Turma do Alelupi, videos do canal e quizzes.
| Para incluir um video novo, acrescente o numero em 'videos' (o site liga
| o video do YouTube a historia pelo nome da musica no titulo) e, se quiser,
| um quiz com o mesmo numero em 'quizzes'.
| Em cada pergunta, 'certa' e a posicao (comecando em 0) da resposta certa;
| no jogo as opcoes aparecem embaralhadas.
*/

return [
    'turma' => [
        'alelupi' => ['nome' => 'Alelupi', 'quem' => 'O mascote, um livrinho falante', 'aparencia' => 'Livro branco aberto, capa roxa, marcador vermelho, sapatos vermelhos e uma baqueta com bolinha rosa', 'letra' => null, 'cor' => '#A24BFF', 'img' => 'alelupi', 'fala' => 'Oi! Eu sou o Alelupi, o livrinho falante!'],
        'ari' => ['nome' => 'Ari', 'quem' => 'Leão', 'aparencia' => 'Laranja, juba vermelha', 'letra' => 'A', 'cor' => '#FF3B5C', 'img' => 'ari', 'fala' => 'Oi! Eu sou o Ari, o leão!'],
        'lele' => ['nome' => 'Lelê', 'quem' => 'Ovelhinha', 'aparencia' => 'Branca e fofinha, laço rosa na cabeça', 'letra' => 'Le', 'cor' => '#FF8A00', 'img' => 'lele', 'fala' => 'Oi! Eu sou a Lelê, a ovelhinha!'],
        'luna' => ['nome' => 'Luna', 'quem' => 'Elefanta', 'aparencia' => 'Lilás, orelhas cor-de-rosa por dentro', 'letra' => 'Lu', 'cor' => '#2ECC52', 'img' => 'luna', 'fala' => 'Oi! Eu sou a Luna, a elefanta!'],
        'pipo' => ['nome' => 'Pipo', 'quem' => 'Passarinho', 'aparencia' => 'Azul, bico laranja, topete', 'letra' => 'Pi', 'cor' => '#A24BFF', 'img' => 'pipo', 'fala' => 'Oi! Eu sou o Pipo, o passarinho!'],
    ],

    // 'youtube' (opcional): id do video, para tocar aqui mesmo quando o feed do canal nao responder.
    'videos' => [
        1 => ['musica' => 'Olha Só o que Deus Fez', 'historia' => 'A Criação', 'biblia' => 'Gênesis 1', 'duracao' => '3:08', 'imagem' => 'video-1.webp'],
        2 => ['musica' => 'No Jardim do Éden', 'historia' => 'Adão e Eva', 'biblia' => 'Gênesis 2', 'duracao' => '2:52', 'imagem' => 'video-2.webp'],
        3 => ['musica' => 'Tampa o Ouvido', 'historia' => 'A serpente no jardim', 'biblia' => 'Gênesis 3', 'duracao' => '3:37', 'imagem' => 'video-3.webp'],
        4 => ['musica' => 'Turma do Noé', 'historia' => 'A Arca de Noé', 'biblia' => 'Gênesis 6 a 9', 'duracao' => '3:10', 'imagem' => 'video-4.webp'],
        5 => ['musica' => 'Põe Mais Um!', 'historia' => 'A Torre de Babel', 'biblia' => 'Gênesis 11', 'duracao' => '2:55', 'imagem' => 'video-5.webp'],
        6 => ['musica' => 'Estátua do Alelupi', 'historia' => 'José e o casaco colorido', 'biblia' => 'Gênesis 37 a 45', 'duracao' => '3:15', 'imagem' => 'video-6.webp'],
        7 => ['musica' => 'Cadê o Bebê? Achou!', 'historia' => 'Moisés no cestinho', 'biblia' => 'Êxodo 2:1-10', 'duracao' => '3:29', 'imagem' => 'video-7.webp'],
    ],

    'quizzes' => [
        1 => ['perguntas' => [
            ['p' => 'Quem criou o céu e a terra?', 'opcoes' => [['Deus', '✨'], ['O leão', '🦁'], ['O passarinho', '🐦']], 'certa' => 0, 'ref' => 'Gênesis 1:1'],
            ['p' => 'No primeiro dia, Deus disse: “Haja…”', 'opcoes' => [['Luz', '💡'], ['Chuva', '🌧️'], ['Bolo', '🎂']], 'certa' => 0, 'ref' => 'Gênesis 1:3'],
            ['p' => 'Em quantos dias Deus fez tudo?', 'opcoes' => [['3 dias', '3️⃣'], ['6 dias', '6️⃣'], ['10 dias', '🔟']], 'certa' => 1, 'ref' => 'Gênesis 1:31'],
            ['p' => 'O que Deus achou de tudo o que fez?', 'opcoes' => [['Feio', '😖'], ['Muito bom', '😍'], ['Chato', '😴']], 'certa' => 1, 'ref' => 'Gênesis 1:31'],
            ['p' => 'Quem Deus fez parecido com Ele?', 'opcoes' => [['As pessoas', '👨‍👩‍👧'], ['As estrelas', '⭐'], ['Os peixes', '🐟']], 'certa' => 0, 'ref' => 'Gênesis 1:27'],
        ]],
        2 => ['perguntas' => [
            ['p' => 'Qual era o nome do primeiro homem?', 'opcoes' => [['Noé', '🚢'], ['Adão', '🧔'], ['Moisés', '👶']], 'certa' => 1, 'ref' => 'Gênesis 2:19'],
            ['p' => 'Onde Deus colocou Adão para morar?', 'opcoes' => [['Num jardim', '🌳'], ['Numa arca', '🚢'], ['Numa torre', '🗼']], 'certa' => 0, 'ref' => 'Gênesis 2:8'],
            ['p' => 'Adão deu nome para quem?', 'opcoes' => [['Para os carros', '🚗'], ['Para os animais', '🐘'], ['Para as nuvens', '☁️']], 'certa' => 1, 'ref' => 'Gênesis 2:19-20'],
            ['p' => 'Quem Deus fez para ser a companheira de Adão?', 'opcoes' => [['Eva', '👩'], ['Uma ovelha', '🐑'], ['Uma pomba', '🕊️']], 'certa' => 0, 'ref' => 'Gênesis 2:22'],
        ]],
        3 => ['perguntas' => [
            ['p' => 'Quem enganou Eva no jardim?', 'opcoes' => [['A ovelhinha', '🐑'], ['A serpente', '🐍'], ['O passarinho', '🐦']], 'certa' => 1, 'ref' => 'Gênesis 3:13'],
            ['p' => 'Deus disse para não comer o fruto de qual árvore?', 'opcoes' => [['Da árvore do conhecimento do bem e do mal', '🌳'], ['Da bananeira', '🍌'], ['Do coqueiro', '🥥']], 'certa' => 0, 'ref' => 'Gênesis 2:17'],
            ['p' => 'Depois de desobedecer, o que Adão e Eva fizeram?', 'opcoes' => [['Fizeram uma festa', '🎉'], ['Se esconderam de Deus', '🙈'], ['Foram nadar', '🏊']], 'certa' => 1, 'ref' => 'Gênesis 3:8'],
            ['p' => 'O que Deus fez para vestir Adão e Eva?', 'opcoes' => [['Roupas de pele', '🧥'], ['Roupas de papel', '📄'], ['Nada', '❌']], 'certa' => 0, 'ref' => 'Gênesis 3:21'],
        ]],
        4 => ['perguntas' => [
            ['p' => 'O que Deus pediu para Noé construir?', 'opcoes' => [['Uma torre', '🗼'], ['Uma arca', '🚢'], ['Um castelo', '🏰']], 'certa' => 1, 'ref' => 'Gênesis 6:14'],
            ['p' => 'Como os animais entraram na arca?', 'opcoes' => [['De dois em dois', '🦒🦒'], ['Um só', '🦒'], ['Nenhum entrou', '🚫']], 'certa' => 0, 'ref' => 'Gênesis 7:9'],
            ['p' => 'Quantos dias e noites choveu?', 'opcoes' => [['7', '7️⃣'], ['40', '🌧️'], ['1', '1️⃣']], 'certa' => 1, 'ref' => 'Gênesis 7:12'],
            ['p' => 'Que ave voltou com uma folha de oliveira no bico?', 'opcoes' => [['A pomba', '🕊️'], ['O pato', '🦆'], ['A coruja', '🦉']], 'certa' => 0, 'ref' => 'Gênesis 8:11'],
            ['p' => 'O que Deus colocou nas nuvens como sinal da promessa?', 'opcoes' => [['Um foguete', '🚀'], ['O arco-íris', '🌈'], ['Uma bola', '⚽']], 'certa' => 1, 'ref' => 'Gênesis 9:13'],
        ]],
        5 => ['perguntas' => [
            ['p' => 'O que as pessoas quiseram construir?', 'opcoes' => [['Uma torre até o céu', '🗼'], ['Um barco', '⛵'], ['Um balanço', '🎠']], 'certa' => 0, 'ref' => 'Gênesis 11:4'],
            ['p' => 'Com que elas fizeram a construção?', 'opcoes' => [['Com tijolos', '🧱'], ['Com doces', '🍬'], ['Com nuvens', '☁️']], 'certa' => 0, 'ref' => 'Gênesis 11:3'],
            ['p' => 'O que Deus fez com a língua das pessoas?', 'opcoes' => [['Deixou todas iguais', '🗣️'], ['Misturou: cada um falava diferente', '🔀'], ['Tirou a voz', '🤐']], 'certa' => 1, 'ref' => 'Gênesis 11:7'],
            ['p' => 'Como ficou chamado aquele lugar?', 'opcoes' => [['Éden', '🌳'], ['Babel', '🗼'], ['Egito', '🐫']], 'certa' => 1, 'ref' => 'Gênesis 11:9'],
        ]],
        6 => ['perguntas' => [
            ['p' => 'Quem era o pai de José?', 'opcoes' => [['Jacó', '👴'], ['Noé', '🚢'], ['Adão', '🧔']], 'certa' => 0, 'ref' => 'Gênesis 37:3'],
            ['p' => 'O que o pai deu para José?', 'opcoes' => [['Um casaco colorido', '🧥'], ['Uma bicicleta', '🚲'], ['Um barco', '⛵']], 'certa' => 0, 'ref' => 'Gênesis 37:3'],
            ['p' => 'Para qual lugar José foi levado?', 'opcoes' => [['Para o Egito', '🐫'], ['Para o Éden', '🌳'], ['Para a arca', '🚢']], 'certa' => 0, 'ref' => 'Gênesis 37:28'],
            ['p' => 'O que José guardou para os anos de fome?', 'opcoes' => [['Brinquedos', '🧸'], ['Comida', '🌾'], ['Pedras', '🪨']], 'certa' => 1, 'ref' => 'Gênesis 41:48-49'],
            ['p' => 'No final, o que José fez com os irmãos?', 'opcoes' => [['Perdoou e abraçou', '🤗'], ['Brigou', '😠'], ['Foi embora', '🚶']], 'certa' => 0, 'ref' => 'Gênesis 45:15'],
        ]],
        7 => ['perguntas' => [
            ['p' => 'Onde a mãe colocou o bebê Moisés?', 'opcoes' => [['Num cestinho', '🧺'], ['Numa caixa de sapato', '👟'], ['Num carrinho', '🛒']], 'certa' => 0, 'ref' => 'Êxodo 2:3'],
            ['p' => 'Onde ficou o cestinho?', 'opcoes' => [['No meio da rua', '🛣️'], ['No rio, entre os juncos', '🌊'], ['Em cima da árvore', '🌳']], 'certa' => 1, 'ref' => 'Êxodo 2:3'],
            ['p' => 'Quem ficou olhando o cestinho de longe?', 'opcoes' => [['A irmã dele', '👧'], ['Um leão', '🦁'], ['Ninguém', '❌']], 'certa' => 0, 'ref' => 'Êxodo 2:4'],
            ['p' => 'Quem achou o bebê?', 'opcoes' => [['A filha do faraó', '👸'], ['Um pescador', '🎣'], ['Um passarinho', '🐦']], 'certa' => 0, 'ref' => 'Êxodo 2:5-6'],
            ['p' => 'O nome Moisés quer dizer…', 'opcoes' => [['Tirado das águas', '💧'], ['Menino do bolo', '🎂'], ['Rei do mar', '🌊']], 'certa' => 0, 'ref' => 'Êxodo 2:10'],
        ]],
    ],

    // Desenhos para pintar: arquivo resources/desenhos/<chave>.svg (areas com class="p").
    'desenhos' => [
        'criacao' => ['nome' => 'A Criação', 'video' => 1],
        'arca' => ['nome' => 'A Arca de Noé', 'video' => 4],
        'arcoiris' => ['nome' => 'O arco-íris da promessa', 'video' => 4],
        'babel' => ['nome' => 'A Torre de Babel', 'video' => 5],
        'moises' => ['nome' => 'Moisés no cestinho', 'video' => 7],
        'ovelha' => ['nome' => 'Ovelhinha no campo', 'video' => null],
    ],

    // Assuntos do formulario de contato.
    'assuntos' => [
        'parceria' => 'Parceria ou patrocínio',
        'igreja' => 'Igreja, escola ou ministério infantil',
        'licenciamento' => 'Licenciamento e produtos',
        'imprensa' => 'Imprensa',
        'outro' => 'Outro assunto',
    ],

    // Jogos da area das criancas. 'pronto' => false aparece como "em breve".
    'jogos' => [
        'quiz' => ['nome' => 'Quiz da Bíblia', 'emoji' => '❓', 'cor' => '#FF3B5C', 'pronto' => true, 'url' => '/cantinho/quiz'],
        'memoria' => ['nome' => 'Jogo da memória', 'emoji' => '🧠', 'cor' => '#1FA8FF', 'pronto' => true, 'url' => '/cantinho/memoria'],
        'pintar' => ['nome' => 'Pintar desenhos', 'emoji' => '🖍️', 'cor' => '#2ECC52', 'pronto' => true, 'url' => '/cantinho/pintar'],
        'quebra' => ['nome' => 'Quebra-cabeça', 'emoji' => '🧩', 'cor' => '#FF8A00', 'pronto' => true, 'url' => '/cantinho/quebra-cabeca'],
    ],
];
