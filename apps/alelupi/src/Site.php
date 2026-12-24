<?php

declare(strict_types=1);

namespace Alelupi;

/** Rotas e paginas do site. */
final class Site
{
    public function atender(string $metodo, string $uri): void
    {
        $caminho = '/' . trim((string) parse_url($uri, PHP_URL_PATH), '/');

        if ($metodo === 'POST' && !Sessao::csrfOk($_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? null))) {
            $this->erro(419, 'A página ficou aberta muito tempo. Volte e tente de novo.');

            return;
        }

        $rotas = [
            'GET /' => 'inicio',
            'GET /videos' => 'videos',
            'GET /turma' => 'turma',
            'GET /brincar' => 'brincar',
            'GET /mapa' => 'mapa',
            'GET /pais' => 'pais',
            'GET /privacidade' => 'privacidade',
            'GET /entrar' => 'entrarForm',
            'POST /entrar' => 'entrar',
            'GET /criar' => 'criarForm',
            'POST /criar' => 'criar',
            'POST /sair' => 'sair',
            'GET /cantinho' => 'cantinho',
            'GET /cantinho/quiz' => 'quizzes',
            'GET /cantinho/memoria' => 'memoria',
            'POST /cantinho/resultado' => 'resultado',
            'POST /cantinho/apagar' => 'apagar',
            'GET /cantinho/amiguinho' => 'amiguinho',
            'POST /cantinho/amiguinho' => 'amiguinhoGuardar',
            'GET /cantinho/pintar' => 'desenhos',
            'GET /cantinho/quebra-cabeca' => 'quebraCabeca',
            'GET /contato' => 'contatoForm',
            'POST /contato' => 'contato',
            'GET /admin' => 'admin',
            'POST /admin/entrar' => 'adminEntrar',
            'POST /admin/sair' => 'adminSair',
            'POST /admin/configurar' => 'adminConfigurar',
            'POST /admin/mensagem' => 'adminMensagem',
        ];

        if (isset($rotas[$metodo . ' ' . $caminho])) {
            $this->{$rotas[$metodo . ' ' . $caminho]}();

            return;
        }

        if ($metodo === 'GET' && preg_match('~^/cantinho/quiz/(\d{1,3})$~', $caminho, $m)) {
            $this->quiz((int) $m[1]);

            return;
        }

        if ($metodo === 'GET' && preg_match('~^/cantinho/pintar/([a-z0-9-]{1,30})$~', $caminho, $m)) {
            $this->pintar($m[1]);

            return;
        }

        if ($metodo === 'GET' && preg_match('~^/brincar/([a-z]{1,20})$~', $caminho, $m)) {
            $this->brincadeira($m[1]);

            return;
        }

        $this->erro(404, 'Essa página se escondeu! Vamos voltar para o começo?');
    }

    private function inicio(): void
    {
        $yt = Youtube::videos();
        $this->render('inicio', ['titulo' => null, 'yt' => $yt, 'pagina' => 'inicio', 'frase' => Datas::fraseDoDia(), 'proxima' => Datas::proxima()]);
    }

    private function videos(): void
    {
        $this->render('videos', ['titulo' => 'Vídeos', 'yt' => Youtube::videos(), 'pagina' => 'videos']);
    }

    private function turma(): void
    {
        $this->render('turma', ['titulo' => 'A Turma do Alelupi', 'pagina' => 'turma']);
    }

    /** Mapa com uma parada para cada historia. */
    private function mapa(): void
    {
        $ids = [];

        foreach (Youtube::videos()['videos'] as $v) {
            if ($v['numero'] !== null && $v['id'] !== null) {
                $ids[$v['numero']] ??= ['id' => $v['id'], 'titulo' => $v['titulo']];
            }
        }

        $p = $this->perfil();
        $this->render('mapa', ['titulo' => 'O caminho das histórias', 'pagina' => 'mapa', 'ids' => $ids, 'conquistas' => $p !== null ? Perfil::conquistas($p['id']) : []]);
    }

    /** Brincadeiras abertas, sem precisar entrar. */
    private function brincar(): void
    {
        $this->render('brincar', ['titulo' => 'Brincar', 'pagina' => 'brincar']);
    }

    private function brincadeira(string $chave): void
    {
        $b = App::conteudo('brincadeiras')[$chave] ?? null;

        if ($b === null) {
            $this->erro(404, 'Essa brincadeira ainda não existe.');

            return;
        }

        $this->render('brincadeira', ['titulo' => $b['nome'], 'pagina' => 'brincar', 'chave' => $chave, 'b' => $b]);
    }

    private function pais(): void
    {
        $this->render('pais', ['titulo' => 'Para pais e igrejas', 'pagina' => 'pais']);
    }

    private function privacidade(): void
    {
        $this->render('privacidade', ['titulo' => 'Privacidade', 'pagina' => 'pais']);
    }

    private function entrarForm(?string $erro = null, string $apelido = ''): void
    {
        if ($this->perfil() !== null) {
            $this->ir('/cantinho');
        }

        $this->render('entrar', ['titulo' => 'Entrar', 'pagina' => 'cantinho', 'erro' => $erro, 'apelido' => $apelido]);
    }

    private function entrar(): void
    {
        $apelido = (string) ($_POST['apelido'] ?? '');
        $r = Perfil::entrar($apelido, $this->figuras(), $this->ip());

        if (is_string($r)) {
            http_response_code(422);
            $this->entrarForm($r, Perfil::limparApelido($apelido));

            return;
        }

        Sessao::entrar($r);
        $this->ir('/cantinho');
    }

    private function criarForm(?string $erro = null, array $v = []): void
    {
        $this->render('criar', ['titulo' => 'Criar meu cantinho', 'pagina' => 'cantinho', 'erro' => $erro, 'v' => $v]);
    }

    private function criar(): void
    {
        $v = ['apelido' => Perfil::limparApelido((string) ($_POST['apelido'] ?? '')), 'avatar' => (string) ($_POST['avatar'] ?? '')];

        if (($_POST['responsavel'] ?? '') !== '1') {
            http_response_code(422);
            $this->criarForm('Peça para um adulto (pai, mãe ou responsável) marcar a autorização.', $v);

            return;
        }

        $r = Perfil::criar($v['apelido'], $v['avatar'], $this->figuras());

        if (is_string($r)) {
            http_response_code(422);
            $this->criarForm($r, $v);

            return;
        }

        Sessao::entrar($r);
        Sessao::aviso('oba');
        $this->ir('/cantinho');
    }

    private function sair(): void
    {
        Sessao::sair();
        $this->ir('/');
    }

    private function cantinho(): void
    {
        $p = $this->exigirPerfil();
        $this->render('cantinho/inicio', ['titulo' => 'Meu cantinho', 'pagina' => 'cantinho', 'perfil' => $p,
            'conquistas' => Perfil::conquistas($p['id']), 'novo' => Sessao::aviso() === 'oba', 'amiguinho' => Amiguinho::buscar($p['id']), 'scripts' => ['amiguinho-arte', 'amiguinho']]);
    }

    private function quizzes(): void
    {
        $p = $this->exigirPerfil();
        $this->render('cantinho/quizzes', ['titulo' => 'Quiz da Bíblia', 'pagina' => 'cantinho', 'perfil' => $p, 'conquistas' => Perfil::conquistas($p['id'])]);
    }

    private function quiz(int $n): void
    {
        $p = $this->exigirPerfil();
        $q = App::conteudo('quizzes')[$n] ?? null;
        $video = App::conteudo('videos')[$n] ?? null;

        if ($q === null || $video === null) {
            $this->erro(404, 'Esse quiz ainda não existe.');

            return;
        }

        $this->render('cantinho/quiz', ['titulo' => 'Quiz: ' . $video['historia'], 'pagina' => 'cantinho', 'perfil' => $p, 'n' => $n, 'quiz' => $q, 'video' => $video]);
    }

    private function memoria(): void
    {
        $p = $this->exigirPerfil();
        $this->render('cantinho/memoria', ['titulo' => 'Jogo da memória', 'pagina' => 'cantinho', 'perfil' => $p, 'conquistas' => Perfil::conquistas($p['id'])]);
    }

    /** O bichinho da crianca: escolher, vestir e cuidar. */
    private function amiguinho(): void
    {
        $p = $this->exigirPerfil();
        $this->render('cantinho/amiguinho', ['titulo' => 'Meu amiguinho', 'pagina' => 'cantinho', 'perfil' => $p,
            'amiguinho' => Amiguinho::buscar($p['id']), 'scripts' => ['amiguinho-arte', 'amiguinho']]);
    }

    private function amiguinhoGuardar(): void
    {
        $p = $this->perfil();
        header('Content-Type: application/json; charset=utf-8');

        if ($p === null) {
            http_response_code(401);
            echo json_encode(['ok' => false]);

            return;
        }

        $dados = json_decode((string) ($_POST['dados'] ?? ''), true);
        $r = is_array($dados) ? Amiguinho::guardar($p['id'], $p['estrelas'], $dados) : 'Não deu para guardar.';

        if (is_string($r)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'erro' => $r], JSON_UNESCAPED_UNICODE);

            return;
        }

        echo json_encode(['ok' => true, 'nivel' => $r['nivel'], 'carinho' => $r['carinho']]);
    }

    /** Resultado de um jogo (JSON): guarda o melhor numero de estrelas. */
    private function resultado(): void
    {
        $p = $this->perfil();
        header('Content-Type: application/json; charset=utf-8');

        if ($p === null) {
            http_response_code(401);
            echo json_encode(['ok' => false]);

            return;
        }

        $jogo = (string) ($_POST['jogo'] ?? '');
        $chave = (string) ($_POST['chave'] ?? '');
        $valido = ($jogo === 'quiz' && ctype_digit($chave) && isset(App::conteudo('quizzes')[(int) $chave]))
            || (in_array($jogo, ['memoria', 'quebra'], true) && in_array($chave, ['facil', 'dificil'], true))
            || ($jogo === 'pintar' && isset(App::conteudo('desenhos')[$chave]))
            || ($jogo === 'amiguinho' && in_array($chave, App::conteudo('amiguinho')['cuidados'], true))
            || ($jogo === 'brincar' && isset(App::conteudo('brincadeiras')[$chave]));

        if (!$valido) {
            http_response_code(422);
            echo json_encode(['ok' => false]);

            return;
        }

        $total = Perfil::registrar($p['id'], $jogo, $chave, (int) ($_POST['estrelas'] ?? 0));
        echo json_encode(['ok' => true, 'estrelas' => $total]);
    }

    private function apagar(): void
    {
        $p = $this->exigirPerfil();

        if (($_POST['confirmar'] ?? '') === 'APAGAR') {
            Perfil::apagar($p['id']);
            Sessao::sair();
        }

        $this->ir('/');
    }

    private function desenhos(): void
    {
        $p = $this->exigirPerfil();
        $this->render('cantinho/desenhos', ['titulo' => 'Pintar desenhos', 'pagina' => 'cantinho', 'perfil' => $p, 'conquistas' => Perfil::conquistas($p['id'])]);
    }

    private function pintar(string $chave): void
    {
        $p = $this->exigirPerfil();
        $d = App::conteudo('desenhos')[$chave] ?? null;
        $arq = App::raiz('resources/desenhos/' . $chave . '.svg');

        if ($d === null || !is_file($arq)) {
            $this->erro(404, 'Esse desenho ainda não existe.');

            return;
        }

        $this->render('cantinho/pintar', ['titulo' => 'Pintar: ' . $d['nome'], 'pagina' => 'cantinho', 'perfil' => $p,
            'chave' => $chave, 'desenho' => $d, 'svg' => (string) file_get_contents($arq)]);
    }

    private function quebraCabeca(): void
    {
        $p = $this->exigirPerfil();
        $this->render('cantinho/quebra', ['titulo' => 'Quebra-cabeça', 'pagina' => 'cantinho', 'perfil' => $p, 'conquistas' => Perfil::conquistas($p['id'])]);
    }

    // ---- Contato (adultos: empresas, igrejas, imprensa) ----

    private function contatoForm(array $erros = [], array $v = [], bool $enviado = false): void
    {
        $_SESSION['contato_em'] = time();
        $assunto = (string) ($_GET['assunto'] ?? '');
        $v += ['assunto' => isset(App::conteudo('assuntos')[$assunto]) ? $assunto : ''];
        $this->render('contato', ['titulo' => 'Contato e parcerias', 'pagina' => 'contato', 'erros' => $erros, 'v' => $v, 'enviado' => $enviado]);
    }

    private function contato(): void
    {
        // Robo: preencheu o campo escondido. Responde como se fosse enviado e nao guarda.
        if (($_POST['site'] ?? '') !== '') {
            $this->contatoForm([], [], true);

            return;
        }

        [$v, $erros] = Contato::validar($_POST);

        if ($v === null) {
            http_response_code(422);
            $this->contatoForm($erros, $_POST);

            return;
        }

        $inicio = (int) ($_SESSION['contato_em'] ?? 0);

        if ($inicio === 0 || $inicio > time() - Contato::TEMPO_MINIMO_SEG) {
            http_response_code(422);
            $this->contatoForm(['geral' => 'Ops, foi rápido demais! Confira os dados e clique em enviar de novo.'], $_POST);

            return;
        }

        if (!Contato::liberado($this->ip())) {
            http_response_code(429);
            $this->contatoForm(['geral' => 'Recebemos várias mensagens daqui. Tente de novo daqui a 1 hora ou fale pelo e-mail.'], $_POST);

            return;
        }

        Contato::salvar($v, $this->ip());
        unset($_SESSION['contato_em']);
        $this->contatoForm([], [], true);
    }

    // ---- Painel do canal ----

    private function admin(?string $erro = null, ?string $hashNovo = null): void
    {
        header('Cache-Control: no-store');

        if (!Admin::configurado() || $hashNovo !== null) {
            $this->render('admin/configurar', ['titulo' => 'Painel', 'pagina' => '', 'erro' => $erro, 'hashNovo' => $hashNovo]);

            return;
        }

        if (!Admin::logado()) {
            $this->render('admin/entrar', ['titulo' => 'Painel', 'pagina' => '', 'erro' => $erro]);

            return;
        }

        $this->render('admin/mensagens', ['titulo' => 'Painel', 'pagina' => '', 'mensagens' => Contato::listar(), 'naoLidas' => Contato::naoLidas()]);
    }

    private function adminEntrar(): void
    {
        $r = Admin::entrar((string) ($_POST['senha'] ?? ''), $this->ip());

        if ($r !== true) {
            http_response_code(422);
            $this->admin($r);

            return;
        }

        $this->ir('/admin');
    }

    private function adminSair(): void
    {
        Admin::sair();
        $this->ir('/admin');
    }

    /** So gera a linha para colar em config/app.local.php; nada e gravado aqui. */
    private function adminConfigurar(): void
    {
        if (Admin::configurado()) {
            $this->ir('/admin');
        }

        $senha = (string) ($_POST['senha'] ?? '');

        if (mb_strlen($senha) < 10) {
            $this->admin('A senha precisa ter pelo menos 10 caracteres.');

            return;
        }

        if ($senha !== (string) ($_POST['confirmar'] ?? '')) {
            $this->admin('As duas senhas não são iguais.');

            return;
        }

        $this->admin(null, password_hash($senha, PASSWORD_DEFAULT));
    }

    private function adminMensagem(): void
    {
        if (!Admin::logado()) {
            $this->ir('/admin');
        }

        $id = (int) ($_POST['id'] ?? 0);
        $acao = (string) ($_POST['acao'] ?? '');

        if ($acao === 'apagar') {
            Contato::apagar($id);
        } elseif ($acao === 'lida' || $acao === 'nao_lida') {
            Contato::marcarLida($id, $acao === 'lida');
        }

        $this->ir('/admin#m' . $id);
    }

    // ---------------------------------------------------------------

    private function perfil(): ?array
    {
        $id = Sessao::perfilId();
        $p = $id !== null ? Perfil::buscar($id) : null;

        if ($id !== null && $p === null) {
            Sessao::sair();
        }

        return $p;
    }

    private function exigirPerfil(): array
    {
        $p = $this->perfil();

        if ($p === null) {
            $this->ir('/entrar');
        }

        return $p;
    }

    /** @return list<string> */
    private function figuras(): array
    {
        $s = (string) ($_POST['senha'] ?? '');

        return $s === '' ? [] : array_slice(explode('-', $s), 0, 10);
    }

    private function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0');
    }

    private function ir(string $url): never
    {
        header('Location: ' . $url, true, 303);
        exit;
    }

    private function erro(int $codigo, string $msg): void
    {
        http_response_code($codigo);
        $this->render('erro', ['titulo' => 'Ops!', 'pagina' => '', 'msg' => $msg]);
    }

    private function render(string $view, array $dados): void
    {
        $dados['perfilAtual'] ??= $dados['perfil'] ?? (Sessao::perfilId() !== null ? Perfil::buscar((int) Sessao::perfilId()) : null);
        View::render($view, $dados);
    }
}
