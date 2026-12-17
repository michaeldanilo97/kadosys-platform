<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Auth;
use Neo\Core\Controller;
use Neo\Core\Database;
use Neo\Core\Router;
use Neo\Core\Session;
use Neo\Models\LogOperacao;
use Neo\Models\Usuario;

/**
 * Primeira instalacao: cria as tabelas (database/install.sql) e o
 * primeiro gestor. So funciona com o token de instalacao configurado
 * no servidor (config/app.local.php) e enquanto nao houver usuarios.
 */
final class InstalacaoController extends Controller
{
    public function mostrar(): void
    {
        $this->bloquearSeIndisponivel();

        echo $this->view('instalacao.index', [
            'pageTitle' => 'Instalação - NeoCable Intelligence',
            'erro' => Session::flash('instalacao_erro'),
            'dados' => Session::flash('instalacao_dados') ?? [],
        ], 'auth');
    }

    public function instalar(): void
    {
        $this->bloquearSeIndisponivel();

        $token = (string) $this->request->input('token', '');
        $dados = UsuarioController::lerCadastro($this->request);
        $senha = (string) $this->request->input('senha', '');

        if (!hash_equals((string) $this->config['setup_token'], $token)) {
            LogOperacao::registrar(null, 'instalacao_token_invalido', null, [], $this->ip());
            $this->voltar('Token de instalação incorreto.', $dados);
        }

        // Cria as tabelas antes de validar (a validacao consulta duplicidade).
        self::criarTabelas();

        if (Usuario::existeAlgum()) {
            $this->redirect('/login');
        }

        $erro = UsuarioController::validarCadastro($dados, null)
            ?? AuthController::validarSenha($senha, (string) $this->request->input('senha_confirmacao', ''));

        if ($erro !== null) {
            $this->voltar($erro, $dados);
        }

        $id = Usuario::criar($dados + ['perfil' => 'gestor'], $senha, null);
        LogOperacao::registrar($id, 'instalacao_concluida', 'gestor:' . $id, [], $this->ip());
        (new Auth($this->config))->login(Usuario::find($id));
        $this->sucesso('Instalação concluída. Bem-vindo ao NeoCable Intelligence!');
        $this->redirect('/painel');
    }

    /** Executa database/install.sql (idempotente). */
    public static function criarTabelas(): void
    {
        foreach (\Neo\Core\Migrador::comandos((string) file_get_contents(dirname(__DIR__, 2) . '/database/install.sql')) as $comando) {
            Database::connection()->exec($comando);
        }

        // install.sql ja tem o esquema final: as migracoes so sao registradas.
        \Neo\Core\Migrador::marcarTodasAplicadas();
    }

    private function bloquearSeIndisponivel(): void
    {
        if ((string) $this->config['setup_token'] === '') {
            Router::erro(403, 'Instalação não configurada', 'Defina o token de instalação em config/app.local.php no servidor.', $this->config);
        }

        try {
            $jaInstalado = Usuario::existeAlgum();
        } catch (\PDOException) {
            $jaInstalado = false; // tabelas ainda nao existem
        }

        if ($jaInstalado) {
            $this->redirect('/login');
        }
    }

    /** @param array<string, string> $dados (sem senha) */
    private function voltar(string $erro, array $dados): never
    {
        Session::flash('instalacao_erro', $erro);
        Session::flash('instalacao_dados', $dados);
        $this->redirect('/instalacao');
    }
}
