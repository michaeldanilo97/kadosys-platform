<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Permissoes;
use Neo\Core\Router;
use Neo\Models\LogOperacao;
use Neo\Models\Usuario;

/**
 * Usuarios e permissoes - exclusivo do gestor (rotas com 'gestor').
 * Nao ha exclusao fisica: desativar preserva a rastreabilidade.
 */
final class UsuarioController extends Controller
{
    public function index(): void
    {
        $this->pagina('usuarios.index', 'Usuários e permissões', 'usuarios', ['usuarios' => Usuario::todos()]);
    }

    public function novo(): void
    {
        $this->pagina('usuarios.form', 'Novo usuário', 'usuarios', ['editado' => null, 'permissoesMarcadas' => []]);
    }

    public function criar(): void
    {
        $gestor = $this->usuario();
        $dados = $this->dados();
        $erro = $this->validar($dados, null) ?? AuthController::validarSenha($dados['senha'], $dados['senha_confirmacao']);

        if ($erro !== null) {
            $this->falha($erro);
            $this->redirect('/usuarios/novo');
        }

        $id = Usuario::criar($dados, $dados['senha'], $gestor->id);
        Usuario::definirPermissoes($id, $dados['perfil'] === 'usuario' ? $dados['permissoes'] : [], $gestor->id);
        LogOperacao::registrar($gestor->id, 'usuario_criado', 'usuario:' . $id, ['perfil' => $dados['perfil'], 'permissoes' => $dados['permissoes']], $this->ip());
        $this->sucesso('Usuário criado. Passe a senha inicial para ' . $dados['nome'] . ' e peça para trocá-la em "Minha conta".');
        $this->redirect('/usuarios');
    }

    public function editar(string $id): void
    {
        $editado = $this->buscar($id);
        $this->pagina('usuarios.form', 'Editar usuário', 'usuarios', ['editado' => $editado, 'permissoesMarcadas' => $editado->permissoesMarcadas()]);
    }

    public function atualizar(string $id): void
    {
        $gestor = $this->usuario();
        $editado = $this->buscar($id);
        $dados = $this->dados();
        $erro = $this->validar($dados, $editado);

        // Nao deixar o sistema sem gestor ativo (nem o gestor se trancar fora).
        if ($erro === null && $editado->ehGestor() && $editado->ativo && ($dados['perfil'] !== 'gestor' || !$dados['ativo']) && Usuario::gestoresAtivos() <= 1) {
            $erro = 'Este é o único gestor ativo: cadastre outro gestor antes de mudar o perfil ou desativar.';
        }

        if ($erro === null && $editado->id === $gestor->id && !$dados['ativo']) {
            $erro = 'Você não pode desativar o próprio usuário.';
        }

        if ($erro === null && $dados['senha'] !== '') {
            $erro = AuthController::validarSenha($dados['senha'], $dados['senha_confirmacao']);
        }

        if ($erro !== null) {
            $this->falha($erro);
            $this->redirect('/usuarios/' . $editado->id);
        }

        $antes = $editado->cadastro() + ['permissoes' => $editado->permissoesMarcadas()];
        Usuario::atualizar($editado->id, $dados);
        Usuario::definirPermissoes($editado->id, $dados['perfil'] === 'usuario' ? $dados['permissoes'] : [], $gestor->id);

        if ($dados['senha'] !== '') {
            Usuario::trocarSenha($editado->id, $dados['senha']);
        }

        LogOperacao::registrar($gestor->id, 'usuario_alterado', 'usuario:' . $editado->id, [
            'antes' => $antes,
            'depois' => array_intersect_key($dados, $antes) + ['permissoes' => $dados['perfil'] === 'usuario' ? $dados['permissoes'] : []],
            'senha_redefinida' => $dados['senha'] !== '',
        ], $this->ip());
        $this->sucesso('Usuário atualizado.');
        $this->redirect('/usuarios');
    }

    /** Matriz setor x permissao: o que cada setor pode receber e o pacote que ja vem marcado. */
    public function setores(): void
    {
        $contagem = [];

        foreach (Usuario::todos() as $u) {
            if ($u->ativo && !$u->ehGestor() && $u->setor !== null) {
                $contagem[$u->setor] = ($contagem[$u->setor] ?? 0) + 1;
            }
        }

        $this->pagina('usuarios.setores', 'Setores e acessos', 'usuarios', ['setoresConfig' => \Neo\Core\Setores::config(), 'contagem' => $contagem]);
    }

    public function salvarSetores(): void
    {
        $gestor = $this->usuario();

        if ($this->request->input('restaurar') === '1') {
            $config = \Neo\Core\Setores::padrao();
        } else {
            $entrada = $this->request->input('acesso', []);
            $config = [];

            foreach (\Neo\Core\Setores::LISTA as $i => $setor) {
                $config[$setor] = ['permitidas' => [], 'pacote' => []];
                $linha = is_array($entrada) && isset($entrada[$i]) && is_array($entrada[$i]) ? $entrada[$i] : [];

                foreach (Permissoes::chaves() as $chave) {
                    $nivel = (string) ($linha[$chave] ?? '0');

                    if ($nivel === '1' || $nivel === '2') {
                        $config[$setor]['permitidas'][] = $chave;
                    }

                    if ($nivel === '2') {
                        $config[$setor]['pacote'][] = $chave;
                    }
                }
            }
        }

        $antes = \Neo\Core\Setores::config();
        \Neo\Core\Setores::salvar($config);
        LogOperacao::registrar($gestor->id, 'setores_acessos', null, ['antes' => $antes, 'depois' => \Neo\Core\Setores::config()], $this->ip());
        $this->sucesso($this->request->input('restaurar') === '1' ? 'Acessos dos setores voltaram ao padrão.' : 'Acessos dos setores salvos. Já valem para todos os usuários.');
        $this->redirect('/usuarios/setores');
    }

    public function log(): void
    {
        $this->pagina('usuarios.log', 'Log de operações', 'log', ['registros' => \Neo\Models\LogOperacao::recentes(200)]);
    }

    private function buscar(string $id): Usuario
    {
        $usuario = ctype_digit($id) ? Usuario::find((int) $id) : null;

        if ($usuario === null) {
            Router::erro(404, 'Usuário não encontrado', 'Este usuário não existe.', $this->config);
        }

        return $usuario;
    }

    /** @return array<string, mixed> */
    private function dados(): array
    {
        $permissoes = $this->request->input('permissoes', []);

        return self::lerCadastro($this->request) + [
            'perfil' => array_key_exists((string) $this->request->input('perfil', ''), Usuario::PERFIS) ? (string) $this->request->input('perfil') : 'usuario',
            'ativo' => (string) $this->request->input('ativo', '1') === '1',
            'senha' => (string) $this->request->input('senha', ''),
            'senha_confirmacao' => (string) $this->request->input('senha_confirmacao', ''),
            'permissoes' => \Neo\Core\Setores::filtrar(trim((string) $this->request->input('setor', '')) ?: null,
                is_array($permissoes) ? array_values(array_filter(array_map('strval', $permissoes), [Permissoes::class, 'existe'])) : []),
        ];
    }

    private function validar(array $dados, ?Usuario $editado): ?string
    {
        if ($dados['perfil'] === 'usuario' && $dados['setor'] === '') {
            return 'Escolha o setor do usuário: é ele que define os acessos.';
        }

        return self::validarCadastro($dados, $editado);
    }

    /**
     * Campos cadastrais (formulario de usuario e instalacao).
     * @return array{nome:string, login:string, email:string, setor:string, cargo:string, telefone:string}
     */
    public static function lerCadastro(\Neo\Core\Request $request): array
    {
        $texto = static fn (string $campo): string => trim((string) $request->input($campo, ''));

        return [
            'nome' => $texto('nome'),
            'login' => mb_strtolower($texto('login')),
            'email' => mb_strtolower($texto('email')),
            'setor' => $texto('setor'),
            'cargo' => $texto('cargo'),
            'telefone' => $texto('telefone'),
        ];
    }

    public static function validarCadastro(array $dados, ?Usuario $editado): ?string
    {
        if ($dados['nome'] === '' || mb_strlen($dados['nome']) > 120) {
            return 'Informe o nome (até 120 caracteres).';
        }

        if (!Usuario::loginValido($dados['login'])) {
            return 'Usuário de acesso inválido: use de 3 a 60 caracteres entre letras minúsculas, números, ponto, hífen ou sublinhado.';
        }

        if (!filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) {
            return 'Informe um e-mail válido.';
        }

        if ($dados['setor'] !== '' && !\Neo\Core\Setores::existe($dados['setor'])) {
            return 'Setor inválido: escolha um da lista.';
        }

        foreach (['cargo' => 80, 'telefone' => 30] as $campo => $limite) {
            if (mb_strlen($dados[$campo]) > $limite) {
                return ucfirst($campo) . ': até ' . $limite . ' caracteres.';
            }
        }

        if ($dados['telefone'] !== '' && !preg_match('/^[0-9()+\-.\s]{8,30}$/', $dados['telefone'])) {
            return 'Telefone inválido: use apenas números, espaços, parênteses, + ou -.';
        }

        $porLogin = Usuario::findByLogin($dados['login']);

        if ($porLogin !== null && ($editado === null || $porLogin->id !== $editado->id)) {
            return 'Já existe um usuário com este nome de acesso.';
        }

        $porEmail = Usuario::findByEmail($dados['email']);

        if ($porEmail !== null && ($editado === null || $porEmail->id !== $editado->id)) {
            return 'Já existe um usuário com este e-mail.';
        }

        return null;
    }
}
