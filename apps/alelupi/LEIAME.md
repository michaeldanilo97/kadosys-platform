# Alelupi - site do canal (alelupi.com.br)

Site infantil do canal **Alelupi - A Bíblia em música**: vídeos do canal, Turma do Alelupi,
página para pais e igrejas e a área das crianças (login de figurinhas, quiz e jogo da memória).

PHP 8.3 puro, sem banco para criar: os perfis ficam em SQLite (`storage/alelupi.sqlite`,
criado sozinho, fora do Git e fora da pasta pública).

## Publicar no cPanel
1. Git Version Control → Update from Remote → Deploy HEAD Commit (como os outros apps).
2. Domínios → alelupi.com.br → Gerenciar → raiz do documento: `/public_html/apps/alelupi/public`.
3. SSL/TLS Status → rodar AutoSSL para alelupi.com.br; depois ativar "Force HTTPS Redirect".

A pasta `apps/alelupi/storage` precisa poder ser gravada pelo PHP (o padrão do cPanel já permite).

## Vídeos do YouTube
O site lê o feed público oficial do canal (`@CANAL-ALELUPI`, em `config/app.php`) e guarda a
lista por 60 minutos. Vídeos e Shorts novos aparecem sozinhos; o site liga cada vídeo à
história pelo nome da música no título. Se o YouTube não responder, mostra a última lista
ou os vídeos cadastrados em `resources/conteudo.php`.

Para trocar algo só no servidor (contatos, ID do canal), crie `config/app.local.php`:
```php
<?php return ['contato' => ['email' => 'contato@alelupi.com.br'], 'youtube' => ['canal_id' => 'UC...']];
```

## Contato e painel de mensagens

- A página `/contato` recebe mensagens de empresas, igrejas, escolas e imprensa.
  Elas ficam guardadas no banco do site (`storage/alelupi.sqlite`).
- Para ler as mensagens, abra `https://alelupi.com.br/admin`. Na primeira vez, o
  site pede uma senha (mínimo 10 caracteres) e mostra uma linha cifrada. Crie o
  arquivo `config/app.local.php` no servidor com essa linha. A senha em si não
  fica guardada em lugar nenhum.
- Para receber um aviso por e-mail a cada mensagem nova, e mostrar os contatos
  diretos na página, preencha no mesmo arquivo:

```php
<?php
return [
    'admin'   => ['senha_hash' => '...linha gerada em /admin...'],
    'contato' => ['email' => 'contato@alelupi.com.br', 'whatsapp' => '5511999999999',
                  'instagram' => 'https://instagram.com/...', 'tiktok' => ''],
];
```

- Proteções: campo escondido contra robôs, tempo mínimo para enviar, no máximo 5
  mensagens por hora do mesmo endereço, e o painel bloqueia por 15 minutos depois
  de 5 senhas erradas.

## Conteúdo (resources/conteudo.php)
- `turma`: personagens. `videos`: histórias do canal (número, música, história, Bíblia).
- `quizzes`: perguntas de cada história, com a referência bíblica.
- `jogos`: cartões da área das crianças (`pronto => false` mostra "Em breve!").

## Jogos do Cantinho

- **Quiz** (um por vídeo), **Jogo da memória** (fácil e difícil).
- **Pintar desenhos**: os desenhos ficam em `resources/desenhos/*.svg`. Cada parte
  que pode ser pintada tem `class="p"`. Para criar um desenho novo, copie um
  arquivo, troque as formas e cadastre a chave em `desenhos` no `conteudo.php`. A
  pintura fica salva no próprio aparelho e pode ser baixada como imagem.
- **Quebra-cabeça**: usa as imagens dos vídeos, fácil (6 peças) ou difícil (12 peças).

## Brincadeiras abertas (`/brincar`)

Dez brincadeiras sem precisar entrar: corrida, cartão, estúdio de adesivos, banda, bolo de aniversário, ovelhas, detetive das
vogais, estátua, repete comigo e estoura balão. Ficam em `brincadeiras` no `conteudo.php`
(nome, cor, dica) e em `public/assets/js/brincar.js` (o jogo, `JOGOS.<chave>`);
as maiores ficam em `oficina.js`. Cartões e cenas são feitos no aparelho e nada é enviado. Quem está
no cantinho guarda até 3 estrelas em cada uma.

## Meu amiguinho (`/cantinho/amiguinho`)

Cada criança escolhe um bichinho, dá nome e cuida dele: comida, banho, dentes, sono, brincar
e roupas. Fica na tabela `amiguinhos` (criada sozinha no SQLite). As vontades caem devagar e
nunca zeram: ele sente saudade, mas não adoece nem some. Lista de bichos e roupas em
`amiguinho` no `conteudo.php`; o desenho de cada um em `public/assets/js/amiguinho-arte.js`.

## Vozes (`public/assets/voz`)

O site só toca falas gravadas (MP3), nunca a voz do aparelho. O nome do arquivo é o resumo
FNV-1a do texto em minúsculas, sem pontuação, e `lista.js` tem todos eles. **Frase nova fica
muda até ser gravada**; o teste avisa quais faltam no conteúdo. Voz gerada com o modelo
Supertonic (Supertone).

## Mapa (`/mapa`)

Uma parada por vídeo de `videos`, com o desenho de `icones`. Vídeo novo no `conteudo.php`
precisa de um ícone com o mesmo número. As histórias assistidas ficam só no aparelho.

## Caixa mágica (botão do Alelupi no canto)

- **Fundos**: automático, dia, noite, Natal, mar, doces e arco-íris. No automático, o site
  fica de Natal de 1/12 a 6/1, vira noite das 19h às 6h e é dia no resto (`tema.js`).
- **Ponteiro do mouse**: imagens em `public/assets/img/cursor/` (`nome.png` e `nome-toque.png`,
  48x48) e as regras em `magia.css`.
- **Estrelas escondidas**: uma em cada página do menu. Quem acha todas ganha a varinha
  dourada e o fundo arco-íris.
- Som e efeitos podem ser desligados. As escolhas ficam só no aparelho (localStorage).
- Digitar "alelupi" no teclado faz uma festa.

## Recadinho e contagem do início

A frase do dia sai de `frases` no `conteudo.php` (texto em palavras de criança, não é
citação, com a referência). A contagem mostra a próxima data especial (`src/Datas.php`).

## Privacidade (ECA / LGPD)
A criança cria o cantinho só com apelido, personagem e senha de 4 figurinhas (cifrada),
com autorização de um adulto. Não há nome, e-mail, idade nem foto. Bloqueio de 15 min
depois de 5 erros no mesmo apelido. O cantinho pode ser apagado pelo adulto a qualquer hora.
Vídeos tocam por youtube-nocookie.com, só quando alguém toca para assistir.

## Testes
`php tests/run.php`
