<?php

declare(strict_types=1);

namespace Hub\Controllers;

use Hub\Core\Auth;
use Hub\Core\ComparadorConcorrentes;
use Hub\Core\Controller;
use Hub\Core\Csrf;
use Hub\Core\MercadoLivreClient;
use Hub\Core\Session;
use Hub\Core\SincronizadorAnuncios;
use Hub\Models\Anuncio;
use Hub\Models\AnuncioAlteracao;
use Hub\Models\AnuncioConcorrente;
use Hub\Models\ContaMl;
use Hub\Models\Loja;
use Hub\Models\User;

/**
 * Gestao dos anuncios do Mercado Livre: listagem com filtros,
 * sincronizacao em passos (AJAX), detalhe, edicao de preco/estoque e
 * pausar/reativar.
 *
 * Toda edicao vai PRIMEIRO pra API do Mercado Livre; so se ela aceitar
 * a copia local e atualizada (com o item devolvido pela propria API) e
 * a alteracao entra no historico.
 */
final class AnuncioController extends Controller
{
    private const ESTOQUE_MAX = 99999;

    public function index(): void
    {
        [$usuario, $loja] = $this->contexto();

        $filtros = [
            'conta' => (int) $this->request->input('conta', 0),
            'status' => (string) $this->request->input('status', ''),
            'estoque' => (string) $this->request->input('estoque', ''),
            'busca' => mb_substr(trim((string) $this->request->input('busca', '')), 0, 100, 'UTF-8'),
            'ordem' => (string) $this->request->input('ordem', 'recentes'),
        ];
        $pagina = max(1, (int) $this->request->input('pagina', 1));
        $resultado = Anuncio::listar($loja->id, $filtros, $pagina);

        $contas = ContaMl::daLoja($loja->id);
        $sincronizarId = (int) $this->request->input('sincronizar', 0);
        $contaSincronizar = null;

        foreach ($contas as $conta) {
            if ($conta->id === $sincronizarId && $conta->conectada()) {
                $contaSincronizar = $conta;
            }
        }

        echo $this->view('dashboard.anuncios.index', [
            'pageTitle' => 'Anúncios - KADOSYS Hub',
            'activeMenu' => 'anuncios',
            'user' => $usuario,
            'loja' => $loja,
            'contas' => $contas,
            'anuncios' => $resultado['itens'],
            'total' => $resultado['total'],
            'pagina' => $pagina,
            'totalPaginas' => max(1, (int) ceil($resultado['total'] / Anuncio::POR_PAGINA)),
            'filtros' => $filtros,
            'resumo' => Anuncio::resumo($loja->id),
            'contaSincronizar' => $contaSincronizar,
            'csrfToken' => Csrf::token(),
            'csrf' => Csrf::field(),
            'sucesso' => Session::flash('anuncios_sucesso'),
            'erro' => Session::flash('anuncios_erro'),
            'voltar' => $this->request->server['REQUEST_URI'] ?? '',
            'scripts' => ['sincronizar.js', 'comparar.js'],
        ], 'dashboard');
    }

    /**
     * Um passo da sincronizacao (JSON) - chamado em loop por
     * assets/js/sincronizar.js ate "concluido".
     */
    public function sincronizar(): void
    {
        [, $loja] = $this->contexto();

        if (!Csrf::verify($this->request->input('_csrf_token'))) {
            $this->jsonResponse(['ok' => false, 'erro' => 'Sessão expirada. Recarregue a página.'], 419);
        }

        $conta = ContaMl::find((int) $this->request->input('conta_id', 0), $loja->id);

        if ($conta === null || !$conta->conectada()) {
            $this->jsonResponse(['ok' => false, 'erro' => 'Conta não encontrada ou desconectada - reconecte em Contas Mercado Livre.'], 404);
        }

        // Libera a sessao antes de falar com a API: sem isso, as outras
        // abas/requisicoes do mesmo usuario ficam travadas esperando o
        // lock do arquivo de sessao enquanto a sincronizacao roda.
        session_write_close();
        @set_time_limit(120);

        $scrollId = $this->request->input('scroll_id');
        $resultado = (new SincronizadorAnuncios(new MercadoLivreClient()))
            ->passo($conta, is_string($scrollId) && $scrollId !== '' ? $scrollId : null);

        $this->jsonResponse($resultado, $resultado['ok'] ? 200 : 502);
    }

    /**
     * Comparativo com ate 5 anuncios concorrentes (JSON) - aberto no
     * popup de assets/js/comparar.js. "modo" (auto, titulo, ean, texto,
     * links) e "termo" escolhem como pesquisar os concorrentes.
     */
    public function comparar(string $id): void
    {
        [, $loja] = $this->contexto();

        if (!Csrf::verify($this->request->input('_csrf_token'))) {
            $this->jsonResponse(['ok' => false, 'erro' => 'Sessão expirada. Recarregue a página.'], 419);
        }

        $anuncio = Anuncio::find((int) $id, $loja->id);

        if ($anuncio === null) {
            $this->jsonResponse(['ok' => false, 'erro' => 'Anúncio não encontrado.'], 404);
        }

        $conta = ContaMl::find($anuncio->mlContaId, $loja->id);
        $api = $conta?->conectada() ? $conta->clienteAutenticado(new MercadoLivreClient()) : null;

        if ($api === null) {
            $this->jsonResponse(['ok' => false, 'erro' => 'A conta do Mercado Livre deste anúncio precisa ser reconectada (Contas Mercado Livre).'], 409);
        }

        $modo = (string) $this->request->input('modo', 'auto');
        $termo = mb_substr(trim((string) $this->request->input('termo', '')), 0, 3000, 'UTF-8');
        $atualizar = (string) $this->request->input('atualizar', '') === '1';

        session_write_close();
        @set_time_limit(90);

        $resultado = (new ComparadorConcorrentes($api))->comparar($anuncio->mlItemId, $modo, $termo, $atualizar);

        // Aproveita a leitura do proprio anuncio pra atualizar a copia local.
        if (!empty($resultado['meu_item_bruto']['id'])) {
            Anuncio::upsertDoMl($anuncio->lojaId, $anuncio->mlContaId, $resultado['meu_item_bruto']);
        }

        unset($resultado['meu_item_bruto']);

        // Os concorrentes achados passam a ser acompanhados sozinhos (o cron
        // atualiza o preco deles). Falha aqui nao derruba a comparacao.
        try {
            if ($resultado['ok'] && empty($resultado['cache']['reaproveitado'])) {
                AnuncioConcorrente::salvarDaComparacao($loja->id, $anuncio->id, (array) ($resultado['concorrentes'] ?? []));
            }

            $resultado['acompanhados'] = AnuncioConcorrente::doAnuncio($anuncio->id, $loja->id);
        } catch (\Throwable $erro) {
            error_log('[hub] concorrentes acompanhados: ' . $erro->getMessage());
            $resultado['acompanhados'] = [];
        }

        $this->jsonResponse($resultado, $resultado['ok'] ? 200 : 502);
    }

    public function show(string $id): void
    {
        [$usuario, $loja] = $this->contexto();
        $anuncio = Anuncio::find((int) $id, $loja->id);

        if ($anuncio === null) {
            Session::flash('anuncios_erro', 'Anúncio não encontrado.');
            $this->redirect('/dashboard/anuncios');
        }

        echo $this->view('dashboard.anuncios.show', [
            'pageTitle' => 'Anúncio ' . $anuncio->mlItemId . ' - KADOSYS Hub',
            'activeMenu' => 'anuncios',
            'user' => $usuario,
            'loja' => $loja,
            'anuncio' => $anuncio,
            'historico' => AnuncioAlteracao::doAnuncio($anuncio->id, $loja->id),
            'csrf' => Csrf::field(),
            'csrfToken' => Csrf::token(),
            'scripts' => ['comparar.js'],
            'sucesso' => Session::flash('anuncios_sucesso'),
            'erro' => Session::flash('anuncios_erro'),
        ], 'dashboard');
    }

    /** Atualiza preco e/ou estoque (so os campos que mudaram). */
    public function atualizar(string $id): void
    {
        [$usuario, $loja] = $this->contexto();
        $anuncio = $this->anuncioParaEdicao((int) $id, $loja);

        $novoPreco = $this->lerPreco((string) $this->request->input('preco', ''));
        $estoqueBruto = trim((string) $this->request->input('estoque', ''));
        $novoEstoque = $estoqueBruto === '' ? null : filter_var($estoqueBruto, FILTER_VALIDATE_INT);

        if ($novoPreco === false) {
            $this->falhar('Preço inválido - use um valor maior que zero, ex.: 129,90.');
        }

        if ($novoEstoque === false || ($novoEstoque !== null && ($novoEstoque < 0 || $novoEstoque > self::ESTOQUE_MAX))) {
            $this->falhar('Estoque inválido - use um número inteiro entre 0 e ' . self::ESTOQUE_MAX . '.');
        }

        $mudouPreco = $novoPreco !== null && abs($novoPreco - $anuncio->preco) >= 0.005;
        $mudouEstoque = $novoEstoque !== null && $novoEstoque !== $anuncio->estoque;

        if ($mudouEstoque && $anuncio->temVariacoes()) {
            $this->falhar('Este anúncio tem variações (cor/tamanho): o estoque é por variação e deve ser alterado direto no Mercado Livre.');
        }

        if ($mudouEstoque && $anuncio->logistica === 'fulfillment') {
            $this->falhar('Anúncio no Mercado Envios Full: o estoque é controlado pelo armazém do Mercado Livre e não pode ser alterado por aqui.');
        }

        if (!$mudouPreco && !$mudouEstoque) {
            Session::flash('anuncios_sucesso', 'Nada mudou - preço e estoque já estavam com esses valores.');
            $this->voltar($anuncio);
        }

        $api = $this->apiDaConta($anuncio, $loja);
        $payload = [];

        if ($mudouPreco) {
            if ($anuncio->temVariacoes()) {
                // Com variacoes o preco vai em cada variacao (todas com o
                // mesmo valor) - pega os IDs atuais direto da API.
                $item = $api->buscarItem($anuncio->mlItemId);

                if ($item['status'] !== 200) {
                    $this->falhar('Não foi possível ler o anúncio no Mercado Livre: ' . MercadoLivreClient::mensagemErro($item));
                }

                $payload['variations'] = array_map(
                    static fn (array $v) => ['id' => $v['id'], 'price' => $novoPreco],
                    $item['body']['variations'] ?? []
                );
            } else {
                $payload['price'] = $novoPreco;
            }
        }

        if ($mudouEstoque) {
            $payload['available_quantity'] = $novoEstoque;
        }

        $resposta = $api->atualizarItem($anuncio->mlItemId, $payload);

        if ($resposta['status'] !== 200) {
            $this->falhar('O Mercado Livre não aceitou a alteração: ' . MercadoLivreClient::mensagemErro($resposta));
        }

        $this->gravarRetorno($anuncio, $resposta['body'], ['preco' => $novoPreco, 'estoque' => $novoEstoque]);

        if ($mudouPreco) {
            AnuncioAlteracao::registrar($loja->id, $anuncio->id, $usuario->id, 'preco', self::moeda($anuncio->preco), self::moeda($novoPreco));
        }

        if ($mudouEstoque) {
            AnuncioAlteracao::registrar($loja->id, $anuncio->id, $usuario->id, 'estoque', (string) $anuncio->estoque, (string) $novoEstoque);
        }

        Session::flash('anuncios_sucesso', 'Anúncio ' . $anuncio->mlItemId . ' atualizado no Mercado Livre.');
        $this->voltar($anuncio);
    }

    /** Pausar / reativar. */
    public function status(string $id): void
    {
        [$usuario, $loja] = $this->contexto();
        $anuncio = $this->anuncioParaEdicao((int) $id, $loja);
        $acao = (string) $this->request->input('acao', '');

        if ($acao === 'pausar' && $anuncio->podePausar()) {
            $novoStatus = 'paused';
        } elseif ($acao === 'reativar' && $anuncio->podeReativar()) {
            $novoStatus = 'active';
        } else {
            $this->falhar('Ação inválida para o status atual do anúncio.');
        }

        if ($novoStatus === 'active' && $anuncio->estoque <= 0) {
            $this->falhar('Não é possível reativar um anúncio sem estoque - informe o estoque antes.');
        }

        $resposta = $this->apiDaConta($anuncio, $loja)->atualizarItem($anuncio->mlItemId, ['status' => $novoStatus]);

        if ($resposta['status'] !== 200) {
            $this->falhar('O Mercado Livre não aceitou a alteração: ' . MercadoLivreClient::mensagemErro($resposta));
        }

        $this->gravarRetorno($anuncio, $resposta['body'], ['status' => $novoStatus]);
        AnuncioAlteracao::registrar(
            $loja->id,
            $anuncio->id,
            $usuario->id,
            'status',
            Anuncio::STATUS[$anuncio->status][0] ?? $anuncio->status,
            Anuncio::STATUS[$novoStatus][0]
        );

        Session::flash('anuncios_sucesso', sprintf(
            'Anúncio %s %s no Mercado Livre.',
            $anuncio->mlItemId,
            $novoStatus === 'paused' ? 'pausado' : 'reativado'
        ));
        $this->voltar($anuncio);
    }

    // ------------------------------------------------------------------

    private function anuncioParaEdicao(int $id, Loja $loja): Anuncio
    {
        if (!Csrf::verify($this->request->input('_csrf_token'))) {
            $this->falhar('Sessão expirada. Tente novamente.');
        }

        $anuncio = Anuncio::find($id, $loja->id);

        if ($anuncio === null) {
            $this->falhar('Anúncio não encontrado.');
        }

        if (!$anuncio->editavel()) {
            $this->falhar('Só anúncios ativos ou pausados podem ser alterados (este está "' . $anuncio->statusLabel() . '").');
        }

        return $anuncio;
    }

    private function apiDaConta(Anuncio $anuncio, Loja $loja): MercadoLivreClient
    {
        $conta = ContaMl::find($anuncio->mlContaId, $loja->id);
        $api = $conta?->clienteAutenticado(new MercadoLivreClient());

        if ($api === null) {
            $this->falhar('A conta do Mercado Livre deste anúncio precisa ser reconectada (Contas Mercado Livre).');
        }

        return $api;
    }

    /**
     * Usa o item devolvido pelo PUT (estado real, ja com o que o Mercado
     * Livre aplicou). Se a resposta vier incompleta, grava so os campos
     * alterados.
     */
    private function gravarRetorno(Anuncio $anuncio, array $itemApi, array $campos): void
    {
        if (!empty($itemApi['id'])) {
            Anuncio::upsertDoMl($anuncio->lojaId, $anuncio->mlContaId, $itemApi);

            return;
        }

        Anuncio::atualizarLocal($anuncio->id, $anuncio->lojaId, array_filter($campos, static fn ($v) => $v !== null));
    }

    /**
     * Aceita "129,90", "1.299,90", "129.90" e "129". Retorna null se veio
     * vazio (campo nao alterado) e false se invalido.
     */
    private function lerPreco(string $valor): float|false|null
    {
        $valor = trim(str_replace(['R$', ' '], '', $valor));

        if ($valor === '') {
            return null;
        }

        if (str_contains($valor, ',')) {
            $valor = str_replace(['.', ','], ['', '.'], $valor);
        }

        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $valor)) {
            return false;
        }

        $preco = round((float) $valor, 2);

        return $preco > 0 ? $preco : false;
    }

    private static function moeda(float $valor): string
    {
        return 'R$ ' . number_format($valor, 2, ',', '.');
    }

    private function falhar(string $mensagem): never
    {
        Session::flash('anuncios_erro', $mensagem);
        $this->voltar(null);
    }

    /**
     * Volta pra tela de origem (listagem com os mesmos filtros, ou o
     * detalhe do anuncio) - so aceita caminho interno do proprio painel.
     */
    private function voltar(?Anuncio $anuncio): never
    {
        $voltar = (string) $this->request->input('voltar', '');
        $base = $this->config['base_path'] ?? '';

        if ($voltar !== '' && preg_match('#^/[^/\\\\]#', $voltar) && str_starts_with($voltar, $base . '/dashboard/anuncios')) {
            header('Location: ' . $voltar);
            exit;
        }

        $this->redirect($anuncio !== null ? '/dashboard/anuncios/' . $anuncio->id : '/dashboard/anuncios');
    }

    /** @return array{0: User, 1: Loja} */
    private function contexto(): array
    {
        $usuario = (new Auth($this->config))->user();
        $loja = $usuario !== null ? Loja::find($usuario->lojaId) : null;

        if ($usuario === null || $loja === null) {
            $this->redirect('/login');
        }

        return [$usuario, $loja];
    }
}
