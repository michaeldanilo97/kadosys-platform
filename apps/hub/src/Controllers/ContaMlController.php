<?php

declare(strict_types=1);

namespace Hub\Controllers;

use Hub\Core\Auth;
use Hub\Core\Controller;
use Hub\Core\ComparadorConcorrentes;
use Hub\Core\Csrf;
use Hub\Core\DiagnosticoMl;
use Hub\Core\MercadoLivreClient;
use Hub\Core\Session;
use Hub\Models\Anuncio;
use Hub\Models\ContaMl;
use Hub\Models\Loja;
use Hub\Models\Plano;
use Hub\Models\User;

/**
 * Contas do Mercado Livre conectadas pela loja: listagem, conexao via
 * OAuth 2.0 (com PKCE + state anti-CSRF guardados na sessao) e
 * desconexao.
 *
 * Fluxo: "Conectar conta" -> /dashboard/mercadolivre/conectar (gera
 * state + code_verifier e manda pro site do Mercado Livre) -> vendedor
 * autoriza -> Mercado Livre volta em /dashboard/mercadolivre/callback
 * com ?code&state -> troca o code por tokens, busca /users/me, salva a
 * conta e ja manda pra tela de anuncios com a primeira sincronizacao
 * comecando sozinha.
 */
final class ContaMlController extends Controller
{
    private const SESSION_OAUTH = '_ml_oauth';

    /** Tempo maximo entre clicar em "Conectar" e voltar do Mercado Livre. */
    private const OAUTH_TTL_SEGUNDOS = 900;

    public function index(): void
    {
        [$usuario, $loja] = $this->contexto();
        $client = new MercadoLivreClient();
        $this->conferirContas($loja->id, $client);

        echo $this->view('dashboard.contas.index', [
            'pageTitle' => 'Contas Mercado Livre - KADOSYS Hub',
            'activeMenu' => 'contas',
            'user' => $usuario,
            'loja' => $loja,
            'contas' => ContaMl::daLoja($loja->id),
            'limite' => Plano::limiteContasMl($loja->plano),
            'planoLabel' => Plano::label($loja->plano),
            'integracaoConfigurada' => $client->configurado(),
            'csrf' => Csrf::field(),
            'sucesso' => Session::flash('contas_sucesso'),
            'erro' => Session::flash('contas_erro'),
        ], 'dashboard');
    }

    public function conectar(): void
    {
        [, $loja] = $this->contexto();
        $client = new MercadoLivreClient();

        if (!$client->configurado()) {
            Session::flash('contas_erro', 'A integração com o Mercado Livre ainda não foi configurada pela Kadosys. Tente novamente mais tarde.');
            $this->redirect('/dashboard/contas');
        }

        $reconectar = (int) $this->request->input('reconectar', 0);
        $contaReconectar = $reconectar > 0 ? ContaMl::find($reconectar, $loja->id) : null;

        // Reconectar uma conta que ja ocupa vaga nao conta de novo pro
        // limite; conectar uma nova, sim.
        if ($contaReconectar === null && ContaMl::contarAtivas($loja->id) >= Plano::limiteContasMl($loja->plano)) {
            Session::flash('contas_erro', $this->mensagemLimite($loja));
            $this->redirect('/dashboard/contas');
        }

        $state = bin2hex(random_bytes(16));
        $codeVerifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');

        Session::set(self::SESSION_OAUTH, [
            'state' => $state,
            'code_verifier' => $codeVerifier,
            'criado_em' => time(),
        ]);

        header('Location: ' . $client->urlAutorizacao($state, $codeVerifier));
        exit;
    }

    public function callback(): void
    {
        [, $loja] = $this->contexto();
        $oauth = Session::get(self::SESSION_OAUTH);
        Session::remove(self::SESSION_OAUTH);

        $state = (string) $this->request->input('state', '');
        $code = (string) $this->request->input('code', '');

        if (!is_array($oauth) || $state === '' || !hash_equals((string) ($oauth['state'] ?? ''), $state)
            || time() - (int) ($oauth['criado_em'] ?? 0) > self::OAUTH_TTL_SEGUNDOS) {
            Session::flash('contas_erro', 'A conexão expirou ou não foi iniciada por aqui. Clique em "Conectar conta" de novo.');
            $this->redirect('/dashboard/contas');
        }

        if ($code === '') {
            // Vendedor clicou em "Cancelar" na tela do Mercado Livre
            // (volta com ?error=access_denied).
            Session::flash('contas_erro', 'A autorização foi cancelada no Mercado Livre - nenhuma conta foi conectada.');
            $this->redirect('/dashboard/contas');
        }

        $client = new MercadoLivreClient();
        $token = $client->trocarCodigo($code, (string) $oauth['code_verifier']);

        if ($token['status'] !== 200 || empty($token['body']['access_token'])) {
            Session::flash('contas_erro', 'O Mercado Livre recusou a conexão: ' . MercadoLivreClient::mensagemErro($token));
            $this->redirect('/dashboard/contas');
        }

        $usuarioMl = $client->comToken((string) $token['body']['access_token'])->usuarioAtual();

        if ($usuarioMl['status'] !== 200 || empty($usuarioMl['body']['id'])) {
            Session::flash('contas_erro', 'Conexão autorizada, mas não foi possível ler os dados da conta: ' . MercadoLivreClient::mensagemErro($usuarioMl));
            $this->redirect('/dashboard/contas');
        }

        $mlUserId = (int) $usuarioMl['body']['id'];

        // O limite e checado de novo aqui porque so agora sabemos QUAL
        // conta foi autorizada (o vendedor pode ter entrado com outra
        // conta na tela do Mercado Livre, diferente da que queria
        // reconectar).
        if (!ContaMl::existeNaLoja($loja->id, $mlUserId)
            && ContaMl::contarAtivas($loja->id) >= Plano::limiteContasMl($loja->plano)) {
            Session::flash('contas_erro', $this->mensagemLimite($loja));
            $this->redirect('/dashboard/contas');
        }

        if (empty($token['body']['refresh_token'])) {
            // Sem offline_access o token morre em 6h - conecta mesmo
            // assim, mas avisa.
            Session::flash('contas_erro', 'Atenção: o Mercado Livre não liberou acesso contínuo (offline_access). A conexão vai expirar em algumas horas.');
        }

        $contaId = ContaMl::salvarConexao($loja->id, $token['body'], $usuarioMl['body'], $client->segredo());

        Session::flash('anuncios_sucesso', sprintf(
            'Conta "%s" conectada! Estamos trazendo seus anúncios do Mercado Livre...',
            (string) ($usuarioMl['body']['nickname'] ?? $mlUserId)
        ));
        $this->redirect('/dashboard/anuncios?sincronizar=' . $contaId);
    }

    public function desconectar(string $id): void
    {
        [, $loja] = $this->contexto();

        if (!Csrf::verify($this->request->input('_csrf_token'))) {
            Session::flash('contas_erro', 'Sessão expirada. Tente novamente.');
            $this->redirect('/dashboard/contas');
        }

        $conta = ContaMl::find((int) $id, $loja->id);

        if ($conta === null) {
            $this->redirect('/dashboard/contas');
        }

        ContaMl::desconectar($conta->id, $loja->id);
        Session::flash('contas_sucesso', sprintf(
            'Conta "%s" desconectada. Os anúncios dela saíram do painel (nada foi alterado no Mercado Livre).',
            $conta->nickname
        ));
        $this->redirect('/dashboard/contas');
    }

    /** Contas > "Diagnóstico da API": o que o Mercado Livre libera pra esta conta/aplicativo. */
    public function diagnostico(string $id): void
    {
        [$usuario, $loja] = $this->contexto();
        $conta = ContaMl::find((int) $id, $loja->id);

        if ($conta === null) {
            $this->redirect('/dashboard/contas');
        }

        $resultado = null;
        $relatorio = '';
        $api = $conta->conectada() ? $conta->clienteAutenticado(new MercadoLivreClient()) : null;

        if ($api !== null) {
            @set_time_limit(90);
            // Codigo ou link de um anuncio de outro vendedor (opcional) pra testar a leitura.
            $lido = ComparadorConcorrentes::interpretarEntrada((string) $this->request->input('concorrente', ''));
            $concorrente = $lido['item'] ?? null;
            $resultado = (new DiagnosticoMl($api, $conta->mlUserId, $conta->siteId))->executar(Anuncio::idsMlDaConta($conta->id, $loja->id, 2), $concorrente);
            $relatorio = DiagnosticoMl::relatorio($resultado, $api->appId(), $conta->mlUserId);
        }

        echo $this->view('dashboard.contas.diagnostico', [
            'pageTitle' => 'Diagnóstico da API - KADOSYS Hub',
            'activeMenu' => 'contas',
            'user' => $usuario,
            'loja' => $loja,
            'conta' => $conta,
            'resultado' => $resultado,
            'relatorio' => $relatorio,
            'concorrente' => (string) $this->request->input('concorrente', ''),
        ], 'dashboard');
    }

    /**
     * Confere no Mercado Livre se as contas "conectadas" ainda tem acesso
     * (o vendedor pode ter desvinculado o app por la). Uma vez a cada
     * poucos minutos por conta, pra nao gastar requisicoes a cada visita.
     */
    private function conferirContas(int $lojaId, MercadoLivreClient $client): void
    {
        if (!$client->configurado()) {
            return;
        }

        $conferidas = (array) Session::get('contas_conferidas', []);

        foreach (ContaMl::daLoja($lojaId) as $conta) {
            if (!$conta->conectada() || (($conferidas[$conta->id] ?? 0) > time() - 300 && !str_contains((string) $conta->ultimoErro, '401'))) {
                continue;
            }

            $conta->conferirAcesso($client);
            $conferidas[$conta->id] = time();
        }

        Session::set('contas_conferidas', $conferidas);
    }

    private function mensagemLimite(Loja $loja): string
    {
        $limite = Plano::limiteContasMl($loja->plano);

        return sprintf(
            'Seu plano %s permite %d conta%s do Mercado Livre conectada%s. Desconecte uma conta ou fale com a Kadosys pra mudar de plano.',
            Plano::label($loja->plano),
            $limite,
            $limite === 1 ? '' : 's',
            $limite === 1 ? '' : 's'
        );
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
