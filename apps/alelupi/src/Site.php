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
        ];

        if (isset($rotas[$metodo . ' ' . $caminho])) {
            $this->{$rotas[$metodo . ' ' . $caminho]}();

            return;
        }

        if ($metodo === 'GET' && preg_match('~^/cantinho/quiz/(\d{1,3})$~', $caminho, $m)) {
            $this->quiz((int) $m[1]);

            return;
        }

        $this->erro(404, 'Essa página se escondeu! Vamos voltar para o começo?');
    }

    private function inicio(): void
    {
        $yt = Youtube::videos();
        $this->render('inicio', ['titulo' => null, 'yt' => $yt, 'pagina' => 'inicio']);
    }

    private function videos(): void
    {
        $this->render('videos', ['titulo' => 'Vídeos', 'yt' => Youtube::videos(), 'pagina' => 'videos']);
    }

    private function turma(): void
    {
        $this->render('turma', ['titulo' => 'A Turma do Alelupi', 'pagina' => 'turma']);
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
            'conquistas' => Perfil::conquistas($p['id']), 'novo' => Sessao::aviso() === 'oba']);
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
            || ($jogo === 'memoria' && in_array($chave, ['facil', 'dificil'], true));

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
