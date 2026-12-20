<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Auth;
use Neo\Core\Controller;
use Neo\Core\Mailer;
use Neo\Core\Session;
use Neo\Models\LogOperacao;
use Neo\Models\Usuario;

final class AuthController extends Controller
{
    public function inicio(): void
    {
        $this->redirect((new Auth($this->config))->check() ? '/painel' : '/login');
    }

    public function mostrarLogin(): void
    {
        try {
            $instalado = Usuario::existeAlgum();
        } catch (\PDOException) {
            $instalado = false; // tabelas ainda nao criadas
        }

        if (!$instalado) {
            $this->redirect('/instalacao');
        }

        echo $this->view('auth.login', [
            'pageTitle' => 'Entrar - NeoCable Intelligence',
            'erro' => Session::flash('login_erro'),
            'sucesso' => Session::flash('login_sucesso'),
            'identificador' => Session::flash('login_identificador') ?? '',
            'manterConectado' => (bool) Session::flash('login_manter'),
        ], 'auth');
    }

    public function login(): void
    {
        $identificador = mb_strtolower(trim((string) $this->request->input('identificador', '')));
        $senha = (string) $this->request->input('senha', '');

        if ($identificador === '' || $senha === '') {
            $this->voltarLogin('Informe usuário (ou e-mail) e senha.', $identificador);
        }

        $usuario = Usuario::findByIdentificador($identificador);
        $chave = Usuario::chaveTentativa($usuario, $identificador);

        if (Usuario::falhasRecentes($chave) >= (int) $this->config['login_max_tentativas']) {
            LogOperacao::registrar($usuario?->id, 'login_bloqueado', $usuario !== null ? null : $identificador, [], $this->ip());
            $this->voltarLogin('Muitas tentativas sem sucesso. Aguarde 15 minutos ou use "Esqueci minha senha".', $identificador);
        }

        // Mesma mensagem para usuario inexistente e senha errada (nao revela quem tem conta).
        if ($usuario === null || !$usuario->verificarSenha($senha)) {
            Usuario::registrarTentativa($chave, $this->ip(), false);
            $this->voltarLogin('Usuário ou senha incorretos.', $identificador);
        }

        if (!$usuario->ativo) {
            Usuario::registrarTentativa($chave, $this->ip(), false);
            $this->voltarLogin('Este usuário está desativado. Fale com o gestor.', $identificador);
        }

        Usuario::registrarTentativa($chave, $this->ip(), true);
        Usuario::registrarAcesso($usuario->id);
        (new Auth($this->config))->login($usuario, (string) $this->request->input('manter_conectado', '') === '1');
        LogOperacao::registrar($usuario->id, 'login', null, [], $this->ip());
        // tela de carregamento (cabos se conectando) na primeira pagina apos entrar
        Session::flash('entrada', (string) (preg_split('/\s+/', trim($usuario->nome))[0] ?? ''));

        $this->redirect('/painel');
    }

    public function logout(): void
    {
        $auth = new Auth($this->config);
        $usuario = $auth->user();

        if ($usuario !== null) {
            LogOperacao::registrar($usuario->id, 'logout', null, [], $this->ip());
        }

        $auth->logout();
        Session::start($this->config['session_name']);
        Session::flash('login_sucesso', 'Você saiu do sistema.');
        $this->redirect('/login');
    }

    public function mostrarEsqueci(): void
    {
        echo $this->view('auth.esqueci-senha', [
            'pageTitle' => 'Recuperar senha - NeoCable Intelligence',
            'status' => Session::flash('esqueci_status'),
        ], 'auth');
    }

    public function enviarEsqueci(): void
    {
        $identificador = mb_strtolower(trim((string) $this->request->input('identificador', '')));
        $usuario = $identificador !== '' ? Usuario::findByIdentificador($identificador) : null;

        if ($usuario !== null && $usuario->ativo) {
            $token = Usuario::criarTokenRecuperacao($usuario->id);
            $corpo = $this->view('emails.redefinir-senha', ['nome' => $usuario->nome, 'link' => $this->urlAbsoluta('/redefinir-senha/' . $token)]);
            Mailer::enviar($usuario->email, $usuario->nome, 'Recuperação de senha - NeoCable Intelligence', $corpo);
            LogOperacao::registrar($usuario->id, 'senha_recuperacao_solicitada', null, [], $this->ip());
        }

        // Sempre a mesma resposta, exista ou nao o e-mail.
        Session::flash('esqueci_status', 'Se o usuário estiver cadastrado, o e-mail dele receberá um link para criar uma nova senha. O link vale por 1 hora.');
        $this->redirect('/esqueci-senha');
    }

    public function mostrarRedefinir(string $token): void
    {
        if (Usuario::idDoTokenValido($token) === null) {
            Session::flash('login_erro', 'Este link expirou ou já foi usado. Peça um novo em "Esqueci minha senha".');
            $this->redirect('/login');
        }

        echo $this->view('auth.redefinir-senha', [
            'pageTitle' => 'Nova senha - NeoCable Intelligence',
            'token' => $token,
            'erro' => Session::flash('redefinir_erro'),
        ], 'auth');
    }

    public function redefinir(string $token): void
    {
        $id = Usuario::idDoTokenValido($token);

        if ($id === null) {
            Session::flash('login_erro', 'Este link expirou ou já foi usado. Peça um novo em "Esqueci minha senha".');
            $this->redirect('/login');
        }

        $erro = self::validarSenha((string) $this->request->input('senha', ''), (string) $this->request->input('senha_confirmacao', ''));

        if ($erro !== null) {
            Session::flash('redefinir_erro', $erro);
            $this->redirect('/redefinir-senha/' . $token);
        }

        Usuario::trocarSenha($id, (string) $this->request->input('senha'));
        Usuario::consumirToken($token);
        LogOperacao::registrar($id, 'senha_redefinida', null, [], $this->ip());
        Session::flash('login_sucesso', 'Senha alterada. Entre com a nova senha.');
        $this->redirect('/login');
    }

    /** Regra de senha usada em todo o sistema. */
    public static function validarSenha(string $senha, string $confirmacao): ?string
    {
        if (mb_strlen($senha) < 8) {
            return 'A senha precisa ter pelo menos 8 caracteres.';
        }

        if (!preg_match('/[A-Za-z]/', $senha) || !preg_match('/\d/', $senha)) {
            return 'A senha precisa ter letras e números.';
        }

        if ($senha !== $confirmacao) {
            return 'A confirmação não confere com a senha.';
        }

        return null;
    }

    private function voltarLogin(string $mensagem, string $identificador): never
    {
        Session::flash('login_erro', $mensagem);
        Session::flash('login_identificador', $identificador);
        Session::flash('login_manter', (string) $this->request->input('manter_conectado', '') === '1');
        $this->redirect('/login');
    }
}
