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

    /** Gestor pode tudo; usuario so o que foi liberado. */
    public function pode(string $permissao): bool
    {
        return $this->ehGestor() || in_array($permissao, $this->permissoes(), true);
    }

    /** @return array<int, string> */
    public function permissoes(): array
    {
        if ($this->permissoes === null) {
            $stmt = Database::connection()->prepare('SELECT permissao FROM usuario_permissoes WHERE usuario_id = ?');
            $stmt->execute([$this->id]);
            $this->permissoes = array_values(array_filter($stmt->fetchAll(PDO::FETCH_COLUMN), [Permissoes::class, 'existe']));
        }

        return $this->permissoes;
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

    public static function trocarSenha(int $id, string $senha): void
    {
        Database::connection()->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')
            ->execute([password_hash($senha, PASSWORD_DEFAULT), $id]);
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
        );
    }
}
