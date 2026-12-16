<?php

declare(strict_types=1);

namespace Hub\Controllers;

use Hub\Core\AnuncioCatalogo;
use Hub\Core\Auth;
use Hub\Core\Controller;
use Hub\Core\Csrf;
use Hub\Core\MercadoLivreClient;
use Hub\Core\Session;
use Hub\Core\SimuladorLucro;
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
        [$contas, $conta, $produto, $api] = $this->produtoDaConta($loja, $id);
        $categoriaId = (string) ($produto['categoria']['id'] ?? '');
        $medidas = $produto['medidas'] ?? ($categoriaId !== '' ? (new AnuncioCatalogo($api, $conta->siteId))->medidasDaCategoria($categoriaId) : null);

        $dados = self::camposDaSimulacao($medidas) + [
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
        $dados += self::camposDaSimulacao($this->medidasInformadas(), (string) $this->request->input('logistica', 'drop_off'));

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

        // body.invalid_fields: o Mercado Livre nao diz qual campo. Descobre
        // conferindo de novo sem cada parte opcional.
        if ($validacao['status'] >= 400 && (AnuncioCatalogo::camposInvalidos($validacao) || AnuncioCatalogo::semMotivoClaro($validacao))) {
            [$item, $validacao] = $this->isolarCampoInvalido($api, $item, $validacao);
        }

        if ($validacao['status'] >= 300) {
            error_log('[hub anunciar] validate ' . $validacao['status'] . ' ' . $produto['id'] . ': ' . mb_substr((string) json_encode($validacao['body'], JSON_UNESCAPED_UNICODE), 0, 2000, 'UTF-8'));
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

    /** POST /dashboard/anunciar/tarifa (JSON) - tarifa, frete, impostos, lucro e preco minimo. */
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
        $tipo = (string) $this->request->input('tipo', 'gold_special');
        $condicao = (string) $this->request->input('condicao', 'new');
        $logistica = (string) $this->request->input('logistica', 'drop_off');

        if ($api === null) {
            $this->jsonResponse(['ok' => false, 'erro' => 'Conta desconectada.'], 409);
        }

        if ($preco === false || !preg_match('/^ML[A-Z]\d{3,}$/', $categoria)) {
            $this->jsonResponse(['ok' => false, 'erro' => 'Informe preço e categoria.'], 422);
        }

        $numero = function (string $campo, float $max): float {
            $valor = trim((string) $this->request->input($campo, ''));
            $lido = $valor === '' ? 0.0 : AnuncioCatalogo::lerPreco($valor);

            return $lido === false ? 0.0 : min($lido, $max);
        };

        session_write_close();

        $simulador = new SimuladorLucro(
            $api,
            new AnuncioCatalogo($api, $conta->siteId),
            $conta->mlUserId,
            $categoria,
            isset(AnuncioCatalogo::TIPOS[$tipo]) ? $tipo : 'gold_special',
            isset(AnuncioCatalogo::CONDICOES[$condicao]) ? $condicao : 'new',
            (string) $this->request->input('frete_gratis', '') === '1',
            $this->medidasInformadas(),
            isset(SimuladorLucro::LOGISTICAS[$logistica]) ? $logistica : 'drop_off',
        );

        $this->jsonResponse($simulador->simular($preco, [
            'custo' => $numero('custo', 1e7),
            'outros' => $numero('outros', 1e7),
            'imposto' => $numero('imposto', 90),
            'margem' => $numero('margem', 90),
        ]));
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

    /**
     * Confere de novo tirando/ajustando uma parte por vez. Partes que o
     * catalogo ja supre (site_id, titulo, retirada no local, codigo da
     * garantia) sao tiradas de vez se isso resolver; para as demais so
     * aponta qual campo foi recusado.
     *
     * @return array{0: array, 1: array} item e resposta finais
     */
    private function isolarCampoInvalido(MercadoLivreClient $api, array $item, array $resposta): array
    {
        $seguros = [
            static function (array $i): ?array { if (!isset($i['site_id'])) { return null; } unset($i['site_id']); return $i; },
            static function (array $i): ?array { if (!isset($i['shipping']['local_pick_up'])) { return null; } unset($i['shipping']['local_pick_up']); return $i; },
            static function (array $i): ?array {
                $mudou = false;
                foreach ($i['sale_terms'] ?? [] as $k => $t) {
                    if (isset($t['value_id'])) { unset($i['sale_terms'][$k]['value_id']); $mudou = true; }
                }
                return $mudou ? $i : null;
            },
            static function (array $i): ?array { if (!isset($i['title'])) { return null; } unset($i['title']); return $i; },
        ];

        foreach ($seguros as $ajuste) {
            $teste = $ajuste($item);

            if ($teste === null) {
                continue;
            }

            $nova = $api->validarItem($teste);

            if ($nova['status'] < 300) {
                return [$teste, $nova];
            }

            // Mantem o ajuste se o erro deixou de ser de campo invalido.
            if (!AnuncioCatalogo::camposInvalidos($nova) && !AnuncioCatalogo::semMotivoClaro($nova)) {
                return [$teste, $nova];
            }

            $item = $teste;
        }

        $partes = [
            'sale_terms' => 'garantia / prazo de preparo',
            'shipping' => 'frete',
            'attributes' => 'SKU',
            'condition' => 'condição',
        ];

        foreach ($partes as $campo => $nome) {
            if (!isset($item[$campo])) {
                continue;
            }

            $teste = $item;
            unset($teste[$campo]);

            if ($api->validarItem($teste)['status'] < 300) {
                $resposta['body']['cause'] = is_array($resposta['body']['cause'] ?? null) ? $resposta['body']['cause'] : [];
                $resposta['body']['cause'][] = [
                    'type' => 'error',
                    'code' => $campo,
                    'message' => 'O Mercado Livre recusou o campo ' . $nome . ' (' . $campo . '): ' . trim((string) ($resposta['body']['error'] ?? $resposta['body']['message'] ?? '')),
                ];

                return [$item, $resposta];
            }
        }

        // Tipo de anuncio nao liberado pra conta/categoria?
        $outroTipo = ($item['listing_type_id'] ?? '') === 'gold_pro' ? 'gold_special' : 'gold_pro';
        $teste = ['listing_type_id' => $outroTipo] + $item;

        if ($api->validarItem($teste)['status'] < 300) {
            $resposta['body']['cause'] = is_array($resposta['body']['cause'] ?? null) ? $resposta['body']['cause'] : [];
            $resposta['body']['cause'][] = [
                'type' => 'error',
                'code' => 'listing_type_id',
                'message' => 'O tipo ' . (AnuncioCatalogo::TIPOS[$item['listing_type_id']] ?? $item['listing_type_id']) . ' não foi aceito para este produto/conta - escolha ' . AnuncioCatalogo::TIPOS[$outroTipo] . ' e publique de novo.',
            ];
        }

        return [$item, $resposta];
    }

    /** @return array{0: int, 1: int, 2: int, 3: int}|null altura, largura, comprimento (cm), peso (g) */
    private function medidasInformadas(): ?array
    {
        $medidas = [];

        foreach (['altura' => 300, 'largura' => 300, 'comprimento' => 300, 'peso' => 100000] as $campo => $max) {
            $valor = filter_var($this->request->input($campo, ''), FILTER_VALIDATE_INT);

            if ($valor === false || $valor < 1 || $valor > $max) {
                return null;
            }

            $medidas[] = $valor;
        }

        return $medidas;
    }

    private static function camposDaSimulacao(?array $medidas, string $logistica = 'drop_off'): array
    {
        return [
            'altura' => $medidas[0] ?? null,
            'largura' => $medidas[1] ?? null,
            'comprimento' => $medidas[2] ?? null,
            'peso' => $medidas[3] ?? null,
            'logistica' => isset(SimuladorLucro::LOGISTICAS[$logistica]) ? $logistica : 'drop_off',
        ];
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
