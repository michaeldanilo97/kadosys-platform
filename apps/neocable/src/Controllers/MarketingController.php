<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\MktArquivos;
use Neo\Core\Router;
use Neo\Models\LogOperacao;
use Neo\Models\Meta;
use Neo\Models\MktCampanha;
use Neo\Models\MktDesempenho;
use Neo\Models\MktMaterial;
use Neo\Models\MktPedido;

/**
 * Lado do MARKETING (permissao marketing.gerenciar): Estudio (biblioteca de
 * materiais com versoes e validade), campanhas, criador de artes, pedidos
 * do comercial e desempenho.
 */
final class MarketingController extends Controller
{
    // ---- Estudio ----------------------------------------------------------

    public function estudio(): void
    {
        $usuario = $this->usuario();
        $filtros = [
            'busca' => mb_substr(trim((string) $this->request->input('busca', '')), 0, 80),
            'tipo' => (string) $this->request->input('tipo', ''),
            'situacao' => (string) $this->request->input('situacao', ''),
            'campanha' => (int) $this->request->input('campanha', 0),
        ];

        $this->pagina('marketing.estudio', 'Estúdio de marketing', 'estudio', [
            'materiais' => MktMaterial::lista($filtros, false, $usuario->id),
            'filtros' => $filtros,
            'biblioteca' => MktDesempenho::biblioteca(),
            'pedidosNovos' => MktPedido::novos(),
            'campanhas' => MktCampanha::lista(),
        ]);
    }

    public function novoMaterial(): void
    {
        $this->formMaterial(null);
    }

    public function editarMaterial(string $id): void
    {
        $this->formMaterial($this->material($id));
    }

    private function formMaterial(?array $m): void
    {
        $familias = $m !== null ? array_keys(MktMaterial::familiasDe([$m['id']])[$m['id']] ?? []) : [];
        $campanha = (int) $this->request->input('campanha', 0);

        $this->pagina('marketing.material-form', $m === null ? 'Novo material' : 'Editar material', 'estudio', [
            'm' => $m,
            'form' => $this->dadosDevolvidos() ?: ($m === null ? ['campanha_id' => $campanha ?: null, 'situacao' => 'publicado', 'compartilhavel' => '1', 'para_comercial' => '1', 'tipo' => (string) $this->request->input('tipo', '')] : $m + ['familias' => $familias, 'setores' => MktMaterial::setoresDe($m['id'])]),
            'familias' => Meta::alvos('familia'),
            'campanhas' => MktCampanha::lista(),
            'versoes' => $m !== null ? MktMaterial::versoes($m['id']) : [],
        ]);
    }

    public function criarMaterial(): void
    {
        $usuario = $this->usuario();
        $d = $this->dadosMaterial('/marketing/materiais/novo');
        $arquivo = null;
        $f = $this->request->file('arquivo');

        if ($f !== null && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $arquivo = $this->salvarArquivo($f, '/marketing/materiais/novo', $d);
        }

        if ($arquivo === null && $d['link_externo'] === null) {
            $this->voltarComErro('Envie o arquivo do material ou informe o link do vídeo.', '/marketing/materiais/novo', $this->formDe($d));
        }

        $arquivo = $this->capa($arquivo);
        $id = MktMaterial::criar($d, $arquivo, $usuario->id);
        LogOperacao::registrar($usuario->id, 'mkt_material_criado', $d['titulo'], ['id' => $id, 'situacao' => $d['situacao'], 'setores' => $d['setores'], 'comercial' => $d['para_comercial']], $this->ip());
        $avisados = $this->avisarSetores($id, $d);
        $this->sucesso($d['situacao'] === 'publicado' ? $this->textoPublicado($d) . $avisados : 'Material salvo como rascunho.');
        $this->redirect('/marketing/materiais/' . $id);
    }

    public function atualizarMaterial(string $id): void
    {
        $usuario = $this->usuario();
        $m = $this->material($id);
        $voltar = '/marketing/materiais/' . $m['id'];
        $d = $this->dadosMaterial($voltar);
        MktMaterial::atualizar($m['id'], $d);
        $f = $this->request->file('arquivo');

        if ($f !== null && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $arquivo = $this->capa($this->salvarArquivo($f, $voltar, $d));
            $nota = mb_substr(trim((string) $this->request->input('nota_versao', '')), 0, 255);
            MktArquivos::apagar(MktMaterial::novaVersao($m['id'], $arquivo, $nota === '' ? null : $nota, $usuario->id));
            $this->sucesso('Nova versão publicada. Quem já recebeu o link passa a ver esta versão.');
        } else {
            $capa = $this->request->file('capa');

            if ($capa !== null && ($capa['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                try {
                    $nova = MktArquivos::salvarImagem($capa, 960);
                } catch (\InvalidArgumentException $e) {
                    $this->voltarComErro($e->getMessage(), $voltar);
                }

                \Neo\Core\Database::connection()->prepare('UPDATE mkt_materiais SET previa = ? WHERE id = ?')->execute([$nova, $m['id']]);
                MktArquivos::apagar($m['previa']);
            }

            $this->sucesso('Material atualizado.');
        }

        LogOperacao::registrar($usuario->id, 'mkt_material_alterado', $d['titulo'], ['id' => $m['id'], 'setores' => $d['setores'], 'comercial' => $d['para_comercial']], $this->ip());
        $avisados = $this->avisarSetores($m['id'], $d);

        if ($avisados !== '') {
            $this->sucesso('Material atualizado.' . $avisados);
        }

        $this->redirect($voltar);
    }

    public function situacaoMaterial(string $id): void
    {
        $m = $this->material($id);
        $situacao = (string) $this->request->input('situacao', '');

        if (isset(MktMaterial::SITUACOES[$situacao])) {
            MktMaterial::mudarSituacao($m['id'], $situacao);
            $this->sucesso(['publicado' => 'Publicado na vitrine.', 'rascunho' => 'Voltou para rascunho (some da vitrine).', 'arquivado' => 'Arquivado (some da vitrine; links enviados deixam de abrir).'][$situacao]);
        }

        $this->redirect((string) $this->request->input('voltar', '') === 'estudio' ? '/marketing/estudio' : '/marketing/materiais/' . $m['id']);
    }

    public function excluirMaterial(string $id): void
    {
        $usuario = $this->usuario();
        $m = $this->material($id);
        MktArquivos::apagar(...MktMaterial::excluir($m['id']));
        LogOperacao::registrar($usuario->id, 'mkt_material_excluido', $m['titulo'], ['id' => $m['id']], $this->ip());
        $this->sucesso('Material excluído (e os links enviados com ele).');
        $this->redirect('/marketing/estudio');
    }

    public function arquivoVersao(string $id, string $versaoId): void
    {
        $m = $this->material($id);
        $v = ctype_digit($versaoId) ? MktMaterial::versao($m['id'], (int) $versaoId) : null;

        if ($v === null) {
            Router::erro(404, 'Versão não encontrada', 'Essa versão não existe.', $this->config);
        }

        MktArquivos::enviar((string) $v['arquivo'], (string) $v['mime'], 'v' . $v['versao'] . ' - ' . $v['nome_original'], $this->request->input('ver') === '1');
    }

    /** Arquivo/previa no estudio (inclusive rascunho). */
    public function arquivo(string $id): void
    {
        $m = $this->material($id);
        $campo = $this->request->input('previa') === '1' ? 'previa' : 'arquivo';

        if ($m[$campo] === null) {
            Router::erro(404, 'Sem arquivo', 'Este material não tem esse arquivo.', $this->config);
        }

        $campo === 'previa'
            ? MktArquivos::enviar((string) $m['previa'], 'image/jpeg', 'previa.jpg', true)
            : MktArquivos::enviar((string) $m['arquivo'], (string) $m['mime'], (string) $m['nome_original'], $this->request->input('ver') === '1');
    }

    // ---- Campanhas --------------------------------------------------------

    public function campanhas(): void
    {
        $usuario = $this->usuario();
        $situacao = (string) $this->request->input('situacao', '');

        $this->pagina('marketing.campanhas', 'Campanhas', 'mkt_campanhas', [
            'campanhas' => MktCampanha::lista(isset(MktCampanha::SITUACOES[$situacao]) ? $situacao : null, $usuario->id),
            'situacao' => $situacao,
        ]);
    }

    public function novaCampanha(): void
    {
        $this->formCampanha(null);
    }

    public function editarCampanha(string $id): void
    {
        $this->formCampanha($this->campanhaPorId($id));
    }

    private function formCampanha(?array $c): void
    {
        $this->pagina('marketing.campanha-form', $c === null ? 'Nova campanha' : 'Editar campanha', 'mkt_campanhas', [
            'c' => $c,
            'form' => $this->dadosDevolvidos() ?: ($c === null
                ? ['inicio' => date('Y-m-d'), 'fim' => date('Y-m-t'), 'cor' => '#0D9488', 'situacao' => 'publicada', 'destaque' => '1']
                : $c + ['familias' => array_keys(MktCampanha::familias($c['id']))]),
            'familias' => Meta::alvos('familia'),
            'prontidao' => $c !== null ? MktCampanha::prontidao($c['id']) : null,
        ]);
    }

    public function salvarCampanha(?string $id = null): void
    {
        $usuario = $this->usuario();
        $c = $id !== null ? $this->campanhaPorId($id) : null;
        $voltar = $c === null ? '/marketing/campanhas/nova' : '/marketing/campanhas/' . $c['id'];
        $txt = fn (string $k, int $max) => mb_substr(trim(str_replace("\r\n", "\n", (string) $this->request->input($k, ''))), 0, $max);
        $fam = $this->request->input('familias', []);
        $form = [
            'titulo' => $txt('titulo', 120), 'slogan' => $txt('slogan', 160), 'briefing' => $txt('briefing', 6000), 'argumentos' => $txt('argumentos', 4000),
            'publico' => $txt('publico', 160), 'inicio' => $txt('inicio', 10), 'fim' => $txt('fim', 10), 'cor' => $txt('cor', 7),
            'situacao' => $txt('situacao', 12), 'destaque' => $this->request->input('destaque') === '1' ? '1' : '0',
            'familias' => is_array($fam) ? array_values(array_filter($fam, 'is_string')) : [],
        ];

        if ($form['titulo'] === '') {
            $this->voltarComErro('Dê um nome para a campanha.', $voltar, $form);
        }

        $ini = \DateTime::createFromFormat('!Y-m-d', $form['inicio']);
        $fim = \DateTime::createFromFormat('!Y-m-d', $form['fim']);

        if ($ini === false || $fim === false || $fim < $ini) {
            $this->voltarComErro('Informe o período (o fim não pode ser antes do início).', $voltar, $form);
        }

        $banner = null;
        $f = $this->request->file('banner');

        if ($f !== null && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $banner = MktArquivos::salvarImagem($f, 1920);
            } catch (\InvalidArgumentException $e) {
                $this->voltarComErro($e->getMessage(), $voltar, $form);
            }
        }

        $d = [
            'titulo' => $form['titulo'], 'slogan' => $form['slogan'] ?: null, 'briefing' => $form['briefing'] ?: null, 'argumentos' => $form['argumentos'] ?: null,
            'publico' => $form['publico'] ?: null, 'inicio' => $form['inicio'], 'fim' => $form['fim'],
            'cor' => isset(MktCampanha::CORES[strtoupper($form['cor'])]) ? strtoupper($form['cor']) : '#0D9488',
            'situacao' => isset(MktCampanha::SITUACOES[$form['situacao']]) ? $form['situacao'] : 'rascunho',
            'destaque' => $form['destaque'] === '1', 'familias' => $form['familias'],
        ];

        if ($c === null) {
            $novo = MktCampanha::criar($d, $banner, $usuario->id);
            LogOperacao::registrar($usuario->id, 'mkt_campanha_criada', $d['titulo'], ['id' => $novo], $this->ip());
            $this->sucesso($d['situacao'] === 'publicada' ? 'Campanha publicada: o comercial já vê na vitrine.' : 'Campanha salva como rascunho.');
            $this->redirect('/marketing/campanhas/' . $novo);
        }

        if ($this->request->input('remover_banner') === '1' && $banner === null) {
            MktArquivos::apagar(MktCampanha::removerBanner($c['id']));
        }

        MktArquivos::apagar(MktCampanha::atualizar($c['id'], $d, $banner));
        LogOperacao::registrar($usuario->id, 'mkt_campanha_alterada', $d['titulo'], ['id' => $c['id']], $this->ip());
        $this->sucesso('Campanha atualizada.');
        $this->redirect('/marketing/campanhas/' . $c['id']);
    }

    public function atualizarCampanha(string $id): void
    {
        $this->salvarCampanha($id);
    }

    public function excluirCampanha(string $id): void
    {
        $usuario = $this->usuario();
        $c = $this->campanhaPorId($id);
        MktArquivos::apagar(MktCampanha::excluir($c['id']));
        LogOperacao::registrar($usuario->id, 'mkt_campanha_excluida', $c['titulo'], ['id' => $c['id']], $this->ip());
        $this->sucesso('Campanha excluída. Os materiais dela continuam na biblioteca.');
        $this->redirect('/marketing/campanhas');
    }

    public function bannerCampanha(string $id): void
    {
        $c = $this->campanhaPorId($id);

        if ($c['banner_arquivo'] === null) {
            Router::erro(404, 'Sem banner', 'A campanha não tem banner.', $this->config);
        }

        MktArquivos::enviar((string) $c['banner_arquivo'], 'image/jpeg', 'banner.jpg', true);
    }

    // ---- Criador de artes -------------------------------------------------

    public function criador(): void
    {
        $this->pagina('marketing.criador', 'Criador de artes', 'mkt_criador', [
            'familias' => Meta::alvos('familia'),
            'campanhas' => MktCampanha::lista(),
        ]);
    }

    // ---- Pedidos do comercial ---------------------------------------------

    public function pedidos(): void
    {
        $this->pagina('marketing.pedidos', 'Pedidos do comercial', 'mkt_pedidos', [
            'pedidos' => MktPedido::lista(null),
            'materiais' => array_column(MktMaterial::lista(['situacao' => 'publicado'], false, $this->usuario()->id), 'titulo', 'id'),
        ]);
    }

    public function moverPedido(string $id): void
    {
        $usuario = $this->usuario();
        $p = ctype_digit($id) ? MktPedido::buscar((int) $id) : null;
        $situacao = (string) $this->request->input('situacao', '');

        if ($p === null || !isset(MktPedido::SITUACOES[$situacao])) {
            $this->voltarComErro('Pedido não encontrado.', '/marketing/pedidos');
        }

        $resposta = mb_substr(trim((string) $this->request->input('resposta', '')), 0, 2000);
        $material = (int) $this->request->input('material_id', 0);
        $m = $material > 0 ? MktMaterial::buscar($material) : null;
        MktPedido::mover((int) $p['id'], $situacao, $resposta === '' ? null : $resposta, $m['id'] ?? null, $usuario->id);
        $this->sucesso('Pedido movido para "' . MktPedido::SITUACOES[$situacao] . '". Quem pediu é avisado.');
        $this->redirect('/marketing/pedidos');
    }

    public function excluirPedido(string $id): void
    {
        if (ctype_digit($id)) {
            MktPedido::excluir((int) $id);
            $this->sucesso('Pedido excluído.');
        }

        $this->redirect('/marketing/pedidos');
    }

    // ---- Desempenho -------------------------------------------------------

    public function desempenho(): void
    {
        $dias = (int) $this->request->input('dias', 30);
        $dias = in_array($dias, [7, 30, 90, 365], true) ? $dias : 30;
        $ate = date('Y-m-d');
        $de = date('Y-m-d', (int) strtotime('-' . ($dias - 1) . ' days'));

        $this->pagina('marketing.desempenho', 'Desempenho do marketing', 'mkt_desempenho', [
            'dias' => $dias,
            'de' => $de,
            'ate' => $ate,
            'totais' => MktDesempenho::totais($de, $ate),
            'links' => MktDesempenho::links($de, $ate),
            'materiais' => MktDesempenho::materiais($de, $ate),
            'equipe' => MktDesempenho::equipe($de, $ate),
            'porDia' => MktDesempenho::porDia($de, $ate),
            'biblioteca' => MktDesempenho::biblioteca(),
            'campanhas' => array_map(static fn ($c) => $c + ['prontidao' => MktCampanha::prontidao($c['id'])], MktCampanha::ativas(0)),
        ]);
    }

    // ---------------------------------------------------------------------

    private function material(string $id): array
    {
        $m = ctype_digit($id) ? MktMaterial::buscar((int) $id) : null;

        if ($m === null) {
            Router::erro(404, 'Material não encontrado', 'O material não existe.', $this->config);
        }

        return $m;
    }

    private function campanhaPorId(string $id): array
    {
        $c = ctype_digit($id) ? MktCampanha::buscar((int) $id) : null;

        if ($c === null) {
            Router::erro(404, 'Campanha não encontrada', 'A campanha não existe.', $this->config);
        }

        return $c;
    }

    private function dadosMaterial(string $voltar): array
    {
        $txt = fn (string $k, int $max) => mb_substr(trim(str_replace("\r\n", "\n", (string) $this->request->input($k, ''))), 0, $max);
        $fam = $this->request->input('familias', []);
        $form = [
            'titulo' => $txt('titulo', 150), 'tipo' => $txt('tipo', 20), 'descricao' => $txt('descricao', 6000), 'mensagem' => $txt('mensagem', 3000),
            'campanha_id' => $txt('campanha_id', 10), 'link_externo' => $txt('link_externo', 500), 'validade' => $txt('validade', 10),
            'compartilhavel' => $this->request->input('compartilhavel') === '1' ? '1' : '0', 'destaque' => $this->request->input('destaque') === '1' ? '1' : '0',
            'situacao' => $txt('situacao', 12), 'familias' => is_array($fam) ? array_values(array_filter($fam, 'is_string')) : [],
            // o envio rapido do estudio nao tem esses campos: vai para a vitrine, como antes
            'para_comercial' => $this->request->input('para_comercial', '1') === '1' ? '1' : '0',
            'setores' => array_values(array_filter((array) $this->request->input('setores', []), static fn ($s) => is_string($s) && \Neo\Core\Setores::existe($s))),
        ];

        if ($form['titulo'] === '') {
            $this->voltarComErro('Dê um título ao material.', $voltar, $form);
        }

        if (!isset(MktMaterial::TIPOS[$form['tipo']])) {
            $this->voltarComErro('Escolha o tipo do material.', $voltar, $form);
        }

        if ($form['link_externo'] !== '' && !preg_match('#^https://[^\s<>"]+$#i', $form['link_externo'])) {
            $this->voltarComErro('O link do vídeo precisa começar com https://', $voltar, $form);
        }

        if ($form['validade'] !== '' && \DateTime::createFromFormat('!Y-m-d', $form['validade']) === false) {
            $this->voltarComErro('Validade inválida.', $voltar, $form);
        }

        $campanha = ctype_digit($form['campanha_id']) ? MktCampanha::buscar((int) $form['campanha_id']) : null;

        return [
            'titulo' => $form['titulo'], 'tipo' => $form['tipo'], 'descricao' => $form['descricao'] ?: null, 'mensagem' => $form['mensagem'] ?: null,
            'campanha_id' => $campanha['id'] ?? null, 'link_externo' => $form['link_externo'] ?: null, 'validade' => $form['validade'] ?: null,
            'compartilhavel' => $form['compartilhavel'] === '1', 'destaque' => $form['destaque'] === '1',
            'situacao' => isset(MktMaterial::SITUACOES[$form['situacao']]) ? $form['situacao'] : 'rascunho', 'familias' => $form['familias'],
            'para_comercial' => $form['para_comercial'] === '1', 'setores' => $form['setores'],
        ];
    }

    private function textoPublicado(array $d): string
    {
        $onde = array_merge($d['para_comercial'] ? ['vitrine do comercial'] : [], $d['setores'] !== [] ? ['Arquivos de ' . implode(', ', $d['setores'])] : []);

        return $onde === [] ? 'Material publicado, mas sem público: marque a vitrine ou algum setor.' : 'Material publicado: já aparece em ' . implode(' e em ', $onde) . '.';
    }

    /** "Avisar os setores": aviso informativo para quem e dos setores marcados. */
    private function avisarSetores(int $id, array $d): string
    {
        if ($this->request->input('avisar_setores') !== '1' || $d['setores'] === [] || $d['situacao'] !== 'publicado') {
            return '';
        }

        $usuario = $this->usuario();
        $avisoId = \Neo\Models\Aviso::criar([
            'titulo' => 'Arquivo novo: ' . $d['titulo'],
            'mensagem' => ($d['descricao'] !== null ? mb_substr($d['descricao'], 0, 600) . "\n\n" : '') . 'Já está disponível para baixar na tela Arquivos.',
            'nivel' => 'info', 'link' => '/equipe/arquivos?destaque=' . $id, 'para_todos' => false, 'enviar_email' => false, 'na_tv' => false,
            'inicio' => date('Y-m-d H:i:s'), 'fim' => null,
        ], $d['setores'], [], $usuario->id);

        return ' Aviso enviado para ' . count(\Neo\Models\Aviso::destinatarios($avisoId)) . ' pessoa(s).';
    }

    private function formDe(array $d): array
    {
        return ['compartilhavel' => $d['compartilhavel'] ? '1' : '0', 'destaque' => $d['destaque'] ? '1' : '0', 'para_comercial' => $d['para_comercial'] ? '1' : '0', 'campanha_id' => (string) $d['campanha_id']] + $d;
    }

    private function salvarArquivo(array $f, string $voltar, array $d): array
    {
        try {
            return MktArquivos::salvar($f);
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            $this->voltarComErro($e->getMessage(), $voltar, $this->formDe($d));
        }
    }

    /** Capa opcional (para PDF/PowerPoint/video): vira a previa. */
    private function capa(?array $arquivo): ?array
    {
        $capa = $this->request->file('capa');

        if ($capa === null || ($capa['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $arquivo;
        }

        try {
            $previa = MktArquivos::salvarImagem($capa, 960);
        } catch (\InvalidArgumentException) {
            return $arquivo;
        }

        if ($arquivo === null) {
            // so link de video: guarda a capa como previa num "arquivo" vazio
            return ['arquivo' => null, 'nome_original' => null, 'mime' => null, 'tamanho' => null, 'previa' => $previa];
        }

        MktArquivos::apagar($arquivo['previa']);

        return ['previa' => $previa] + $arquivo;
    }
}
