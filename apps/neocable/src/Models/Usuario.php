<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;
use Neo\Core\Permissoes;
use PDO;

final class Usuario
{
    public const PERFIS = ['gestor' => 'Gestor', 'usuario' => 'Usuário'];

    /** @var array<int, string>|null */
    private ?array $permissoes = null;

    public function __construct(
        public readonly int $id,
        public readonly string $nome,
        public readonly string $login,
        public readonly string $email,
        public readonly ?string $setor,
        public readonly ?string $cargo,
        public readonly ?string $telefone,
        private readonly string $senhaHash,
        public readonly string $perfil,
        public readonly bool $ativo,
        public readonly ?string $ultimoAcessoEm,
        public readonly ?string $createdAt,
        public readonly ?string $foto = null,
        public readonly ?string $ramal = null,
        public readonly ?string $sobre = null,
        public readonly bool $emailLembretes = true,
    ) {
    }

    public function ehGestor(): bool
    {
        return $this->perfil === 'gestor';
    }

    public function verificarSenha(string $senha): bool
    {
        return password_verify($senha, $this->senhaHash);
    }

    /** Gestor pode tudo; usuario so o que foi liberado E o setor dele permite. */
    public function pode(string $permissao): bool
    {
        return $this->ehGestor() || in_array($permissao, $this->permissoes(), true);
    }

    /** Permissoes que valem (marcadas e permitidas pelo setor). @return array<int, string> */
    public function permissoes(): array
    {
        if ($this->permissoes === null) {
            $this->permissoes = \Neo\Core\Setores::filtrar($this->setor, $this->permissoesMarcadas());
        }

        return $this->permissoes;
    }

    /** O que o gestor marcou (sem o filtro do setor). @return array<int, string> */
    public function permissoesMarcadas(): array
    {
        $stmt = Database::connection()->prepare('SELECT permissao FROM usuario_permissoes WHERE usuario_id = ?');
        $stmt->execute([$this->id]);

        return array_values(array_filter($stmt->fetchAll(PDO::FETCH_COLUMN), [Permissoes::class, 'existe']));
    }

    public static function find(int $id): ?self
    {
        $stmt = Database::connection()->prepare('SELECT * FROM usuarios WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ? self::fromRow($row) : null;
    }

    public static function findByEmail(string $email): ?self
    {
        $stmt = Database::connection()->prepare('SELECT * FROM usuarios WHERE email = ?');
        $stmt->execute([mb_strtolower(trim($email))]);
        $row = $stmt->fetch();

        return $row ? self::fromRow($row) : null;
    }

    public static function findByLogin(string $login): ?self
    {
        $stmt = Database::connection()->prepare('SELECT * FROM usuarios WHERE login = ?');
        $stmt->execute([mb_strtolower(trim($login))]);
        $row = $stmt->fetch();

        return $row ? self::fromRow($row) : null;
    }

    /** Login aceita o usuario (ex.: michael011) ou o e-mail. */
    public static function findByIdentificador(string $identificador): ?self
    {
        return str_contains($identificador, '@') ? self::findByEmail($identificador) : self::findByLogin($identificador);
    }

    /** @return array<int, self> */
    public static function todos(): array
    {
        $rows = Database::connection()->query('SELECT * FROM usuarios ORDER BY ativo DESC, perfil, nome')->fetchAll();

        return array_map([self::class, 'fromRow'], $rows);
    }

    public static function existeAlgum(): bool
    {
        return (int) Database::connection()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0;
    }

    public static function gestoresAtivos(): int
    {
        return (int) Database::connection()->query("SELECT COUNT(*) FROM usuarios WHERE perfil = 'gestor' AND ativo = 1")->fetchColumn();
    }

    /**
     * @param array{nome:string, login:string, email:string, setor:string, cargo:string, telefone:string, perfil:string} $d
     */
    public static function criar(array $d, string $senha, ?int $criadoPor): int
    {
        Database::connection()->prepare(
            'INSERT INTO usuarios (nome, login, email, setor, cargo, telefone, senha_hash, perfil, ativo, criado_por)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)'
        )->execute([
            $d['nome'], mb_strtolower(trim($d['login'])), mb_strtolower(trim($d['email'])),
            self::opcional($d['setor']), self::opcional($d['cargo']), self::opcional($d['telefone']),
            password_hash($senha, PASSWORD_DEFAULT), $d['perfil'], $criadoPor,
        ]);

        return (int) Database::connection()->lastInsertId();
    }

    /**
     * @param array{nome:string, login:string, email:string, setor:string, cargo:string, telefone:string, perfil:string, ativo:bool} $d
     */
    public static function atualizar(int $id, array $d): void
    {
        Database::connection()->prepare(
            'UPDATE usuarios SET nome = ?, login = ?, email = ?, setor = ?, cargo = ?, telefone = ?, perfil = ?, ativo = ? WHERE id = ?'
        )->execute([
            $d['nome'], mb_strtolower(trim($d['login'])), mb_strtolower(trim($d['email'])),
            self::opcional($d['setor']), self::opcional($d['cargo']), self::opcional($d['telefone']),
            $d['perfil'], (int) $d['ativo'], $id,
        ]);
    }

    /** Regra do nome de usuario: 3 a 60 caracteres, letras minusculas, numeros, ponto, hifen e sublinhado. */
    public static function loginValido(string $login): bool
    {
        return (bool) preg_match('/^[a-z0-9._-]{3,60}$/', $login);
    }

    /** @return array<string, mixed> dados cadastrais (para o log de alteracoes) */
    public function cadastro(): array
    {
        return [
            'nome' => $this->nome, 'login' => $this->login, 'email' => $this->email, 'setor' => $this->setor,
            'cargo' => $this->cargo, 'telefone' => $this->telefone, 'perfil' => $this->perfil, 'ativo' => $this->ativo,
        ];
    }

    private static function opcional(string $valor): ?string
    {
        $valor = trim($valor);

        return $valor === '' ? null : $valor;
    }

    /** Primeiro nome (para saudacoes e bate-papo). */
    public function primeiroNome(): string
    {
        return preg_split('/\s+/', trim($this->nome))[0] ?? $this->nome;
    }

    /** Iniciais (ate 2 letras) para o avatar sem foto. */
    public static function iniciais(string $nome): string
    {
        return mb_strtoupper(implode('', array_map(static fn ($p) => mb_substr($p, 0, 1), array_slice(preg_split('/\s+/', trim($nome)) ?: [], 0, 2))));
    }

    /**
     * Perfil editado pelo proprio usuario (nome, login, e-mail, setor e
     * perfil continuam com o gestor: o setor define os acessos).
     * @param array{cargo:string, telefone:string, ramal:string, sobre:string, email_lembretes:bool} $d
     */
    public static function atualizarPerfil(int $id, array $d): void
    {
        Database::connection()->prepare('UPDATE usuarios SET cargo = ?, telefone = ?, ramal = ?, sobre = ?, email_lembretes = ? WHERE id = ?')
            ->execute([self::opcional($d['cargo']), self::opcional($d['telefone']), self::opcional($d['ramal']), self::opcional($d['sobre']), (int) $d['email_lembretes'], $id]);
    }

    /** Troca a foto; devolve o arquivo anterior (para apagar). */
    public static function definirFoto(int $id, ?string $arquivo): ?string
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT foto_arquivo FROM usuarios WHERE id = ?');
        $stmt->execute([$id]);
        $anterior = $stmt->fetchColumn();
        $pdo->prepare('UPDATE usuarios SET foto_arquivo = ? WHERE id = ?')->execute([$arquivo, $id]);

        return is_string($anterior) ? $anterior : null;
    }

    /** Marca o usuario como presente agora (pulso da tela). */
    public static function marcarVisto(int $id): void
    {
        Database::connection()->prepare('UPDATE usuarios SET visto_em = NOW() WHERE id = ?')->execute([$id]);
    }

    /**
     * Equipe (usuarios ativos) com presenca: online = pulso no ultimo minuto e meio.
     * @return array<int, array{id:int, nome:string, setor:?string, cargo:?string, telefone:?string, ramal:?string, sobre:?string, foto_arquivo:?string, online:bool, visto_em:?string}>
     */
    public static function equipe(): array
    {
        $rows = Database::connection()->query(
            'SELECT id, nome, setor, cargo, telefone, ramal, sobre, foto_arquivo, visto_em,
                    (visto_em IS NOT NULL AND visto_em >= NOW() - INTERVAL 90 SECOND) AS online
             FROM usuarios WHERE ativo = 1 ORDER BY nome'
        )->fetchAll();

        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['online'] = (bool) $r['online'];
        }

        return $rows;
    }

    public static function trocarSenha(int $id, string $senha): void
    {
        Database::connection()->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')
            ->execute([password_hash($senha, PASSWORD_DEFAULT), $id]);
        // senha nova: os aparelhos com "manter conectado" precisam entrar de novo
        \Neo\Core\Auth::esquecerAparelhos($id);
    }

    /** O usuario ja viu (ou pulou) o tutorial do Neozin? */
    public static function viuTutorial(int $id): bool
    {
        $stmt = Database::connection()->prepare('SELECT tutorial_visto_em IS NOT NULL FROM usuarios WHERE id = ?');
        $stmt->execute([$id]);

        return (bool) $stmt->fetchColumn();
    }

    public static function marcarTutorialVisto(int $id): void
    {
        Database::connection()->prepare('UPDATE usuarios SET tutorial_visto_em = COALESCE(tutorial_visto_em, NOW()) WHERE id = ?')->execute([$id]);
    }

    public static function registrarAcesso(int $id): void
    {
        Database::connection()->prepare('UPDATE usuarios SET ultimo_acesso_em = NOW() WHERE id = ?')->execute([$id]);
    }

    /**
     * Troca as permissoes do usuario pelas informadas (so chaves do
     * catalogo). @param array<int, string> $permissoes
     */
    public static function definirPermissoes(int $id, array $permissoes, int $gestorId): void
    {
        $validas = array_values(array_unique(array_filter($permissoes, [Permissoes::class, 'existe'])));

        Database::transacao(static function (PDO $pdo) use ($id, $validas, $gestorId): void {
            $pdo->prepare('DELETE FROM usuario_permissoes WHERE usuario_id = ?')->execute([$id]);
            $ins = $pdo->prepare('INSERT INTO usuario_permissoes (usuario_id, permissao, concedida_por) VALUES (?, ?, ?)');

            foreach ($validas as $permissao) {
                $ins->execute([$id, $permissao, $gestorId]);
            }
        });
    }

    // --- recuperacao de senha -------------------------------------------

    public static function criarTokenRecuperacao(int $id): string
    {
        $token = bin2hex(random_bytes(32));
        $pdo = Database::connection();
        $pdo->prepare('UPDATE recuperacoes_senha SET usado_em = NOW() WHERE usuario_id = ? AND usado_em IS NULL')->execute([$id]);
        $pdo->prepare('INSERT INTO recuperacoes_senha (usuario_id, token_hash, expira_em) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))')
            ->execute([$id, hash('sha256', $token)]);

        return $token;
    }

    public static function idDoTokenValido(string $token): ?int
    {
        $stmt = Database::connection()->prepare('SELECT usuario_id FROM recuperacoes_senha WHERE token_hash = ? AND usado_em IS NULL AND expira_em > NOW()');
        $stmt->execute([hash('sha256', $token)]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    public static function consumirToken(string $token): void
    {
        Database::connection()->prepare('UPDATE recuperacoes_senha SET usado_em = NOW() WHERE token_hash = ?')->execute([hash('sha256', $token)]);
    }

    // --- tentativas de login --------------------------------------------

    /** Chave das tentativas: o usuario (se existir) ou o texto digitado. */
    public static function chaveTentativa(?self $usuario, string $identificador): string
    {
        return $usuario !== null ? 'u:' . $usuario->id : mb_substr(mb_strtolower(trim($identificador)), 0, 190);
    }

    public static function registrarTentativa(string $chave, string $ip, bool $sucesso): void
    {
        Database::connection()->prepare('INSERT INTO tentativas_login (chave, ip, sucesso) VALUES (?, ?, ?)')
            ->execute([$chave, $ip, (int) $sucesso]);
    }

    /** Falhas seguidas nos ultimos 15 minutos (desde o ultimo sucesso). */
    public static function falhasRecentes(string $chave): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM tentativas_login
             WHERE chave = :c AND sucesso = 0 AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)
               AND created_at > COALESCE((SELECT MAX(created_at) FROM tentativas_login WHERE chave = :c2 AND sucesso = 1), \'1970-01-01\')'
        );
        $stmt->execute(['c' => $chave, 'c2' => $chave]);

        return (int) $stmt->fetchColumn();
    }

    private static function fromRow(array $r): self
    {
        return new self(
            (int) $r['id'], (string) $r['nome'], (string) $r['login'], (string) $r['email'],
            $r['setor'], $r['cargo'], $r['telefone'], (string) $r['senha_hash'],
            (string) $r['perfil'], (bool) $r['ativo'], $r['ultimo_acesso_em'], $r['created_at'],
            $r['foto_arquivo'] ?? null, $r['ramal'] ?? null, $r['sobre'] ?? null, (bool) ($r['email_lembretes'] ?? true),
        );
    }
}
