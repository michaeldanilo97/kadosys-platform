<?php

declare(strict_types=1);

/*
| Rotas - NeoCable Intelligence
|
| Toda rota interna tem AuthMiddleware e a permissao exigida ("perm:..."
| ou "gestor"), checadas no backend. Todo POST exige o token CSRF
| (verificado no Router).
*/

use Neo\Controllers\ApresentacaoController;
use Neo\Controllers\AssistenteController;
use Neo\Controllers\AuthController;
use Neo\Controllers\BiController;
use Neo\Controllers\AvisoController;
use Neo\Controllers\CalendarioController;
use Neo\Controllers\ChatController;
use Neo\Controllers\EquipeController;
use Neo\Controllers\LinkPublicoController;
use Neo\Controllers\MarketingController;
use Neo\Controllers\MetaController;
use Neo\Controllers\VitrineController;
use Neo\Controllers\TarefaController;
use Neo\Controllers\ClienteController;
use Neo\Controllers\ConcessionariaController;
use Neo\Controllers\FamiliaController;
use Neo\Controllers\GrupoController;
use Neo\Controllers\GuiaController;
use Neo\Controllers\ImportacaoController;
use Neo\Controllers\InteligenciaController;
use Neo\Controllers\PendenciaController;
use Neo\Controllers\PrecoController;
use Neo\Controllers\PropostaController;
use Neo\Controllers\TabelaPrecoController;
use Neo\Controllers\ProdutoController;
use Neo\Controllers\InstalacaoController;
use Neo\Controllers\PainelController;
use Neo\Controllers\PerfilController;
use Neo\Controllers\ResumoController;
use Neo\Controllers\ArquivosController;
use Neo\Controllers\TvController;
use Neo\Controllers\UsuarioController;
use Neo\Core\Menu;
use Neo\Core\Middleware\AuthMiddleware;
use Neo\Core\Middleware\GuestMiddleware;

/** @var Neo\Core\Router $router */

$router->get('/', [AuthController::class, 'inicio']);

// Acesso
$router->get('/login', [AuthController::class, 'mostrarLogin'], [GuestMiddleware::class]);
$router->post('/login', [AuthController::class, 'login'], [GuestMiddleware::class]);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/esqueci-senha', [AuthController::class, 'mostrarEsqueci'], [GuestMiddleware::class]);
$router->post('/esqueci-senha', [AuthController::class, 'enviarEsqueci'], [GuestMiddleware::class]);
$router->get('/redefinir-senha/{token}', [AuthController::class, 'mostrarRedefinir'], [GuestMiddleware::class]);
$router->post('/redefinir-senha/{token}', [AuthController::class, 'redefinir'], [GuestMiddleware::class]);
$router->get('/instalacao', [InstalacaoController::class, 'mostrar']);
$router->post('/instalacao', [InstalacaoController::class, 'instalar']);

// Painel
$router->get('/painel', [PainelController::class, 'index'], [AuthMiddleware::class]);
$router->get('/noticias', [PainelController::class, 'noticias'], [AuthMiddleware::class]);
// Neozin (assistente) e tutorial
$router->post('/assistente', [AssistenteController::class, 'perguntar'], [AuthMiddleware::class]);
$router->post('/assistente/tutorial-visto', [AssistenteController::class, 'tutorialVisto'], [AuthMiddleware::class]);
$router->get('/perfil', [PerfilController::class, 'mostrar'], [AuthMiddleware::class]);
$router->post('/perfil/senha', [PerfilController::class, 'trocarSenha'], [AuthMiddleware::class]);
$router->post('/perfil', [PerfilController::class, 'salvar'], [AuthMiddleware::class]);
$router->post('/perfil/foto', [PerfilController::class, 'enviarFoto'], [AuthMiddleware::class]);
$router->post('/perfil/foto/remover', [PerfilController::class, 'removerFoto'], [AuthMiddleware::class]);

// --- Equipe: bate-papo, tarefas, calendario e pessoas (todo usuario logado) ---
$logado = [AuthMiddleware::class];
$router->get('/equipe/pulso', [EquipeController::class, 'pulso'], $logado);
$router->get('/equipe/pessoas', [EquipeController::class, 'pessoas'], $logado);
$router->get('/equipe/chat', [ChatController::class, 'index'], $logado);
$router->get('/equipe/chat/conversas', [ChatController::class, 'lista'], $logado);
$router->post('/equipe/chat/direta', [ChatController::class, 'direta'], $logado);
$router->post('/equipe/chat/equipes', [ChatController::class, 'criarEquipe'], $logado);
$router->get('/equipe/chat/{id}/mensagens', [ChatController::class, 'mensagens'], $logado);
$router->post('/equipe/chat/{id}/mensagens', [ChatController::class, 'enviar'], $logado);
$router->get('/equipe/chat/referencias', [ChatController::class, 'referencias'], $logado);
$router->post('/equipe/chat/{id}/mensagens/{mensagem}/reagir', [ChatController::class, 'reagir'], $logado);
$router->post('/equipe/chat/{id}/digitando', [ChatController::class, 'digitando'], $logado);
$router->post('/equipe/chat/{id}/membros', [ChatController::class, 'adicionarMembros'], $logado);
$router->post('/equipe/chat/{id}/sair', [ChatController::class, 'sair'], $logado);
$router->get('/equipe/tarefas', [TarefaController::class, 'index'], $logado);
$router->post('/equipe/tarefas', [TarefaController::class, 'criar'], $logado);
$router->get('/equipe/tarefas/{id}', [TarefaController::class, 'ver'], $logado);
$router->post('/equipe/tarefas/{id}', [TarefaController::class, 'atualizar'], $logado);
$router->post('/equipe/tarefas/{id}/situacao', [TarefaController::class, 'situacao'], $logado);
$router->post('/equipe/tarefas/{id}/comentarios', [TarefaController::class, 'comentar'], $logado);
$router->post('/equipe/tarefas/{id}/lembrete', [TarefaController::class, 'lembrete'], $logado);
$router->post('/equipe/tarefas/{id}/excluir', [TarefaController::class, 'excluir'], $logado);
$router->get('/equipe/tarefas/{id}/anexos/{anexo}', [TarefaController::class, 'baixar'], $logado);
$router->post('/equipe/tarefas/{id}/anexos/{anexo}/excluir', [TarefaController::class, 'excluirAnexo'], $logado);
$router->get('/equipe/avisos', [AvisoController::class, 'index'], $logado);
$router->get('/equipe/avisos/novo', [AvisoController::class, 'novo'], [AuthMiddleware::class, 'perm:equipe.avisos']);
$router->post('/equipe/avisos', [AvisoController::class, 'criar'], [AuthMiddleware::class, 'perm:equipe.avisos']);
$router->get('/equipe/avisos/{id}', [AvisoController::class, 'ver'], $logado);
$router->post('/equipe/avisos/{id}/ciente', [AvisoController::class, 'confirmar'], $logado);
$router->post('/equipe/avisos/{id}/cancelar', [AvisoController::class, 'cancelar'], [AuthMiddleware::class, 'perm:equipe.avisos']);
$router->get('/equipe/calendario', [CalendarioController::class, 'index'], $logado);
$router->post('/equipe/calendario/lembretes', [CalendarioController::class, 'criar'], $logado);
$router->post('/equipe/calendario/lembretes/{id}', [CalendarioController::class, 'atualizar'], $logado);
$router->post('/equipe/calendario/lembretes/{id}/feito', [CalendarioController::class, 'feito'], $logado);
$router->post('/equipe/calendario/lembretes/{id}/excluir', [CalendarioController::class, 'excluir'], $logado);

// Comercial: cada pagina com a permissao do item do menu (paginas das
// proximas fases ainda mostram "em construcao").
foreach (Menu::MODULOS['comercial']['itens'] as $chave => $item) {
    if (Menu::entregue($item)) {
        continue; // rotas proprias abaixo
    }

    $router->get($item['url'], [PainelController::class, 'modulo', $chave], [AuthMiddleware::class, 'perm:' . $item['perm']]);
}

// --- Fase 2: cadastros --------------------------------------------------
// Rotas fixas (novo, importar) antes das com {id}.
$ver = static fn (string $perm): array => [AuthMiddleware::class, 'perm:comercial.' . $perm];

$router->get('/comercial/grupos', [GrupoController::class, 'index'], $ver('grupos.ver'));
$router->post('/comercial/grupos', [GrupoController::class, 'criar'], $ver('grupos.editar'));
$router->get('/comercial/grupos/{id}', [GrupoController::class, 'ver'], $ver('grupos.ver'));
$router->post('/comercial/grupos/{id}', [GrupoController::class, 'atualizar'], $ver('grupos.editar'));
$router->post('/comercial/grupos/{id}/excluir', [GrupoController::class, 'excluir'], $ver('grupos.editar'));
$router->post('/comercial/grupos/{id}/associar', [GrupoController::class, 'associar'], $ver('grupos.editar'));
$router->post('/comercial/grupos/{id}/desassociar', [GrupoController::class, 'desassociar'], $ver('grupos.editar'));

$router->get('/comercial/clientes', [ClienteController::class, 'index'], $ver('clientes.ver'));
$router->get('/comercial/clientes/novo', [ClienteController::class, 'novo'], $ver('clientes.editar'));
$router->post('/comercial/clientes', [ClienteController::class, 'criar'], $ver('clientes.editar'));
$router->get('/comercial/clientes/{id}', [ClienteController::class, 'ver'], $ver('clientes.ver'));
$router->get('/comercial/clientes/{id}/editar', [ClienteController::class, 'editar'], $ver('clientes.editar'));
$router->post('/comercial/clientes/{id}', [ClienteController::class, 'atualizar'], $ver('clientes.editar'));
$router->post('/comercial/clientes/{id}/excluir', [ClienteController::class, 'excluir'], $ver('clientes.editar'));

$router->get('/comercial/guia', [GuiaController::class, 'index'], $ver('produtos.ver'));
$router->get('/comercial/guia/busca', [GuiaController::class, 'busca'], $ver('produtos.ver'));
$router->get('/comercial/guia/desafio', [GuiaController::class, 'desafio'], $ver('produtos.ver'));
$router->get('/comercial/guia/familias', [GuiaController::class, 'familias'], $ver('produtos.editar'));
$router->post('/comercial/guia/familias', [GuiaController::class, 'salvarFamilias'], $ver('produtos.editar'));
$router->get('/comercial/guia/glossario', [GuiaController::class, 'glossario'], $ver('produtos.ver'));
$router->get('/comercial/guia/produto/{id}', [GuiaController::class, 'produto'], $ver('produtos.ver'));
$router->get('/comercial/guia/linha/{slug}', [GuiaController::class, 'linha'], $ver('produtos.ver'));
$router->get('/comercial/guia/{categoria}', [GuiaController::class, 'categoria'], $ver('produtos.ver'));
$router->get('/comercial/guia/{cena}/miniatura', [GuiaController::class, 'miniatura'], $ver('produtos.ver'));

$router->get('/comercial/concessionarias', [ConcessionariaController::class, 'index'], $ver('produtos.ver'));
$router->get('/comercial/concessionarias/nova', [ConcessionariaController::class, 'novo'], $ver('produtos.editar'));
$router->post('/comercial/concessionarias', [ConcessionariaController::class, 'criar'], $ver('produtos.editar'));
$router->get('/comercial/concessionarias/{id}', [ConcessionariaController::class, 'ver'], $ver('produtos.ver'));
$router->get('/comercial/concessionarias/{id}/editar', [ConcessionariaController::class, 'editar'], $ver('produtos.editar'));
$router->post('/comercial/concessionarias/{id}', [ConcessionariaController::class, 'atualizar'], $ver('produtos.editar'));
$router->post('/comercial/concessionarias/{id}/excluir', [ConcessionariaController::class, 'excluir'], $ver('produtos.editar'));
$router->post('/comercial/concessionarias/{id}/padroes', [ConcessionariaController::class, 'salvarPadrao'], $ver('produtos.editar'));
$router->post('/comercial/concessionarias/{id}/padroes/{padrao}', [ConcessionariaController::class, 'salvarPadrao'], $ver('produtos.editar'));
$router->post('/comercial/concessionarias/{id}/padroes/{padrao}/excluir', [ConcessionariaController::class, 'excluirPadrao'], $ver('produtos.editar'));
$router->get('/comercial/concessionarias/{id}/padroes/{padrao}/arquivo', [ConcessionariaController::class, 'arquivo'], $ver('produtos.ver'));
$router->get('/comercial/produtos', [ProdutoController::class, 'index'], $ver('produtos.ver'));
$router->get('/comercial/produtos/novo', [ProdutoController::class, 'novo'], $ver('produtos.editar'));
$router->post('/comercial/produtos', [ProdutoController::class, 'criar'], $ver('produtos.editar'));
$router->get('/comercial/produtos/importar', [ProdutoController::class, 'importar'], $ver('produtos.editar'));
$router->post('/comercial/produtos/importar', [ProdutoController::class, 'analisar'], $ver('produtos.editar'));
$router->get('/comercial/produtos/importar/{token}', [ProdutoController::class, 'previa'], $ver('produtos.editar'));
$router->post('/comercial/produtos/importar/{token}', [ProdutoController::class, 'confirmar'], $ver('produtos.editar'));
$router->post('/comercial/produtos/importar/{token}/cancelar', [ProdutoController::class, 'cancelar'], $ver('produtos.editar'));
$router->get('/comercial/produtos/{id}', [ProdutoController::class, 'ver'], $ver('produtos.ver'));
$router->get('/comercial/produtos/{id}/editar', [ProdutoController::class, 'editar'], $ver('produtos.editar'));
$router->post('/comercial/produtos/{id}', [ProdutoController::class, 'atualizar'], $ver('produtos.editar'));
$router->post('/comercial/produtos/{id}/excluir', [ProdutoController::class, 'excluir'], $ver('produtos.editar'));

$router->get('/comercial/familias', [FamiliaController::class, 'index'], $ver('produtos.ver'));
$router->get('/comercial/familias/{id}', [FamiliaController::class, 'ver'], $ver('produtos.ver'));
$router->post('/comercial/familias/{id}', [FamiliaController::class, 'editar'], $ver('produtos.editar'));
$router->post('/comercial/familias/{id}/excluir', [FamiliaController::class, 'excluir'], $ver('produtos.editar'));
$router->post('/comercial/familias/{id}/foto', [FamiliaController::class, 'enviarFoto'], $ver('produtos.editar'));
$router->post('/comercial/familias/{id}/foto/remover', [FamiliaController::class, 'removerFoto'], $ver('produtos.editar'));

// --- Fase 3: importacoes ------------------------------------------------
$router->get('/comercial/importacao', [ImportacaoController::class, 'index'], $ver('importar'));
$router->post('/comercial/importacao', [ImportacaoController::class, 'analisar'], $ver('importar'));
$router->get('/comercial/importacao/{token}', [ImportacaoController::class, 'previa'], $ver('importar'));
$router->post('/comercial/importacao/{token}', [ImportacaoController::class, 'confirmar'], $ver('importar'));
$router->post('/comercial/importacao/{token}/cancelar', [ImportacaoController::class, 'cancelar'], $ver('importar'));
$router->get('/comercial/importacoes', [ImportacaoController::class, 'historico'], $ver('importacoes.ver'));
$router->get('/comercial/importacoes/{id}', [ImportacaoController::class, 'ver'], $ver('importacoes.ver'));
$router->get('/comercial/regras', [ImportacaoController::class, 'regras'], [AuthMiddleware::class, 'gestor']);
$router->post('/comercial/regras', [ImportacaoController::class, 'salvarRegras'], [AuthMiddleware::class, 'gestor']);

$router->get('/comercial/pendencias', [PendenciaController::class, 'index'], $ver('pendencias.ver'));
$router->get('/comercial/pendencias/{id}', [PendenciaController::class, 'ver'], $ver('pendencias.ver'));
$router->post('/comercial/pendencias/{id}', [PendenciaController::class, 'tratar'], $ver('pendencias.tratar'));

$router->get('/comercial/tabelas', [TabelaPrecoController::class, 'index'], $ver('tabelas.ver'));
$router->post('/comercial/tabelas/importar', [TabelaPrecoController::class, 'analisar'], $ver('tabelas.importar'));
$router->get('/comercial/tabelas/importar/{token}', [TabelaPrecoController::class, 'previa'], $ver('tabelas.importar'));
$router->post('/comercial/tabelas/importar/{token}', [TabelaPrecoController::class, 'confirmar'], $ver('tabelas.importar'));
$router->post('/comercial/tabelas/importar/{token}/cancelar', [TabelaPrecoController::class, 'cancelar'], $ver('tabelas.importar'));
$router->get('/comercial/tabelas/comparar', [TabelaPrecoController::class, 'comparar'], $ver('tabelas.ver'));
$router->get('/comercial/tabelas/{id}', [TabelaPrecoController::class, 'ver'], $ver('tabelas.ver'));

// --- Marketing: vitrine do comercial ------------------------------------
$vitrine = [AuthMiddleware::class, 'perm:marketing.vitrine'];
$router->get('/comercial/vitrine', [VitrineController::class, 'index'], $vitrine);
$router->get('/comercial/vitrine/envios', [VitrineController::class, 'envios'], $vitrine);
$router->post('/comercial/vitrine/envios/{id}/desativar', [VitrineController::class, 'desativarEnvio'], $vitrine);
$router->get('/comercial/vitrine/pedidos', [VitrineController::class, 'pedidos'], $vitrine);
$router->post('/comercial/vitrine/pedidos', [VitrineController::class, 'pedir'], $vitrine);
$router->get('/comercial/vitrine/clientes', [VitrineController::class, 'clientes'], $vitrine);
$router->get('/comercial/vitrine/campanhas/{id}', [VitrineController::class, 'campanha'], [AuthMiddleware::class, 'perm:marketing.vitrine|marketing.gerenciar']);
$router->get('/comercial/vitrine/campanhas/{id}/banner', [VitrineController::class, 'banner'], [AuthMiddleware::class, 'perm:marketing.vitrine|marketing.gerenciar']);
$router->get('/comercial/vitrine/{id}', [VitrineController::class, 'material'], [AuthMiddleware::class, 'perm:marketing.vitrine|marketing.gerenciar']);
$router->get('/comercial/vitrine/{id}/arquivo', [VitrineController::class, 'arquivo'], [AuthMiddleware::class, 'perm:marketing.vitrine|marketing.gerenciar']);
$router->get('/comercial/vitrine/{id}/previa', [VitrineController::class, 'previa'], [AuthMiddleware::class, 'perm:marketing.vitrine|marketing.gerenciar']);
$router->post('/comercial/vitrine/{id}/compartilhar', [VitrineController::class, 'compartilhar'], $vitrine);
$router->post('/comercial/vitrine/{id}/favorito', [VitrineController::class, 'favorito'], [AuthMiddleware::class, 'perm:marketing.vitrine|marketing.gerenciar']);

// --- Metas de vendas e faturamento --------------------------------------
$router->get('/comercial/metas', [MetaController::class, 'index'], $ver('metas'));
$router->get('/comercial/metas/cadastro', [MetaController::class, 'cadastro'], $ver('metas.editar'));
$router->post('/comercial/metas/cadastro', [MetaController::class, 'salvar'], $ver('metas.editar'));
$router->post('/comercial/metas/copiar', [MetaController::class, 'copiar'], $ver('metas.editar'));

// --- Fase 6: Inteligencia Comercial ------------------------------------
$router->get('/comercial/apresentacao', [ApresentacaoController::class, 'index'], $ver('apresentacao'));
$router->post('/comercial/apresentacao', [ApresentacaoController::class, 'gerar'], $ver('apresentacao'));
$router->get('/comercial/inteligencia', [InteligenciaController::class, 'index'], $ver('inteligencia'));
$router->get('/comercial/inteligencia/criterios', [InteligenciaController::class, 'configuracao'], [AuthMiddleware::class, 'gestor']);
$router->post('/comercial/inteligencia/criterios', [InteligenciaController::class, 'salvarConfiguracao'], [AuthMiddleware::class, 'gestor']);

// --- Fase 5: BI comercial ---------------------------------------------
$router->get('/comercial/dashboard', [BiController::class, 'dashboard'], $ver('dashboard'));
$router->get('/comercial/vendas', [BiController::class, 'vendas'], $ver('vendas'));
$router->get('/comercial/faturamento', [BiController::class, 'faturamento'], $ver('faturamento'));
$router->get('/comercial/clientes/{id}/consumo', [BiController::class, 'consumoCliente'], $ver('vendas'));
$router->get('/comercial/grupos/{id}/consumo', [BiController::class, 'consumoGrupo'], $ver('vendas'));

// --- Fase 4: analise de precos -----------------------------------------
$router->get('/comercial/precos', [PrecoController::class, 'index'], $ver('precos'));
$router->post('/comercial/precos/recalcular', [PrecoController::class, 'sincronizar'], $ver('importar'));

// Logistica (em desenvolvimento)
$router->get('/logistica', [PainelController::class, 'logistica'], [AuthMiddleware::class]);

// Gestor: usuarios, permissoes e log
$router->get('/usuarios', [UsuarioController::class, 'index'], [AuthMiddleware::class, 'gestor']);
$router->get('/usuarios/novo', [UsuarioController::class, 'novo'], [AuthMiddleware::class, 'gestor']);
$router->post('/usuarios', [UsuarioController::class, 'criar'], [AuthMiddleware::class, 'gestor']);
$router->get('/usuarios/setores', [UsuarioController::class, 'setores'], [AuthMiddleware::class, 'gestor']);
$router->post('/usuarios/setores', [UsuarioController::class, 'salvarSetores'], [AuthMiddleware::class, 'gestor']);
$router->get('/usuarios/{id}', [UsuarioController::class, 'editar'], [AuthMiddleware::class, 'gestor']);
$router->post('/usuarios/{id}', [UsuarioController::class, 'atualizar'], [AuthMiddleware::class, 'gestor']);
$router->get('/log', [UsuarioController::class, 'log'], [AuthMiddleware::class, 'gestor']);
$router->get('/resumo-semanal', [ResumoController::class, 'mostrar'], [AuthMiddleware::class, 'gestor']);
$router->post('/resumo-semanal', [ResumoController::class, 'salvar'], [AuthMiddleware::class, 'gestor']);
$router->post('/resumo-semanal/enviar', [ResumoController::class, 'enviar'], [AuthMiddleware::class, 'gestor']);

// --- Propostas comerciais e pesquisa de preco do cabecalho ---------------
// (a consulta de preco vale para quem consulta tabelas OU monta propostas)
$router->get('/comercial/precos/consulta', [PropostaController::class, 'consulta'], [AuthMiddleware::class, 'perm:comercial.tabelas.ver|comercial.propostas']);
$router->get('/comercial/propostas', [PropostaController::class, 'index'], $ver('propostas'));
$router->get('/comercial/propostas/nova', [PropostaController::class, 'nova'], $ver('propostas'));
$router->post('/comercial/propostas', [PropostaController::class, 'criar'], $ver('propostas'));
$router->get('/comercial/propostas/{id}', [PropostaController::class, 'ver'], $ver('propostas'));
$router->get('/comercial/propostas/{id}/editar', [PropostaController::class, 'editar'], $ver('propostas'));
$router->post('/comercial/propostas/{id}', [PropostaController::class, 'atualizar'], $ver('propostas'));
$router->post('/comercial/propostas/{id}/excluir', [PropostaController::class, 'excluir'], $ver('propostas'));
$router->get('/comercial/propostas/{id}/imprimir', [PropostaController::class, 'imprimir'], $ver('propostas'));

// --- Marketing: estudio (marketing.gerenciar) ----------------------------
$mkt = [AuthMiddleware::class, 'perm:marketing.gerenciar'];
$router->get('/marketing', [MarketingController::class, 'estudio'], $mkt);
$router->get('/marketing/estudio', [MarketingController::class, 'estudio'], $mkt);
$router->get('/marketing/materiais/novo', [MarketingController::class, 'novoMaterial'], $mkt);
$router->post('/marketing/materiais', [MarketingController::class, 'criarMaterial'], $mkt);
$router->get('/marketing/materiais/{id}', [MarketingController::class, 'editarMaterial'], $mkt);
$router->post('/marketing/materiais/{id}', [MarketingController::class, 'atualizarMaterial'], $mkt);
$router->post('/marketing/materiais/{id}/situacao', [MarketingController::class, 'situacaoMaterial'], $mkt);
$router->post('/marketing/materiais/{id}/excluir', [MarketingController::class, 'excluirMaterial'], $mkt);
$router->get('/marketing/materiais/{id}/arquivo', [MarketingController::class, 'arquivo'], $mkt);
$router->get('/marketing/materiais/{id}/versoes/{versao}', [MarketingController::class, 'arquivoVersao'], $mkt);
$router->get('/marketing/campanhas', [MarketingController::class, 'campanhas'], $mkt);
$router->get('/marketing/campanhas/nova', [MarketingController::class, 'novaCampanha'], $mkt);
$router->post('/marketing/campanhas', [MarketingController::class, 'salvarCampanha'], $mkt);
$router->get('/marketing/campanhas/{id}', [MarketingController::class, 'editarCampanha'], $mkt);
$router->post('/marketing/campanhas/{id}', [MarketingController::class, 'atualizarCampanha'], $mkt);
$router->post('/marketing/campanhas/{id}/excluir', [MarketingController::class, 'excluirCampanha'], $mkt);
$router->get('/marketing/campanhas/{id}/banner', [MarketingController::class, 'bannerCampanha'], $mkt);
$router->get('/marketing/criador', [MarketingController::class, 'criador'], $mkt);
$router->get('/marketing/pedidos', [MarketingController::class, 'pedidos'], $mkt);
$router->post('/marketing/pedidos/{id}', [MarketingController::class, 'moverPedido'], $mkt);
$router->post('/marketing/pedidos/{id}/excluir', [MarketingController::class, 'excluirPedido'], $mkt);
$router->get('/marketing/desempenho', [MarketingController::class, 'desempenho'], $mkt);

// Link do material enviado ao cliente (publico, sem login).
// --- TVs da empresa: painel (marketing.tv) e player publico por link secreto ---
$tv = [AuthMiddleware::class, 'perm:marketing.tv'];
$router->get('/equipe/arquivos', [ArquivosController::class, 'index'], $logado);
$router->get('/equipe/arquivos/{id}/baixar', [ArquivosController::class, 'baixar'], $logado);
$router->get('/equipe/arquivos/{id}/previa', [ArquivosController::class, 'previa'], $logado);
$router->get('/marketing/tv', [TvController::class, 'index'], $tv);
$router->post('/marketing/tv/telas', [TvController::class, 'criarTela'], $tv);
$router->post('/marketing/tv/conectar', [TvController::class, 'conectar'], $tv);
$router->post('/marketing/tv/ordem', [TvController::class, 'ordenar'], $tv);
$router->post('/marketing/tv/telas/{id}', [TvController::class, 'atualizarTela'], $tv);
$router->post('/marketing/tv/telas/{id}/recarregar', [TvController::class, 'recarregarTela'], $tv);
$router->post('/marketing/tv/telas/{id}/novo-link', [TvController::class, 'novoLinkTela'], $tv);
$router->post('/marketing/tv/telas/{id}/excluir', [TvController::class, 'excluirTela'], $tv);
$router->get('/marketing/tv/slides/novo', [TvController::class, 'novoSlide'], $tv);
$router->post('/marketing/tv/slides', [TvController::class, 'criarSlide'], $tv);
$router->get('/marketing/tv/slides/{id}', [TvController::class, 'editarSlide'], $tv);
$router->post('/marketing/tv/slides/{id}', [TvController::class, 'atualizarSlide'], $tv);
$router->get('/marketing/tv/slides/{id}/midia', [TvController::class, 'midiaPainel'], $tv);
$router->post('/marketing/tv/slides/{id}/alternar', [TvController::class, 'alternarSlide'], $tv);
$router->post('/marketing/tv/slides/{id}/excluir', [TvController::class, 'excluirSlide'], $tv);
$router->get('/marketing/tv/materiais/{id}/previa', [TvController::class, 'materialPrevia'], $tv);
$router->post('/marketing/tv/identidade', [TvController::class, 'salvarIdentidade'], $tv);
$router->get('/marketing/tv/logo', [TvController::class, 'logoPainel'], $tv);
$router->get('/marketing/tv/slides/{id}/visual/{qual}', [TvController::class, 'visualPainel'], $tv);
$router->get('/tv', [TvController::class, 'parear']);
$router->get('/tv/conectar/{segredo}', [TvController::class, 'situacaoPareamento']);
$router->get('/tv/{token}', [TvController::class, 'player']);
$router->get('/tv/{token}/dados', [TvController::class, 'dados']);
$router->get('/tv/{token}/midia/{id}', [TvController::class, 'midia']);
$router->get('/tv/{token}/logo', [TvController::class, 'logoTv']);
$router->get('/tv/{token}/visual/{id}/{qual}', [TvController::class, 'visualTv']);

$router->get('/m/{token}', [LinkPublicoController::class, 'ver']);
$router->get('/m/{token}/arquivo', [LinkPublicoController::class, 'arquivo']);
$router->get('/m/{token}/previa', [LinkPublicoController::class, 'previa']);
