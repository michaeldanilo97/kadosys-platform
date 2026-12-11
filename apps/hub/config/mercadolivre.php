<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Integracao com o Mercado Livre - KADOSYS Hub
|--------------------------------------------------------------------------
|
| Credenciais do APLICATIVO da Kadosys registrado no portal de
| desenvolvedores do Mercado Livre (https://developers.mercadolivre.com.br
| > "Minhas aplicacoes" > "Criar aplicacao"). Nao confundir com as
| credenciais do Mercado Pago (config/mercadopago.php), que so cobram a
| assinatura da propria loja com a Kadosys.
|
| Cada loja cliente conecta a PROPRIA conta de vendedor do Mercado Livre
| via OAuth (botao "Conectar conta" em Dashboard > Contas Mercado Livre):
| o vendedor autoriza no site do Mercado Livre e volta pra
| ML_REDIRECT_URI com um "code", trocado aqui por access_token +
| refresh_token (salvos criptografados em ml_contas, ver
| Hub\Core\Cripto).
|
| Na criacao do aplicativo no portal do Mercado Livre:
|   - "URI de redirect": https://hub.kadosys.com.br/dashboard/mercadolivre/callback
|     (tem que ser EXATAMENTE igual a ML_REDIRECT_URI, com https).
|   - Escopos: leitura + escrita ("read", "write") e "offline_access"
|     (sem offline_access o Mercado Livre nao devolve refresh_token e a
|     conexao cai em 6 horas).
|   - Topicos de notificacao: ainda nao usados nesta fase.
|
| Variaveis esperadas (cPanel > MultiPHP INI Editor ou equivalente):
|   ML_CLIENT_ID      - "App ID" do aplicativo.
|   ML_CLIENT_SECRET  - "Secret Key" do aplicativo.
|   ML_REDIRECT_URI   - opcional; padrao: APP_URL + /dashboard/mercadolivre/callback.
|
| Alternativa sem variavel de ambiente: crie "config/mercadolivre.local.php"
| (mesma pasta deste arquivo) direto no servidor - por FTP ou pelo
| "Gerenciador de Arquivos" do cPanel, nunca pelo Git (esta no
| .gitignore) - retornando um array com as mesmas chaves abaixo:
|
|   <?php
|   return [
|       'client_id' => '1234567890123456',
|       'client_secret' => '...',
|   ];
|
| Sem client_id/client_secret configurados, o botao "Conectar conta" fica
| desativado com um aviso (ver MercadoLivreClient::configurado()).
|
*/

$local = __DIR__ . '/mercadolivre.local.php';
$overrides = is_file($local) ? require $local : [];

$appUrl = rtrim((string) (getenv('APP_URL') ?: ''), '/');

return [
    'client_id' => (string) ($overrides['client_id'] ?? (getenv('ML_CLIENT_ID') ?: '')),
    'client_secret' => (string) ($overrides['client_secret'] ?? (getenv('ML_CLIENT_SECRET') ?: '')),
    'redirect_uri' => (string) ($overrides['redirect_uri'] ?? (getenv('ML_REDIRECT_URI') ?: ($appUrl !== '' ? $appUrl . '/dashboard/mercadolivre/callback' : ''))),
    // Enderecos oficiais - so mudam em teste local (servidor falso que
    // imita a API, sem precisar de uma conta real de vendedor).
    'auth_url' => rtrim((string) ($overrides['auth_url'] ?? (getenv('ML_AUTH_URL') ?: 'https://auth.mercadolivre.com.br')), '/'),
    'api_url' => rtrim((string) ($overrides['api_url'] ?? (getenv('ML_API_URL') ?: 'https://api.mercadolibre.com')), '/'),
];
