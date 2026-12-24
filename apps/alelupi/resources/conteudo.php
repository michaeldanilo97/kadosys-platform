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
        8 => ['musica' => 'Olha pro Céu', 'historia' => 'Abraão e as estrelas', 'biblia' => 'Gênesis 12 a 15', 'duracao' => '3:26', 'imagem' => 'video-8.webp'],
        9 => ['musica' => 'O Mar Abriu', 'historia' => 'Moisés e o Mar Vermelho', 'biblia' => 'Êxodo 14', 'duracao' => '4:05', 'imagem' => 'video-9.webp'],
        10 => ['musica' => 'Nasceu Jesus', 'historia' => 'O nascimento de Jesus', 'biblia' => 'Lucas 2', 'duracao' => '3:44', 'imagem' => 'video-10.webp'],
        11 => ['musica' => 'Tchau Ano Velho', 'historia' => 'Recomeçar com Deus', 'biblia' => 'Lamentações 3:22-23', 'duracao' => '3:40', 'imagem' => 'video-11.webp'],
        12 => ['musica' => 'Tá na Mão', 'historia' => 'Os Dez Mandamentos', 'biblia' => 'Êxodo 20', 'duracao' => '3:14', 'imagem' => 'video-12.webp'],
        13 => ['musica' => 'Cai, Cai, Cai', 'historia' => 'As muralhas de Jericó', 'biblia' => 'Josué 6', 'duracao' => '2:27', 'imagem' => 'video-13.webp'],
        14 => ['musica' => 'Pequenininho', 'historia' => 'Davi e Golias', 'biblia' => '1 Samuel 17', 'duracao' => '2:18', 'imagem' => 'video-14.webp'],
        15 => ['musica' => 'Dança do Peixão', 'historia' => 'Jonas e o grande peixe', 'biblia' => 'Jonas 1 a 3', 'duracao' => '2:45', 'imagem' => 'video-15.webp'],
        16 => ['musica' => 'Fecha o Olhinho', 'historia' => 'Música de ninar', 'biblia' => 'Salmo 4:8', 'duracao' => '4:24', 'imagem' => 'video-16.webp'],
        17 => ['musica' => 'Dança de Davi', 'historia' => 'O rei Davi dança para Deus', 'biblia' => '2 Samuel 6', 'duracao' => '2:38', 'imagem' => 'video-17.webp'],
        18 => ['musica' => 'Devagar... Acelera', 'historia' => 'Elias e a chuva', 'biblia' => '1 Reis 18', 'duracao' => '2:39', 'imagem' => 'video-18.webp'],
        19 => ['musica' => 'A Banda do Alelupi', 'historia' => 'Louvor com instrumentos', 'biblia' => 'Salmo 150', 'duracao' => '3:29', 'imagem' => 'video-19.webp'],
        20 => ['musica' => 'O Detetive das Vogais', 'historia' => 'As vogais A E I O U', 'biblia' => 'Aprender as letras', 'duracao' => '3:20', 'imagem' => 'video-20.webp'],
        21 => ['musica' => 'Faltou a Dez', 'historia' => 'A ovelha perdida', 'biblia' => 'Lucas 15:3-7', 'duracao' => '2:36', 'imagem' => 'video-21.webp'],
        22 => ['musica' => 'Superpoder: Obedecer', 'historia' => 'Obedecer aos pais', 'biblia' => 'Efésios 6:1-3', 'duracao' => '3:18', 'imagem' => 'video-22.webp'],
        23 => ['musica' => 'O Circo da Gentileza', 'historia' => 'As palavrinhas gentis', 'biblia' => 'Efésios 4:32', 'duracao' => '3:08', 'imagem' => 'video-23.webp'],
        24 => ['musica' => 'Hoje é o Seu Dia', 'historia' => 'Parabéns para você', 'biblia' => 'Salmo 118:24', 'duracao' => '3:18', 'imagem' => 'video-24.webp'],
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
        8 => ['perguntas' => [
            ['p' => 'Como se chamava a esposa de Abraão?', 'opcoes' => [['Sara', '👩'], ['Miriã', '🥁'], ['Eva', '🍃']], 'certa' => 0, 'ref' => 'Gênesis 17:15'],
            ['p' => 'O que Deus pediu para Abraão olhar?', 'opcoes' => [['As pedras', '🪨'], ['As estrelas do céu', '⭐'], ['Os peixes', '🐟']], 'certa' => 1, 'ref' => 'Gênesis 15:5'],
            ['p' => 'O que as estrelas mostravam?', 'opcoes' => [['Quantos doces ele ia ganhar', '🍬'], ['Como a família dele ia ser grande', '👨‍👩‍👧‍👦'], ['Que ia chover', '🌧️']], 'certa' => 1, 'ref' => 'Gênesis 15:5'],
            ['p' => 'Abraão acreditou em Deus?', 'opcoes' => [['Sim, ele confiou!', '🙌'], ['Não', '🙅'], ['Ele dormiu', '😴']], 'certa' => 0, 'ref' => 'Gênesis 15:6'],
            ['p' => 'Qual era o nome do filho de Abraão e Sara?', 'opcoes' => [['Golias', '💪'], ['Isaque', '👶'], ['Jonas', '🐳']], 'certa' => 1, 'ref' => 'Gênesis 21:3'],
        ]],
        9 => ['perguntas' => [
            ['p' => 'Quem vinha correndo atrás do povo de Deus?', 'opcoes' => [['O exército do faraó', '🐎'], ['As ovelhas', '🐑'], ['Os peixes', '🐟']], 'certa' => 0, 'ref' => 'Êxodo 14:9'],
            ['p' => 'O que Moisés fez na frente do mar?', 'opcoes' => [['Nadou', '🏊'], ['Estendeu a mão', '✋'], ['Fez um barco', '⛵']], 'certa' => 1, 'ref' => 'Êxodo 14:21'],
            ['p' => 'O que aconteceu com o mar?', 'opcoes' => [['Virou gelo', '🧊'], ['Ficou cor-de-rosa', '🌸'], ['Abriu um caminho no meio', '🌊']], 'certa' => 2, 'ref' => 'Êxodo 14:21-22'],
            ['p' => 'Como estava o chão do caminho?', 'opcoes' => [['Seco', '🏜️'], ['Cheio de lama', '🟤'], ['Cheio de neve', '❄️']], 'certa' => 0, 'ref' => 'Êxodo 14:22'],
            ['p' => 'O que o povo fez depois?', 'opcoes' => [['Foi dormir', '😴'], ['Cantou para Deus', '🎶'], ['Voltou para o Egito', '🐫']], 'certa' => 1, 'ref' => 'Êxodo 15:1'],
        ]],
        10 => ['perguntas' => [
            ['p' => 'Em qual cidade Jesus nasceu?', 'opcoes' => [['Belém', '🌟'], ['Nínive', '🏙️'], ['Babel', '🗼']], 'certa' => 0, 'ref' => 'Lucas 2:4-7'],
            ['p' => 'Quem era a mãe de Jesus?', 'opcoes' => [['Sara', '👩'], ['Maria', '🥰'], ['Eva', '🍃']], 'certa' => 1, 'ref' => 'Lucas 2:5-7'],
            ['p' => 'Onde Maria colocou o bebê?', 'opcoes' => [['Numa manjedoura', '🛏️'], ['Num barco', '⛵'], ['Numa rede', '🏖️']], 'certa' => 0, 'ref' => 'Lucas 2:7'],
            ['p' => 'Para quem o anjo contou a novidade?', 'opcoes' => [['Para os marinheiros', '⚓'], ['Para os reis do Egito', '🐫'], ['Para os pastores no campo', '🐑']], 'certa' => 2, 'ref' => 'Lucas 2:8-11'],
            ['p' => 'O que os sábios seguiram para achar Jesus?', 'opcoes' => [['Uma estrela', '⭐'], ['Um mapa', '🗺️'], ['Um passarinho', '🐦']], 'certa' => 0, 'ref' => 'Mateus 2:1-2'],
        ]],
        11 => ['perguntas' => [
            ['p' => 'Quando o amor de Deus fica novinho?', 'opcoes' => [['Só no Natal', '🎄'], ['Todas as manhãs', '🌅'], ['Nunca', '🙅']], 'certa' => 1, 'ref' => 'Lamentações 3:22-23'],
            ['p' => 'Se eu briguei com um amigo, o que eu faço?', 'opcoes' => [['Peço perdão e abraço', '🤗'], ['Fico bravo para sempre', '😠'], ['Me escondo', '🙈']], 'certa' => 0, 'ref' => 'Efésios 4:32'],
            ['p' => 'Quem prometeu ficar com a gente todos os dias?', 'opcoes' => [['O sol', '☀️'], ['A lua', '🌙'], ['Jesus', '💛']], 'certa' => 2, 'ref' => 'Mateus 28:20'],
        ]],
        12 => ['perguntas' => [
            ['p' => 'Quem recebeu os Dez Mandamentos?', 'opcoes' => [['Moisés', '⛰️'], ['Noé', '🚢'], ['Jonas', '🐳']], 'certa' => 0, 'ref' => 'Êxodo 31:18'],
            ['p' => 'Onde eles foram escritos?', 'opcoes' => [['Num caderno', '📓'], ['Em pedras', '🪨'], ['Na areia', '🏖️']], 'certa' => 1, 'ref' => 'Êxodo 31:18'],
            ['p' => 'Quantos mandamentos são?', 'opcoes' => [['3', '3️⃣'], ['5', '5️⃣'], ['10', '🔟']], 'certa' => 2, 'ref' => 'Êxodo 34:28'],
            ['p' => 'Deus pediu para honrar quem?', 'opcoes' => [['O pai e a mãe', '👨‍👩‍👧'], ['Os carros', '🚗'], ['Os brinquedos', '🧸']], 'certa' => 0, 'ref' => 'Êxodo 20:12'],
            ['p' => 'Em cima de que Moisés subiu para falar com Deus?', 'opcoes' => [['Numa árvore', '🌳'], ['Num monte', '⛰️'], ['Num telhado', '🏠']], 'certa' => 1, 'ref' => 'Êxodo 19:20'],
        ]],
        13 => ['perguntas' => [
            ['p' => 'Qual cidade tinha uma muralha bem grande?', 'opcoes' => [['Jericó', '🧱'], ['Belém', '🌟'], ['Nínive', '🏙️']], 'certa' => 0, 'ref' => 'Josué 6:1-2'],
            ['p' => 'Quem era o líder do povo?', 'opcoes' => [['Golias', '💪'], ['Josué', '🧔'], ['Adão', '🍃']], 'certa' => 1, 'ref' => 'Josué 6:2'],
            ['p' => 'Por quantos dias eles deram voltas?', 'opcoes' => [['1 dia', '1️⃣'], ['7 dias', '7️⃣'], ['10 dias', '🔟']], 'certa' => 1, 'ref' => 'Josué 6:3-4'],
            ['p' => 'O que os sacerdotes tocavam?', 'opcoes' => [['Trombetas', '🎺'], ['Piano', '🎹'], ['Violão', '🎸']], 'certa' => 0, 'ref' => 'Josué 6:4'],
            ['p' => 'O que aconteceu quando o povo gritou?', 'opcoes' => [['Choveu', '🌧️'], ['A muralha caiu', '💥'], ['Todos dormiram', '😴']], 'certa' => 1, 'ref' => 'Josué 6:20'],
        ]],
        14 => ['perguntas' => [
            ['p' => 'Como se chamava o gigante?', 'opcoes' => [['Golias', '💪'], ['Pipo', '🐦'], ['Noé', '🚢']], 'certa' => 0, 'ref' => '1 Samuel 17:4'],
            ['p' => 'De quais animais Davi cuidava?', 'opcoes' => [['De peixes', '🐟'], ['De leões', '🦁'], ['De ovelhas', '🐑']], 'certa' => 2, 'ref' => '1 Samuel 17:15'],
            ['p' => 'Quantas pedras Davi pegou no riacho?', 'opcoes' => [['Uma', '1️⃣'], ['Cinco', '5️⃣'], ['Cem', '💯']], 'certa' => 1, 'ref' => '1 Samuel 17:40'],
            ['p' => 'O que Davi usou para vencer?', 'opcoes' => [['Uma funda e uma pedra', '🪨'], ['Um carro', '🚗'], ['Uma escada', '🪜']], 'certa' => 0, 'ref' => '1 Samuel 17:49-50'],
            ['p' => 'Em quem Davi confiou?', 'opcoes' => [['Na espada', '⚔️'], ['Em Deus', '🙏'], ['No gigante', '💪']], 'certa' => 1, 'ref' => '1 Samuel 17:45'],
        ]],
        15 => ['perguntas' => [
            ['p' => 'Para qual cidade Deus mandou Jonas ir?', 'opcoes' => [['Belém', '🌟'], ['Nínive', '🏙️'], ['Jericó', '🧱']], 'certa' => 1, 'ref' => 'Jonas 1:2'],
            ['p' => 'Como Jonas tentou fugir?', 'opcoes' => [['De navio', '🚢'], ['De avião', '✈️'], ['De bicicleta', '🚲']], 'certa' => 0, 'ref' => 'Jonas 1:3'],
            ['p' => 'Quem engoliu Jonas?', 'opcoes' => [['Um leão', '🦁'], ['Um passarinho', '🐦'], ['Um grande peixe', '🐳']], 'certa' => 2, 'ref' => 'Jonas 1:17'],
            ['p' => 'Quantos dias ele ficou lá dentro?', 'opcoes' => [['Três dias', '3️⃣'], ['Um dia', '1️⃣'], ['Dez dias', '🔟']], 'certa' => 0, 'ref' => 'Jonas 1:17'],
            ['p' => 'O que Jonas fez dentro do peixe?', 'opcoes' => [['Jogou bola', '⚽'], ['Orou a Deus', '🙏'], ['Pintou', '🖍️']], 'certa' => 1, 'ref' => 'Jonas 2:1'],
        ]],
        16 => ['perguntas' => [
            ['p' => 'Quem cuida de você enquanto dorme?', 'opcoes' => [['Deus', '💛'], ['Ninguém', '❌'], ['O travesseiro', '🛏️']], 'certa' => 0, 'ref' => 'Salmo 4:8'],
            ['p' => 'Deus dorme?', 'opcoes' => [['Dorme de dia', '☀️'], ['Não, Ele cuida sempre', '👀'], ['Dorme de noite', '🌙']], 'certa' => 1, 'ref' => 'Salmo 121:4'],
            ['p' => 'O que é bom fazer antes de dormir?', 'opcoes' => [['Gritar', '📢'], ['Pular na cama', '🤸'], ['Orar e agradecer', '🙏']], 'certa' => 2, 'ref' => 'Filipenses 4:6'],
        ]],
        17 => ['perguntas' => [
            ['p' => 'Quem dançou para Deus com muita alegria?', 'opcoes' => [['O rei Davi', '👑'], ['O faraó', '🐫'], ['Golias', '💪']], 'certa' => 0, 'ref' => '2 Samuel 6:14'],
            ['p' => 'O que eles estavam levando para a cidade?', 'opcoes' => [['Um bolo', '🎂'], ['A arca de Deus', '✨'], ['Um barco', '⛵']], 'certa' => 1, 'ref' => '2 Samuel 6:12'],
            ['p' => 'Que som se ouvia na festa?', 'opcoes' => [['Buzina de carro', '🚗'], ['Trovão', '⛈️'], ['Trombetas', '🎺']], 'certa' => 2, 'ref' => '2 Samuel 6:15'],
        ]],
        18 => ['perguntas' => [
            ['p' => 'Quem orou pedindo chuva?', 'opcoes' => [['Elias', '🙏'], ['Jonas', '🐳'], ['Adão', '🍃']], 'certa' => 0, 'ref' => '1 Reis 18:42'],
            ['p' => 'Quantas vezes o ajudante foi olhar o mar?', 'opcoes' => [['Duas', '2️⃣'], ['Sete', '7️⃣'], ['Dez', '🔟']], 'certa' => 1, 'ref' => '1 Reis 18:43'],
            ['p' => 'O que apareceu primeiro no céu?', 'opcoes' => [['Um arco-íris', '🌈'], ['Um avião', '✈️'], ['Uma nuvem pequenininha', '☁️']], 'certa' => 2, 'ref' => '1 Reis 18:44'],
            ['p' => 'E depois, o que aconteceu?', 'opcoes' => [['Caiu uma chuva bem forte', '🌧️'], ['Nevou', '❄️'], ['Nada', '😐']], 'certa' => 0, 'ref' => '1 Reis 18:45'],
        ]],
        19 => ['perguntas' => [
            ['p' => 'Quem deve louvar a Deus?', 'opcoes' => [['Só os adultos', '🧑'], ['Tudo o que respira', '🌬️'], ['Só os reis', '👑']], 'certa' => 1, 'ref' => 'Salmo 150:6'],
            ['p' => 'Qual instrumento está no Salmo 150?', 'opcoes' => [['A harpa', '🎶'], ['O computador', '💻'], ['A buzina', '📯']], 'certa' => 0, 'ref' => 'Salmo 150:3'],
            ['p' => 'Além de tocar, como dá para louvar?', 'opcoes' => [['Ficando bravo', '😠'], ['Dormindo', '😴'], ['Dançando', '💃']], 'certa' => 2, 'ref' => 'Salmo 150:4'],
        ]],
        20 => ['perguntas' => [
            ['p' => 'Quantas são as vogais?', 'opcoes' => [['3', '3️⃣'], ['5', '5️⃣'], ['10', '🔟']], 'certa' => 1, 'ref' => 'A, E, I, O, U'],
            ['p' => 'ABELHA começa com qual letra?', 'opcoes' => [['A', '🐝'], ['O', '🐑'], ['U', '🍇']], 'certa' => 0, 'ref' => 'A de Abelha'],
            ['p' => 'Qual destas é uma vogal?', 'opcoes' => [['B', '🅱️'], ['T', '🌴'], ['O', '⭕']], 'certa' => 2, 'ref' => 'A, E, I, O, U'],
            ['p' => 'UVA começa com qual letra?', 'opcoes' => [['E', '🐘'], ['U', '🍇'], ['I', '⛪']], 'certa' => 1, 'ref' => 'U de Uva'],
        ]],
        21 => ['perguntas' => [
            ['p' => 'O que o pastor perdeu?', 'opcoes' => [['Uma ovelha', '🐑'], ['Um chapéu', '👒'], ['Um sapato', '👟']], 'certa' => 0, 'ref' => 'Lucas 15:4'],
            ['p' => 'O que ele fez?', 'opcoes' => [['Foi dormir', '😴'], ['Foi procurar até achar', '🔦'], ['Comprou outra', '🛒']], 'certa' => 1, 'ref' => 'Lucas 15:4'],
            ['p' => 'Como ele levou a ovelhinha para casa?', 'opcoes' => [['De carro', '🚗'], ['Puxando', '🪢'], ['Nos ombros', '🤗']], 'certa' => 2, 'ref' => 'Lucas 15:5'],
            ['p' => 'Como ele ficou quando achou?', 'opcoes' => [['Muito feliz', '😄'], ['Bravo', '😠'], ['Com sono', '🥱']], 'certa' => 0, 'ref' => 'Lucas 15:5-6'],
            ['p' => 'Quem é o nosso Bom Pastor?', 'opcoes' => [['O leão', '🦁'], ['Jesus', '💛'], ['O faraó', '🐫']], 'certa' => 1, 'ref' => 'João 10:11'],
        ]],
        22 => ['perguntas' => [
            ['p' => 'Deus pede para os filhos obedecerem a quem?', 'opcoes' => [['Aos pais', '👨‍👩‍👧'], ['Ao videogame', '🎮'], ['Ao cachorro', '🐶']], 'certa' => 0, 'ref' => 'Efésios 6:1'],
            ['p' => 'Jesus, quando era menino, obedecia aos pais?', 'opcoes' => [['Não', '🙅'], ['Sim!', '👍'], ['Só no domingo', '📅']], 'certa' => 1, 'ref' => 'Lucas 2:51'],
            ['p' => 'Como é bom fazer as tarefas?', 'opcoes' => [['Reclamando', '😤'], ['Escondido', '🙈'], ['Sem reclamar', '😊']], 'certa' => 2, 'ref' => 'Filipenses 2:14'],
        ]],
        23 => ['perguntas' => [
            ['p' => 'O que a gente fala para passar?', 'opcoes' => [['Sai daí!', '😠'], ['Com licença!', '🦁'], ['Boa noite!', '🌙']], 'certa' => 1, 'ref' => 'Efésios 4:32'],
            ['p' => 'E na hora de pedir?', 'opcoes' => [['Por favor!', '🤡'], ['Me dá logo!', '😤'], ['Tchau!', '👋']], 'certa' => 0, 'ref' => 'Mateus 7:12'],
            ['p' => 'Você ganhou um presente. O que fala?', 'opcoes' => [['Só isso?', '🙄'], ['Nada', '🤐'], ['Obrigado!', '🐘']], 'certa' => 2, 'ref' => '1 Tessalonicenses 5:18'],
            ['p' => 'E quando a gente erra com um amigo?', 'opcoes' => [['Desculpa!', '🤹'], ['Foi você!', '👉'], ['Eu fujo', '🏃']], 'certa' => 0, 'ref' => 'Efésios 4:32'],
            ['p' => 'Como Deus quer que a gente seja?', 'opcoes' => [['Bravo', '😠'], ['Bondoso', '💛'], ['Bagunceiro', '🌪️']], 'certa' => 1, 'ref' => 'Efésios 4:32'],
        ]],
        24 => ['perguntas' => [
            ['p' => 'Quem fez você?', 'opcoes' => [['Deus', '💛'], ['O padeiro', '🥖'], ['Um robô', '🤖']], 'certa' => 0, 'ref' => 'Salmo 139:13-14'],
            ['p' => 'O que a gente faz no dia que Deus fez?', 'opcoes' => [['Fica triste', '😢'], ['Fica alegre!', '🎉'], ['Se esconde', '🙈']], 'certa' => 1, 'ref' => 'Salmo 118:24'],
            ['p' => 'O que falar para Deus por mais um ano de vida?', 'opcoes' => [['Obrigado!', '🙏'], ['Quero mais bolo!', '🎂'], ['Até logo', '👋']], 'certa' => 0, 'ref' => '1 Tessalonicenses 5:18'],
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

    // Desenho de cada parada no mapa (/mapa).
    'icones' => [1 => '🌍', 2 => '🍎', 3 => '🐍', 4 => '🚢', 5 => '🗼', 6 => '🧥', 7 => '🧺', 8 => '⭐', 9 => '🌊', 10 => '👶', 11 => '🎆', 12 => '✋', 13 => '🧱', 14 => '🪨', 15 => '🐳', 16 => '🌙', 17 => '👑', 18 => '🌧️', 19 => '🥁', 20 => '🕵️', 21 => '🐑', 22 => '🦸', 23 => '🎪', 24 => '🎂'],

    // Meu amiguinho (/cantinho/amiguinho): o desenho de cada chave fica em public/assets/js/amiguinho-arte.js.
    'amiguinho' => [
        'especies' => ['leao' => 'Leãozinho', 'ovelha' => 'Ovelhinha', 'elefante' => 'Elefantinho', 'passaro' => 'Passarinho', 'cachorro' => 'Cachorrinho', 'gato' => 'Gatinho', 'coelho' => 'Coelhinho', 'dino' => 'Dininho'],
        'cores' => ['laranja', 'rosa', 'amarelo', 'verde', 'azul', 'roxo', 'branco', 'marrom'],
        'cuidados' => ['comida', 'banho', 'sono', 'alegria', 'dentes'],
        // Cada roupa: [nome, estrelas necessarias, nivel necessario]. Zero e zero = liberada desde o comeco.
        'roupas' => [
            'cabeca' => [
                'laco' => ['Laço', 0, 0],
                'bone' => ['Boné', 0, 0],
                'festa' => ['Chapéu de festa', 0, 0],
                'gorro' => ['Gorro de Natal', 0, 0],
                'flores' => ['Coroa de flores', 0, 2],
                'fones' => ['Fones de ouvido', 12, 0],
                'cowboy' => ['Chapéu de detetive', 20, 0],
                'coroa' => ['Coroa de rei', 35, 0],
                'cartola' => ['Cartola do circo', 0, 5],
                'antenas' => ['Antenas de estrela', 0, 8],
            ],
            'rosto' => [
                'redondo' => ['Óculos redondos', 0, 0],
                'nariz' => ['Nariz de palhaço', 0, 0],
                'sol' => ['Óculos de sol', 6, 0],
                'estrelas' => ['Óculos de estrela', 0, 3],
                'mascara' => ['Máscara de herói', 24, 0],
                'bigode' => ['Bigode', 0, 6],
            ],
            'corpo' => [
                'camiseta' => ['Camiseta', 0, 0],
                'listrada' => ['Blusa listrada', 0, 0],
                'vestido' => ['Vestido', 0, 0],
                'pijama' => ['Pijama', 0, 0],
                'macacao' => ['Macacão', 9, 0],
                'palhaco' => ['Roupa de palhaço', 15, 0],
                'capachuva' => ['Capa de chuva', 0, 4],
                'heroi' => ['Super-herói', 30, 0],
                'tunica' => ['Túnica colorida de José', 45, 0],
                'terno' => ['Terno chique', 0, 7],
            ],
            'costas' => [
                'mochila' => ['Mochila', 0, 0],
                'balao' => ['Balão', 0, 2],
                'capa' => ['Capa de herói', 18, 0],
                'asas' => ['Asas', 40, 0],
            ],
            'pes' => [
                'tenis' => ['Tênis', 0, 0],
                'botas' => ['Botas', 0, 0],
                'pantufa' => ['Pantufas', 0, 3],
                'patins' => ['Patins', 27, 0],
            ],
            'mao' => [
                'flor' => ['Flor', 0, 0],
                'pirulito' => ['Pirulito', 0, 2],
                'varinha' => ['Varinha mágica', 10, 0],
                'violao' => ['Violão', 21, 0],
                'guardachuva' => ['Guarda-chuva', 0, 5],
                'trofeu' => ['Troféu', 60, 0],
            ],
            'cena' => [
                'estrelas' => ['Quarto de estrelas', 0, 0],
                'nuvens' => ['Quarto de nuvens', 0, 0],
                'circo' => ['Quarto do circo', 15, 0],
                'mar' => ['Quarto do mar', 25, 0],
                'arcoiris' => ['Quarto arco-íris', 0, 4],
            ],
        ],
    ],

    // Frase do dia: a ideia do versiculo em palavras de crianca (nao e a citacao da Biblia) e a referencia.
    'frases' => [
        ['Deus fez você de um jeito muito especial!', 'Salmo 139:14'],
        ['Deus cuida de você como um pastor cuida das ovelhas.', 'Salmo 23:1'],
        ['Não precisa ter medo: Deus está com você!', 'Isaías 41:10'],
        ['Deus ama você muito, muito, muito!', 'João 3:16'],
        ['Seja bondoso com todo mundo hoje.', 'Efésios 4:32'],
        ['Tudo o que respira pode cantar para Deus!', 'Salmo 150:6'],
        ['Agradeça por tudo: pela comida, pela casa e pelos amigos.', '1 Tessalonicenses 5:18'],
        ['Com a força que Deus dá, você consegue!', 'Filipenses 4:13'],
        ['Hoje é um dia que Deus fez. Vamos ficar alegres!', 'Salmo 118:24'],
        ['Jesus gosta das crianças bem pertinho dele.', 'Marcos 10:14'],
        ['Conte para Deus tudo o que você sente.', '1 Pedro 5:7'],
        ['Um amigo de verdade ama sempre.', 'Provérbios 17:17'],
        ['Falar com carinho deixa o coração quentinho.', 'Provérbios 16:24'],
        ['Deus ouve quando você ora.', '1 João 5:14'],
        ['Obedecer aos pais deixa Deus feliz.', 'Colossenses 3:20'],
        ['A Palavra de Deus é como uma luz no caminho.', 'Salmo 119:105'],
        ['Faça para os outros o que você gosta que façam para você.', 'Mateus 7:12'],
        ['Deus nunca dorme: Ele cuida de você o tempo todo.', 'Salmo 121:3-4'],
        ['O amor é paciente e bondoso.', '1 Coríntios 13:4'],
        ['Você pode brilhar como uma luz, fazendo o bem!', 'Mateus 5:16'],
        ['O amor de Deus é novinho a cada manhã.', 'Lamentações 3:22-23'],
        ['Deus fez o céu, a terra e o mar. Olha que lindo!', 'Gênesis 1:1'],
        ['Seja forte e corajoso!', 'Josué 1:9'],
        ['Dividir com alegria é muito bom!', '2 Coríntios 9:7'],
        ['Quando você está triste, Deus fica pertinho.', 'Salmo 34:18'],
        ['Dois amigos juntos se ajudam melhor.', 'Eclesiastes 4:9-10'],
        ['Jesus está com você todos os dias!', 'Mateus 28:20'],
        ['Confie em Deus de todo o coração.', 'Provérbios 3:5'],
        ['Em paz eu deito e durmo, porque Deus me protege.', 'Salmo 4:8'],
        ['Deus sabe até quantos fios de cabelo você tem!', 'Lucas 12:7'],
        ['Cante para Deus uma música nova!', 'Salmo 96:1'],
    ],

    // Brincadeiras abertas (/brincar), sem precisar entrar. As estrelas so ficam guardadas para quem entrou no cantinho.
    'brincadeiras' => [
        'corrida' => ['nome' => 'Corre, turma!', 'emoji' => '🏃', 'cor' => '#1FA8FF', 'dica' => 'Pule as pedras e pegue as letras A, L, E, L, U, P, I!'],
        'cartao' => ['nome' => 'Fazer cartão', 'emoji' => '💌', 'cor' => '#FF3B5C', 'dica' => 'Faça um cartão com a turma e mande para quem você ama!'],
        'estudio' => ['nome' => 'Estúdio de adesivos', 'emoji' => '🎨', 'cor' => '#FF8A00', 'dica' => 'Monte a sua cena com a turma e salve a imagem!'],
        'banda' => ['nome' => 'Banda do Alelupi', 'emoji' => '🎹', 'cor' => '#A24BFF', 'dica' => 'Toque as teclas coloridas ou siga as luzinhas para tocar uma música!'],
        'bolo' => ['nome' => 'Bolo de aniversário', 'emoji' => '🎂', 'cor' => '#FF5CC0', 'dica' => 'Escolha quantos anos você faz e assopre as velinhas!'],
        'ovelhas' => ['nome' => 'Cadê as ovelhas?', 'emoji' => '🐑', 'cor' => '#2ECC52', 'dica' => 'Ache as 10 ovelhas. A última está bem escondida!'],
        'vogais' => ['nome' => 'Detetive das vogais', 'emoji' => '🔎', 'cor' => '#1FA8FF', 'dica' => 'Que letrinha está faltando no começo da palavra?'],
        'estatua' => ['nome' => 'Estátua!', 'emoji' => '🕺', 'cor' => '#FF8A00', 'dica' => 'Dance com a música. Quando ela parar, não toque em nada!'],
        'repete' => ['nome' => 'Repete comigo', 'emoji' => '🎶', 'cor' => '#FF3B5C', 'dica' => 'Olhe quem canta e repita na mesma ordem.'],
        'baloes' => ['nome' => 'Estoura balão', 'emoji' => '🎈', 'cor' => '#19BFBF', 'dica' => 'Estoure só os balões da cor que o Alelupi pedir!'],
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
        'amiguinho' => ['nome' => 'Meu amiguinho', 'emoji' => '🐾', 'cor' => '#FF5CC0', 'pronto' => true, 'url' => '/cantinho/amiguinho'],
        'quiz' => ['nome' => 'Quiz da Bíblia', 'emoji' => '❓', 'cor' => '#FF3B5C', 'pronto' => true, 'url' => '/cantinho/quiz'],
        'memoria' => ['nome' => 'Jogo da memória', 'emoji' => '🧠', 'cor' => '#1FA8FF', 'pronto' => true, 'url' => '/cantinho/memoria'],
        'pintar' => ['nome' => 'Pintar desenhos', 'emoji' => '🖍️', 'cor' => '#2ECC52', 'pronto' => true, 'url' => '/cantinho/pintar'],
        'quebra' => ['nome' => 'Quebra-cabeça', 'emoji' => '🧩', 'cor' => '#FF8A00', 'pronto' => true, 'url' => '/cantinho/quebra-cabeca'],
    ],
];
