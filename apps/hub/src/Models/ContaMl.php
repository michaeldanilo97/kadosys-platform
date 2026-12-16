<?php

declare(strict_types=1);

namespace Hub\Models;

use Hub\Core\Cripto;
use Hub\Core\Database;
use Hub\Core\MercadoLivreClient;

/**
 * Conta de vendedor do Mercado Livre conectada por uma loja (tabela
 * ml_contas). Guarda os tokens OAuth criptografados e sabe renova-los
 * sozinha (clienteAutenticado()) - controllers e o sincronizador nunca
 * lidam com access_token/refresh_token diretamente.
 */
final class ContaMl
{
    public const STATUS_CONECTADA = 'conectada';
    public const STATUS_EXPIRADA = 'expirada';
    public const STATUS_DESCONECTADA = 'desconectada';

    /** Renova o access_token com essa folga antes de vencer (o do ML dura 6h). */
    private const MARGEM_RENOVACAO_SEGUNDOS = 300;

    private const SELECT_COLUNAS = 'id, loja_id, ml_user_id, nickname, email, site_id, permalink,
        access_token, refresh_token, token_expira_em, status, ultimo_erro,
        sincronizacao_iniciada_em, ultima_sincronizacao_em, created_at';

    public function __construct(
        public readonly int $id,
        public readonly int $lojaId,
        public readonly int $mlUserId,
        public readonly string $nickname,
        public readonly ?string $email,
        public readonly string $siteId,
        public readonly ?string $permalink,
        private readonly ?string $accessTokenCifrado,
        private readonly ?string $refreshTokenCifrado,
        public readonly ?string $tokenExpiraEm,
        public readonly string $status,
        public readonly ?string $ultimoErro,
        public readonly ?string $sincronizacaoIniciadaEm,
        public readonly ?string $ultimaSincronizacaoEm,
        public readonly ?string $createdAt,
    ) {
    }

    public function conectada(): bool
    {
        return $this->status === self::STATUS_CONECTADA;
    }

    public static function find(int $id, int $lojaId): ?self
    {
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::SELECT_COLUNAS . ' FROM ml_contas WHERE id = :id AND loja_id = :loja_id LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'loja_id' => $lojaId]);
        $row = $stmt->fetch();

        return $row ? self::fromRow($row) : null;
    }

    /** @return array<int, self> */
    public static function daLoja(int $lojaId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::SELECT_COLUNAS . " FROM ml_contas
             WHERE loja_id = :loja_id AND status <> 'desconectada'
             ORDER BY nickname"
        );
        $stmt->execute(['loja_id' => $lojaId]);

        return array_map([self::class, 'fromRow'], $stmt->fetchAll());
    }

    /**
     * Contas que contam pro limite do plano (conectadas ou expiradas -
     * uma expirada so precisa de reconexao, continua "ocupando" a vaga).
     */
    public static function contarAtivas(int $lojaId): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM ml_contas WHERE loja_id = :loja_id AND status <> 'desconectada'"
        );
        $stmt->execute(['loja_id' => $lojaId]);

        return (int) $stmt->fetchColumn();
    }

    public static function existeNaLoja(int $lojaId, int $mlUserId): bool
    {
        $stmt = Database::connection()->prepare(
            "SELECT 1 FROM ml_contas WHERE loja_id = :loja_id AND ml_user_id = :ml_user_id AND status <> 'desconectada' LIMIT 1"
        );
        $stmt->execute(['loja_id' => $lojaId, 'ml_user_id' => $mlUserId]);

        return $stmt->fetch() !== false;
    }

    /**
     * Todas as contas conectadas de lojas ativas - usado pelo cron de
     * sincronizacao diaria.
     *
     * @return array<int, self>
     */
    public static function conectadasDeLojasAtivas(): array
    {
        $stmt = Database::connection()->query(
            "SELECT c.* FROM ml_contas c
             INNER JOIN lojas l ON l.id = c.loja_id
             WHERE c.status = 'conectada' AND l.status = 'ativo'
             ORDER BY c.id"
        );

        return array_map([self::class, 'fromRow'], $stmt->fetchAll());
    }

    /**
     * Cria (ou reativa, se essa mesma conta ja tinha sido conectada e
     * depois desconectada/expirada nesta loja) a conta a partir da
     * resposta do OAuth + /users/me.
     */
    public static function salvarConexao(int $lojaId, array $token, array $usuario, string $segredo): int
    {
        $stmt = Database::connection()->prepare(
            "INSERT INTO ml_contas
                (loja_id, ml_user_id, nickname, email, site_id, permalink,
                 access_token, refresh_token, token_expira_em, status, ultimo_erro)
             VALUES
                (:loja_id, :ml_user_id, :nickname, :email, :site_id, :permalink,
                 :access_token, :refresh_token, :token_expira_em, 'conectada', NULL)
             ON DUPLICATE KEY UPDATE
                nickname = VALUES(nickname), email = VALUES(email), site_id = VALUES(site_id),
                permalink = VALUES(permalink), access_token = VALUES(access_token),
                refresh_token = VALUES(refresh_token), token_expira_em = VALUES(token_expira_em),
                status = 'conectada', ultimo_erro = NULL, id = LAST_INSERT_ID(id)"
        );
        $stmt->execute([
            'loja_id' => $lojaId,
            'ml_user_id' => (int) $usuario['id'],
            'nickname' => mb_substr((string) ($usuario['nickname'] ?? ('Conta ' . $usuario['id'])), 0, 120, 'UTF-8'),
            'email' => isset($usuario['email']) ? mb_substr((string) $usuario['email'], 0, 190, 'UTF-8') : null,
            'site_id' => mb_substr((string) ($usuario['site_id'] ?? 'MLB'), 0, 5),
            'permalink' => isset($usuario['permalink']) ? mb_substr((string) $usuario['permalink'], 0, 255) : null,
            'access_token' => Cripto::fechar((string) $token['access_token'], $segredo),
            'refresh_token' => isset($token['refresh_token']) ? Cripto::fechar((string) $token['refresh_token'], $segredo) : null,
            'token_expira_em' => self::expiraEm($token),
        ]);

        return (int) Database::connection()->lastInsertId();
    }

    /**
     * "Desconectar" apaga os tokens (a Kadosys deixa de conseguir operar
     * a conta) mas mantem a linha e os anuncios ja sincronizados - se o
     * vendedor reconectar a mesma conta depois, o historico volta junto.
     */
    public static function desconectar(int $id, int $lojaId): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE ml_contas SET status = 'desconectada', access_token = NULL, refresh_token = NULL,
                token_expira_em = NULL
             WHERE id = :id AND loja_id = :loja_id"
        );
        $stmt->execute(['id' => $id, 'loja_id' => $lojaId]);
    }

    public static function marcarSincronizacaoIniciada(int $id): void
    {
        Database::connection()
            ->prepare('UPDATE ml_contas SET sincronizacao_iniciada_em = NOW() WHERE id = :id')
            ->execute(['id' => $id]);
    }

    public static function marcarSincronizada(int $id): void
    {
        Database::connection()
            ->prepare('UPDATE ml_contas SET ultima_sincronizacao_em = NOW(), ultimo_erro = NULL WHERE id = :id')
            ->execute(['id' => $id]);
    }

    public static function registrarErro(int $id, string $erro): void
    {
        Database::connection()
            ->prepare('UPDATE ml_contas SET ultimo_erro = :erro WHERE id = :id')
            ->execute(['erro' => mb_substr($erro, 0, 255, 'UTF-8'), 'id' => $id]);
    }

    /**
     * Cliente da API ja autenticado como esta conta, renovando o
     * access_token antes se ele estiver pra vencer. Retorna null (e
     * marca a conta como 'expirada', com o motivo em ultimo_erro)
     * quando nao da pra renovar - o vendedor precisa reconectar.
     */
    public function clienteAutenticado(MercadoLivreClient $client, bool $forcarRenovacao = false): ?MercadoLivreClient
    {
        if (!$this->conectada()) {
            return null;
        }

        $segredo = $client->segredo();
        $accessToken = Cripto::abrir($this->accessTokenCifrado, $segredo);
        $vencido = $this->tokenExpiraEm === null
            || strtotime($this->tokenExpiraEm) - time() < self::MARGEM_RENOVACAO_SEGUNDOS;

        if ($accessToken !== null && !$vencido && !$forcarRenovacao) {
            return $client->comToken($accessToken);
        }

        $refreshToken = Cripto::abrir($this->refreshTokenCifrado, $segredo);

        if ($refreshToken === null) {
            $this->marcarExpirada('Sem permissão de acesso offline - reconecte a conta.');

            return null;
        }

        $resposta = $client->renovarToken($refreshToken);

        if ($resposta['status'] !== 200 || empty($resposta['body']['access_token'])) {
            // Corrida: outra requisicao (outra aba, o cron) pode ter
            // renovado este mesmo token um instante antes - como o
            // refresh_token e de uso unico, o nosso ja foi gasto. Nesse
            // caso a linha no banco ja tem o token novo: usa ele.
            $atual = self::find($this->id, $this->lojaId);
            if ($atual !== null && $atual->refreshTokenCifrado !== $this->refreshTokenCifrado && $atual->conectada()) {
                $novoAccess = Cripto::abrir($atual->accessTokenCifrado, $segredo);
                if ($novoAccess !== null && $atual->tokenExpiraEm !== null && strtotime($atual->tokenExpiraEm) > time()) {
                    return $client->comToken($novoAccess);
                }
            }

            // invalid_grant = refresh_token revogado/expirado (o vendedor
            // tirou a permissao, trocou a senha, ou ficou 6 meses sem
            // usar). Erro de rede/5xx nao derruba a conexao - so tenta de
            // novo na proxima vez.
            if (in_array($resposta['status'], [400, 401, 403], true)) {
                $this->marcarExpirada('A autorização expirou ou foi revogada no Mercado Livre - reconecte a conta.');
            } else {
                self::registrarErro($this->id, MercadoLivreClient::mensagemErro($resposta));
            }

            return null;
        }

        $token = $resposta['body'];
        $stmt = Database::connection()->prepare(
            'UPDATE ml_contas SET access_token = :access_token, refresh_token = :refresh_token,
                token_expira_em = :token_expira_em, ultimo_erro = NULL
             WHERE id = :id'
        );
        $stmt->execute([
            'access_token' => Cripto::fechar((string) $token['access_token'], $segredo),
            // Uso unico: se a resposta nao trouxer um novo (nao deveria
            // acontecer com offline_access), mantem o atual.
            'refresh_token' => isset($token['refresh_token'])
                ? Cripto::fechar((string) $token['refresh_token'], $segredo)
                : $this->refreshTokenCifrado,
            'token_expira_em' => self::expiraEm($token),
            'id' => $this->id,
        ]);

        return $client->comToken((string) $token['access_token']);
    }

    /**
     * Confere se a autorizacao ainda vale de verdade. O Mercado Livre so
     * avisa que o vendedor desvinculou o app quando uma chamada volta
     * 401 - nessa hora forca a renovacao, que falha (invalid_grant) e
     * marca a conta como expirada. Retorna se continua conectada.
     */
    public function conferirAcesso(MercadoLivreClient $client): bool
    {
        $api = $this->clienteAutenticado($client);

        if ($api === null) {
            return false;
        }

        if ($api->usuarioAtual()['status'] !== 401) {
            // acesso ok: some o aviso antigo de token recusado
            if (str_contains((string) $this->ultimoErro, '401')) {
                Database::connection()->prepare('UPDATE ml_contas SET ultimo_erro = NULL WHERE id = :id')->execute(['id' => $this->id]);
            }

            return true;
        }

        return $this->clienteAutenticado($client, true) !== null;
    }

    /** Depois de um 401 numa chamada comum: tenta renovar; se nao der, marca expirada. */
    public function aposRecusaDoToken(MercadoLivreClient $client): void
    {
        $this->clienteAutenticado($client, true);
    }

    private function marcarExpirada(string $motivo): void
    {
        Database::connection()
            ->prepare("UPDATE ml_contas SET status = 'expirada', ultimo_erro = :erro WHERE id = :id")
            ->execute(['erro' => $motivo, 'id' => $this->id]);
    }

    private static function expiraEm(array $token): string
    {
        $segundos = max(60, (int) ($token['expires_in'] ?? 21600));

        return date('Y-m-d H:i:s', time() + $segundos);
    }

    private static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            lojaId: (int) $row['loja_id'],
            mlUserId: (int) $row['ml_user_id'],
            nickname: (string) $row['nickname'],
            email: $row['email'],
            siteId: (string) $row['site_id'],
            permalink: $row['permalink'],
            accessTokenCifrado: $row['access_token'],
            refreshTokenCifrado: $row['refresh_token'],
            tokenExpiraEm: $row['token_expira_em'],
            status: (string) $row['status'],
            ultimoErro: $row['ultimo_erro'],
            sincronizacaoIniciadaEm: $row['sincronizacao_iniciada_em'],
            ultimaSincronizacaoEm: $row['ultima_sincronizacao_em'],
            createdAt: $row['created_at'],
        );
    }
}
