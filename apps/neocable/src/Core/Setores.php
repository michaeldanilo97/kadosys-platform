<?php

declare(strict_types=1);

namespace Neo\Core;

use PDO;

/**
 * Setores da empresa. O setor do usuario LIMITA o que pode ser liberado
 * para ele: uma permissao so vale se estiver marcada para a pessoa E
 * permitida para o setor (tabela setor_acessos, editavel pelo gestor em
 * Usuarios > Setores e acessos). O perfil Gestor continua com acesso total.
 *
 * Usuario sem setor (cadastros antigos) nao e limitado ate o gestor
 * escolher o setor - a tela de usuarios avisa quem esta sem setor.
 */
final class Setores
{
    /** Nome do setor (e o valor gravado em usuarios.setor). */
    public const LISTA = ['Comercial', 'Marketing', 'Logística', 'Diretoria', 'Financeiro', 'Administrativo / RH', 'Produção / Fábrica'];

    /**
     * Padrao de fabrica (o mesmo que a migracao grava; "Restaurar padrão" volta para isto).
     * permitidas: o que o gestor PODE liberar; pacote: ja vem marcado ao escolher o setor.
     */
    public const PADRAO = [
        'Comercial' => [
            'permitidas' => ['comercial.dashboard', 'comercial.vendas', 'comercial.faturamento', 'comercial.clientes.ver', 'comercial.grupos.ver', 'comercial.produtos.ver',
                'comercial.tabelas.ver', 'comercial.precos', 'comercial.inteligencia', 'comercial.metas', 'comercial.apresentacao', 'comercial.pendencias.ver',
                'comercial.importacoes.ver', 'comercial.clientes.editar', 'comercial.grupos.editar', 'comercial.produtos.editar', 'comercial.importar',
                'comercial.tabelas.importar', 'comercial.pendencias.tratar', 'comercial.propostas', 'comercial.metas.editar', 'marketing.vitrine', 'equipe.avisos'],
            'pacote' => ['comercial.clientes.ver', 'comercial.grupos.ver', 'comercial.produtos.ver', 'comercial.tabelas.ver', 'comercial.metas', 'comercial.propostas', 'marketing.vitrine'],
        ],
        'Marketing' => [
            'permitidas' => ['marketing.vitrine', 'marketing.gerenciar', 'marketing.tv', 'equipe.avisos'],
            'pacote' => ['marketing.vitrine', 'marketing.gerenciar', 'marketing.tv', 'equipe.avisos'],
        ],
        'Logística' => [
            'permitidas' => ['equipe.avisos'],
            'pacote' => [],
        ],
        'Diretoria' => [
            'permitidas' => ['*'],
            'pacote' => ['comercial.dashboard', 'comercial.vendas', 'comercial.faturamento', 'comercial.clientes.ver', 'comercial.grupos.ver', 'comercial.produtos.ver',
                'comercial.tabelas.ver', 'comercial.precos', 'comercial.inteligencia', 'comercial.metas', 'comercial.apresentacao', 'marketing.vitrine', 'equipe.avisos'],
        ],
        'Financeiro' => [
            'permitidas' => ['comercial.dashboard', 'comercial.vendas', 'comercial.faturamento', 'comercial.clientes.ver', 'comercial.grupos.ver', 'comercial.inteligencia',
                'comercial.metas', 'comercial.apresentacao', 'comercial.importacoes.ver', 'equipe.avisos'],
            'pacote' => ['comercial.faturamento', 'comercial.clientes.ver'],
        ],
        'Administrativo / RH' => [
            'permitidas' => ['equipe.avisos', 'marketing.tv'],
            'pacote' => [],
        ],
        'Produção / Fábrica' => [
            'permitidas' => ['comercial.produtos.ver', 'comercial.tabelas.ver', 'equipe.avisos'],
            'pacote' => ['comercial.produtos.ver'],
        ],
    ];

    /** @var array<string, array{permitidas: array<int, string>, pacote: array<int, string>}>|null */
    private static ?array $cache = null;

    public static function existe(?string $setor): bool
    {
        return $setor !== null && in_array($setor, self::LISTA, true);
    }

    /** Configuracao atual (banco). @return array<string, array{permitidas: array<int, string>, pacote: array<int, string>}> */
    public static function config(): array
    {
        if (self::$cache === null) {
            $c = array_fill_keys(self::LISTA, ['permitidas' => [], 'pacote' => []]);

            foreach (Database::connection()->query('SELECT setor, permissao, padrao FROM setor_acessos ORDER BY setor, permissao')->fetchAll() as $r) {
                if (isset($c[$r['setor']]) && Permissoes::existe((string) $r['permissao'])) {
                    $c[$r['setor']]['permitidas'][] = (string) $r['permissao'];

                    if ((int) $r['padrao'] === 1) {
                        $c[$r['setor']]['pacote'][] = (string) $r['permissao'];
                    }
                }
            }

            self::$cache = $c;
        }

        return self::$cache;
    }

    /** @return array<int, string> */
    public static function permitidas(string $setor): array
    {
        return self::config()[$setor]['permitidas'] ?? [];
    }

    /** @return array<int, string> */
    public static function pacote(string $setor): array
    {
        return self::config()[$setor]['pacote'] ?? [];
    }

    /** O que vale para o usuario: so o que o setor permite (sem setor = sem limite). @param array<int, string> $marcadas */
    public static function filtrar(?string $setor, array $marcadas): array
    {
        if (!self::existe($setor)) {
            return array_values($marcadas);
        }

        return array_values(array_intersect($marcadas, self::permitidas($setor)));
    }

    /**
     * Grava a configuracao de todos os setores.
     * @param array<string, array{permitidas: array<int, string>, pacote: array<int, string>}> $config
     */
    public static function salvar(array $config): void
    {
        Database::transacao(static function (PDO $pdo) use ($config): void {
            $pdo->exec('DELETE FROM setor_acessos');
            $ins = $pdo->prepare('INSERT INTO setor_acessos (setor, permissao, padrao) VALUES (?, ?, ?)');

            foreach (self::LISTA as $setor) {
                $permitidas = array_values(array_unique(array_filter($config[$setor]['permitidas'] ?? [], [Permissoes::class, 'existe'])));

                foreach ($permitidas as $p) {
                    $ins->execute([$setor, $p, in_array($p, $config[$setor]['pacote'] ?? [], true) ? 1 : 0]);
                }
            }
        });
        self::$cache = null;
    }

    /** Padrao de fabrica expandido ('*' = todas). @return array<string, array{permitidas: array<int, string>, pacote: array<int, string>}> */
    public static function padrao(): array
    {
        $saida = [];

        foreach (self::PADRAO as $setor => $c) {
            $permitidas = $c['permitidas'] === ['*'] ? Permissoes::chaves() : $c['permitidas'];
            $saida[$setor] = ['permitidas' => $permitidas, 'pacote' => array_values(array_intersect($c['pacote'], $permitidas))];
        }

        return $saida;
    }

    /** Fragmento SQL: o usuario (alias $u) tem a permissao valendo (gestor, ou marcada e permitida no setor). */
    public static function sqlTem(string $u, string $permissao): string
    {
        $p = Database::connection()->quote($permissao);

        return "({$u}.perfil = 'gestor' OR (EXISTS (SELECT 1 FROM usuario_permissoes up WHERE up.usuario_id = {$u}.id AND up.permissao = {$p})"
            . " AND ({$u}.setor IS NULL OR EXISTS (SELECT 1 FROM setor_acessos sa WHERE sa.setor = {$u}.setor AND sa.permissao = {$p}))))";
    }

    public static function limparCache(): void
    {
        self::$cache = null;
    }
}
