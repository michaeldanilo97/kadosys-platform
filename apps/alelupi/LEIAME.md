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
ou os 7 vídeos cadastrados em `resources/conteudo.php`.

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
- **Quebra-cabeça**: usa as imagens dos 7 vídeos, fácil (6 peças) ou difícil (12 peças).

## Privacidade (ECA / LGPD)
A criança cria o cantinho só com apelido, personagem e senha de 4 figurinhas (cifrada),
com autorização de um adulto. Não há nome, e-mail, idade nem foto. Bloqueio de 15 min
depois de 5 erros no mesmo apelido. O cantinho pode ser apagado pelo adulto a qualquer hora.
Vídeos tocam por youtube-nocookie.com, só quando alguém toca para assistir.

## Testes
`php tests/run.php`
