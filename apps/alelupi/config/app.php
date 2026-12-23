<?php

declare(strict_types=1);

/*
| Configuracao do site Alelupi (alelupi.com.br).
| Para mudar algo so no servidor, crie config/app.local.php devolvendo um
| array com as chaves a trocar (ele nao vai para o Git).
*/

return [
    'nome' => 'Alelupi',
    'frase' => 'A Bíblia em música',
    'slogan' => 'Pequenos aprendizes, grandes princípios',
    'url' => 'https://alelupi.com.br',
    'timezone' => 'America/Sao_Paulo',
    'debug' => false,

    'youtube' => [
        'handle' => '@CANAL-ALELUPI',
        // ID do canal (comeca com UC). Vazio: o site descobre sozinho pelo @ do canal.
        'canal_id' => '',
        // Minutos que a lista de videos fica guardada antes de consultar o YouTube de novo.
        'cache_minutos' => 60,
    ],

    // Contatos mostrados na pagina "Para pais e igrejas". Vazio = nao aparece.
    'contato' => [
        'email' => '',
        'whatsapp' => '',
        'instagram' => '',
        'tiktok' => '',
    ],
];
