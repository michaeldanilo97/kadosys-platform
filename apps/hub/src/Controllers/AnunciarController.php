<?php

declare(strict_types=1);

namespace Hub\Controllers;

use Hub\Core\AnuncioCatalogo;
use Hub\Core\Auth;
use Hub\Core\Controller;
use Hub\Core\Csrf;
use Hub\Core\MercadoLivreClient;
use Hub\Core\Session;
use Hub\Models\Anuncio;
use Hub\Models\ContaMl;
use Hub\Models\Loja;
use Hub\Models\User;

/**
 * Anunciar a partir de um produto: o vendedor procura o produto (nome,
 * codigo de barras, link do catalogo ou link do anuncio de um
 * concorrente), abre a ficha oficial do catalogo e publica um anuncio
 * proprio nele, definindo preco, estoque, prazo de preparo, frete,
 * garantia e SKU. Ver Hub\Core\AnuncioCatalogo.
 */
final class AnunciarController extends Controller
{
    /** GET /dashboard/anunciar */
    public function index(): void
    {
        [$usuario, $loja] = $this->contexto();
        [$contas, $conta] = $this->contas($loja);
        $termo = mb_substr(trim((string) $this->request->input('q', '')), 0, 500, 'UTF-8');
        $busca = null;

        if ($conta !== null && $termo !== '') {
            $api = $conta->clienteAutenticado(new MercadoLivreClient());

            if ($api === null) {
                $busca = ['produtos' => [], 'termo' => $termo, 'aviso' => null, 'erro' => 'A conta ' . $conta->nickname . ' precisa ser reconectada (Contas Mercado Livre).'];
            } else {
                $nome = mb_substr(trim((string) $this->request->input('nome', '')), 0, 200, 'UTF-8');
                $busca = (new AnuncioCatalogo($api, $conta->siteId))->buscar($termo, $nome);

                if ($busca['ir_para'] !== null) {
                    $this->redirect('/dashboard/anunciar/produto/' . rawurlencode($busca['ir_para']) . '?conta=' . $conta->id);
                }
            }
        }

        echo $this->view('dashboard.anunciar.index', [
            'pageTitle' => 'Anunciar produto - KADOSYS Hub',
            'activeMenu' => 'anunciar',
            'user' => $usuario,
            'loja' => $loja,
            'contas' => $contas,
            'conta' => $conta,
            'termo' => $termo,
            'busca' => $busca,
            'erro' => Session::flash('anunciar_erro'),
        ], 'dashboard');
    }

    /** GET /dashboard/anunciar/produto/{id} */
    public function produto(string $id): void
    {
        [$usuario, $loja] = $this->contexto();
        [$contas, $conta, $produto] = $this->produtoDaConta($loja, $id);

        $dados = [
            'categoria_id' => (string) ($produto['categoria']['id'] ?? ''),
            'preco' => $produto['preco_vencedor'],
            'custo' => null,
            'estoque' => 1,
            'condicao' => 'new',
            'tipo' => 'gold_special',
            'prazo' => 0,
            'frete_gratis' => false,
            'garantia' => 'vendedor',
            'garantia_tempo' => 90,
            'garantia_unidade' => 'dias',
            'sku' => '',
            'descricao' => '',
        ];

        $this->formulario($usuario, $loja, $contas, $conta, $produto, $dados);
    }

    /** POST /dashboard/anunciar/produto/{id} - confere e publica. */
    public function publicar(string $id): void
    {
        [$usuario, $loja] = $this->contexto();

        if (!Csrf::verify($this->request->input('_csrf_token'))) {
            Session::flash('anunciar_erro', 'Sessão expirada. Tente novamente.');
            $this->redirect('/dashboard/anunciar/produto/' . rawurlencode($id));
        }

        [$contas, $conta, $produto, $api] = $this->produtoDaConta($loja, $id);
        ['dados' => $dados, 'erros' => $erros] = AnuncioCatalogo::lerFormulario($this->request->only(['categoria_id', 'preco', 'custo', 'estoque', 'condicao', 'tipo', 'prazo', 'frete_gratis', 'garantia', 'garantia_tempo', 'garantia_unidade', 'sku', 'descricao']));

        if ($produto['pai']) {
            $erros['produto'] = 'Escolha a variação (cor, tamanho etc.) antes de anunciar.';
        }

        if ($erros !== []) {
            $this->formulario($usuario, $loja, $contas, $conta, $produto, $dados, $erros);
        }

        @set_time_limit(60);

        // 1) Confere sem publicar. Algumas categorias usam o modelo "User
        // Products", que pede family_name no lugar de title.
        $item = AnuncioCatalogo::montarItem($produto, $dados);
        $validacao = $api->validarItem($item);

        if ($validacao['status'] >= 400 && AnuncioCatalogo::pedeNomeDaFamilia($validacao)) {
            $item = AnuncioCatalogo::montarItem($produto, $dados, true);
            $validacao = $api->validarItem($item);
        }

        if ($validacao['status'] >= 300) {
            $this->formulario($usuario, $loja, $contas, $conta, $produto, $dados, [], AnuncioCatalogo::problemas($validacao));
        }

        // 2) Publica.
        $criado = $api->criarItem($item);

        if (!in_array($criado['status'], [200, 201], true) || empty($criado['body']['id'])) {
            $this->formulario($usuario, $loja, $contas, $conta, $produto, $dados, [], AnuncioCatalogo::problemas($criado));
        }

        $itemId = (string) $criado['body']['id'];
        $avisos = [];

        if ($dados['descricao'] !== '') {
            $descricao = $api->criarDescricao($itemId, $dados['descricao']);

            if (!in_array($descricao['status'], [200, 201], true)) {
                $avisos[] = 'A descrição não foi aceita: ' . MercadoLivreClient::mensagemErro($descricao) . ' - adicione direto no Mercado Livre.';
            }
        }

        Anuncio::upsertDoMl($loja->id, $conta->id, $criado['body']);
        $localId = Anuncio::idPeloItemMl($loja->id, $itemId);

        Session::flash('anuncios_sucesso', trim(sprintf(
            'Anúncio %s publicado na conta %s%s. %s',
            $itemId,
            $conta->nickname,
            ($criado['body']['status'] ?? '') !== 'active' ? ' (o Mercado Livre ainda está revisando)' : '',
            implode(' ', $avisos)
        )));

        $this->redirect($localId !== null ? '/dashboard/anuncios/' . $localId : '/dashboard/anuncios');
    }

    /** POST /dashboard/anunciar/tarifa (JSON) - tarifa de venda e lucro estimado. */
    public function tarifa(): void
    {
        [, $loja] = $this->contexto();

        if (!Csrf::verify($this->request->input('_csrf_token'))) {
            $this->jsonResponse(['ok' => false, 'erro' => 'Sessão expirada. Recarregue a página.'], 419);
        }

        $conta = ContaMl::find((int) $this->request->input('conta', 0), $loja->id);
        $api = $conta?->conectada() ? $conta->clienteAutenticado(new MercadoLivreClient()) : null;
        $preco = AnuncioCatalogo::lerPreco((string) $this->request->input('preco', ''));
        $categoria = strtoupper(trim((string) $this->request->input('categoria_id', '')));

        if ($api === null) {
            $this->jsonResponse(['ok' => false, 'erro' => 'Conta desconectada.'], 409);
        }

        if ($preco === false || !preg_match('/^ML[A-Z]\d{3,}$/', $categoria)) {
            $this->jsonResponse(['ok' => false, 'erro' => 'Informe preço e categoria.'], 422);
        }

        session_write_close();

        $this->jsonResponse((new AnuncioCatalogo($api, $conta->siteId))->tarifas($preco, $categoria));
    }

    // ------------------------------------------------------------------

    private function formulario(User $usuario, Loja $loja, array $contas, ContaMl $conta, array $produto, array $dados, array $erros = [], ?array $problemas = null): never
    {
        echo $this->view('dashboard.anunciar.produto', [
            'pageTitle' => 'Anunciar ' . $produto['nome'] . ' - KADOSYS Hub',
            'activeMenu' => 'anunciar',
            'user' => $usuario,
            'loja' => $loja,
            'contas' => $contas,
            'conta' => $conta,
            'produto' => $produto,
            'dados' => $dados,
            'erros' => $erros,
            'problemas' => $problemas,
            'csrf' => Csrf::field(),
            'csrfToken' => Csrf::token(),
            'erro' => Session::flash('anunciar_erro'),
            'scripts' => ['anunciar.js'],
        ], 'dashboard');
        exit;
    }

    /** @return array{0: array<int, ContaMl>, 1: ContaMl, 2: array, 3: MercadoLivreClient} */
    private function produtoDaConta(Loja $loja, string $id): array
    {
        [$contas, $conta] = $this->contas($loja);

        if ($conta === null) {
            Session::flash('anunciar_erro', 'Conecte uma conta do Mercado Livre antes de anunciar.');
            $this->redirect('/dashboard/anunciar');
        }

        $api = $conta->clienteAutenticado(new MercadoLivreClient());

        if ($api === null) {
            Session::flash('anunciar_erro', 'A conta ' . $conta->nickname . ' precisa ser reconectada (Contas Mercado Livre).');
            $this->redirect('/dashboard/anunciar');
        }

        $resultado = (new AnuncioCatalogo($api, $conta->siteId))->produto(strtoupper(trim($id)));

        if (!$resultado['ok']) {
            Session::flash('anunciar_erro', $resultado['erro']);
            $this->redirect('/dashboard/anunciar');
        }

        return [$contas, $conta, $resultado['produto'], $api];
    }

    /** @return array{0: array<int, ContaMl>, 1: ?ContaMl} contas conectadas e a escolhida (?conta=) */
    private function contas(Loja $loja): array
    {
        $contas = array_values(array_filter(ContaMl::daLoja($loja->id), static fn (ContaMl $c) => $c->conectada()));
        $escolhida = (int) $this->request->input('conta', 0);

        foreach ($contas as $c) {
            if ($c->id === $escolhida) {
                return [$contas, $c];
            }
        }

        return [$contas, $contas[0] ?? null];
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
