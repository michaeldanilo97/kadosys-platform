<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\CatalogoNeo;
use Neo\Core\Database;
use Neo\Core\GuiaCategorias;
use Neo\Core\Regioes;

/**
 * Concessionarias (distribuidoras) e os padroes de construcao de cada uma.
 * Tudo e cadastrado pela equipe (norma, revisao, PDF, cabos exigidos);
 * o sistema nao preenche nenhum dado tecnico de concessionaria.
 */
final class Concessionaria
{
    public const HOMOLOGACAO = [
        'nao_informado' => 'Não informado',
        'sim' => 'Neocable homologada',
        'em_processo' => 'Homologação em andamento',
        'nao' => 'Não homologada',
    ];

    public static function lista(string $busca = '', bool $todas = false): array
    {
        $sql = 'SELECT c.*, COUNT(p.id) AS padroes FROM concessionarias c LEFT JOIN concessionaria_padroes p ON p.concessionaria_id = c.id';
        $onde = [];
        $args = [];

        if (!$todas) {
            $onde[] = 'c.ativo = 1';
        }

        if (trim($busca) !== '') {
            $like = '%' . addcslashes(trim($busca), '%_\\') . '%';
            $onde[] = '(c.nome LIKE ? OR c.sigla LIKE ? OR c.ufs LIKE ?)';
            array_push($args, $like, $like, $like);
        }

        $s = Database::connection()->prepare($sql . ($onde ? ' WHERE ' . implode(' AND ', $onde) : '') . ' GROUP BY c.id ORDER BY c.nome');
        $s->execute($args);

        return $s->fetchAll();
    }

    public static function buscar(int $id): ?array
    {
        $s = Database::connection()->prepare('SELECT * FROM concessionarias WHERE id = ?');
        $s->execute([$id]);

        return $s->fetch() ?: null;
    }

    /** UFs validas separadas por virgula ("SP, RJ"); lixo e repetidas saem. */
    public static function ufs(string $texto): ?string
    {
        preg_match_all('/[A-Za-z]{2}/', $texto, $m);
        $ufs = array_values(array_unique(array_filter(array_map('strtoupper', $m[0]), static fn ($u) => isset(Regioes::POR_UF[$u]) && $u !== 'EX')));

        return $ufs === [] ? null : implode(', ', $ufs);
    }

    public static function url(?string $u): ?string
    {
        $u = trim((string) $u);

        if ($u === '') {
            return null;
        }

        if (!preg_match('~^https?://~i', $u)) {
            $u = 'https://' . $u;
        }

        return filter_var($u, FILTER_VALIDATE_URL) !== false && mb_strlen($u) <= 255 ? $u : throw new \InvalidArgumentException('Endereço inválido: ' . $u);
    }

    /** @return int id */
    public static function salvar(array $d, ?int $id, int $usuarioId): int
    {
        $nome = trim((string) ($d['nome'] ?? ''));

        if ($nome === '') {
            throw new \InvalidArgumentException('Informe o nome da concessionária.');
        }

        $nome = mb_substr($nome, 0, 120);
        $pdo = Database::connection();
        $dup = $pdo->prepare('SELECT id FROM concessionarias WHERE nome = ? AND id <> ?');
        $dup->execute([$nome, $id ?? 0]);

        if ($dup->fetchColumn()) {
            throw new \InvalidArgumentException('Já existe uma concessionária com o nome "' . $nome . '".');
        }

        $hom = (string) ($d['homologacao'] ?? 'nao_informado');
        $vals = [
            $nome,
            ($s = trim((string) ($d['sigla'] ?? ''))) === '' ? null : mb_substr($s, 0, 30),
            self::ufs((string) ($d['ufs'] ?? '')),
            self::url($d['site'] ?? null),
            isset(self::HOMOLOGACAO[$hom]) ? $hom : 'nao_informado',
            ($o = trim((string) ($d['observacao'] ?? ''))) === '' ? null : mb_substr($o, 0, 5000),
            !empty($d['ativo']) ? 1 : 0,
            $usuarioId,
        ];

        if ($id === null) {
            $pdo->prepare('INSERT INTO concessionarias (nome, sigla, ufs, site, homologacao, observacao, ativo, atualizado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute($vals);
            $id = (int) $pdo->lastInsertId();
        } else {
            $vals[] = $id;
            $pdo->prepare('UPDATE concessionarias SET nome = ?, sigla = ?, ufs = ?, site = ?, homologacao = ?, observacao = ?, ativo = ?, atualizado_por = ? WHERE id = ?')->execute($vals);
        }

        LogOperacao::registrar($usuarioId, 'concessionaria_salva', 'concessionaria', ['id' => $id]);

        return $id;
    }

    /** @return string[] arquivos dos padroes, para apagar do disco */
    public static function excluir(int $id, int $usuarioId): array
    {
        $pdo = Database::connection();
        $s = $pdo->prepare('SELECT arquivo FROM concessionaria_padroes WHERE concessionaria_id = ? AND arquivo IS NOT NULL');
        $s->execute([$id]);
        $arquivos = $s->fetchAll(\PDO::FETCH_COLUMN);
        $pdo->prepare('DELETE FROM concessionarias WHERE id = ?')->execute([$id]);
        LogOperacao::registrar($usuarioId, 'concessionaria_excluida', 'concessionaria', ['id' => $id]);

        return $arquivos;
    }

    public static function padroes(int $concessionariaId): array
    {
        $s = Database::connection()->prepare('SELECT * FROM concessionaria_padroes WHERE concessionaria_id = ? ORDER BY categoria IS NULL, categoria, titulo');
        $s->execute([$concessionariaId]);

        return array_map([self::class, 'normalizarPadrao'], $s->fetchAll());
    }

    public static function padrao(int $id): ?array
    {
        $s = Database::connection()->prepare('SELECT * FROM concessionaria_padroes WHERE id = ?');
        $s->execute([$id]);
        $p = $s->fetch();

        return $p ? self::normalizarPadrao($p) : null;
    }

    private static function normalizarPadrao(array $p): array
    {
        $p['linhas'] = array_values(array_filter(explode(',', (string) $p['linhas']), static fn ($l) => CatalogoNeo::linha($l) !== null));

        return $p;
    }

    /**
     * Grava um padrao. $arquivo ja salvo (MktArquivos::salvar) ou null.
     * @return array{id:int, antigo:?string} antigo = arquivo substituido (apagar do disco)
     */
    public static function salvarPadrao(int $concessionariaId, array $d, ?array $arquivo, ?int $id, int $usuarioId): array
    {
        $titulo = trim((string) ($d['titulo'] ?? ''));

        if ($titulo === '') {
            throw new \InvalidArgumentException('Informe o título do padrão (ex.: "Padrão de entrada BT", "Rede secundária").');
        }

        $cat = (string) ($d['categoria'] ?? '');
        $data = trim((string) ($d['publicado_em'] ?? ''));

        if ($data !== '' && (\DateTimeImmutable::createFromFormat('!Y-m-d', $data) === false || \DateTimeImmutable::createFromFormat('!Y-m-d', $data)->format('Y-m-d') !== $data)) {
            throw new \InvalidArgumentException('Data de publicação inválida.');
        }

        $linhas = array_values(array_unique(array_filter((array) ($d['linhas'] ?? []), static fn ($l) => is_string($l) && CatalogoNeo::linha($l) !== null)));
        $txt = static fn ($k, $max) => ($v = trim((string) ($d[$k] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
        $vals = [
            GuiaCategorias::existe($cat) ? $cat : null,
            mb_substr($titulo, 0, 160),
            $txt('documento', 80),
            $txt('revisao', 40),
            $data === '' ? null : $data,
            self::url($d['link'] ?? null),
            $txt('especificacao', 10000),
            $linhas === [] ? null : implode(',', $linhas),
            $usuarioId,
        ];
        $pdo = Database::connection();
        $antigo = null;

        if ($id === null) {
            $pdo->prepare('INSERT INTO concessionaria_padroes (categoria, titulo, documento, revisao, publicado_em, link, especificacao, linhas, atualizado_por, concessionaria_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([...$vals, $concessionariaId]);
            $id = (int) $pdo->lastInsertId();
        } else {
            $pdo->prepare('UPDATE concessionaria_padroes SET categoria = ?, titulo = ?, documento = ?, revisao = ?, publicado_em = ?, link = ?, especificacao = ?, linhas = ?, atualizado_por = ? WHERE id = ? AND concessionaria_id = ?')
                ->execute([...$vals, $id, $concessionariaId]);
        }

        if ($arquivo !== null) {
            $s = $pdo->prepare('SELECT arquivo FROM concessionaria_padroes WHERE id = ?');
            $s->execute([$id]);
            $antigo = $s->fetchColumn() ?: null;
            $pdo->prepare('UPDATE concessionaria_padroes SET arquivo = ?, arquivo_nome = ?, arquivo_tamanho = ? WHERE id = ?')
                ->execute([$arquivo['arquivo'], $arquivo['nome_original'], $arquivo['tamanho'], $id]);
        } elseif (!empty($d['remover_arquivo'])) {
            $s = $pdo->prepare('SELECT arquivo FROM concessionaria_padroes WHERE id = ?');
            $s->execute([$id]);
            $antigo = $s->fetchColumn() ?: null;
            $pdo->prepare('UPDATE concessionaria_padroes SET arquivo = NULL, arquivo_nome = NULL, arquivo_tamanho = NULL WHERE id = ?')->execute([$id]);
        }

        LogOperacao::registrar($usuarioId, 'concessionaria_padrao_salvo', 'concessionaria', ['id' => $concessionariaId, 'padrao' => $id]);

        return ['id' => $id, 'antigo' => $antigo];
    }

    /** @return ?string arquivo para apagar do disco */
    public static function excluirPadrao(int $id, int $usuarioId): ?string
    {
        $p = self::padrao($id);

        if ($p === null) {
            return null;
        }

        Database::connection()->prepare('DELETE FROM concessionaria_padroes WHERE id = ?')->execute([$id]);
        LogOperacao::registrar($usuarioId, 'concessionaria_padrao_excluido', 'concessionaria', ['id' => (int) $p['concessionaria_id'], 'padrao' => $id]);

        return $p['arquivo'];
    }

    /**
     * Padroes (de concessionarias ativas) que citam a linha ou a categoria.
     * @return array<int, array> com nome/sigla da concessionaria
     */
    public static function padroesPara(?string $linha, ?string $categoria): array
    {
        if ($linha === null && $categoria === null) {
            return [];
        }

        $s = Database::connection()->prepare('SELECT p.*, c.nome AS concessionaria, c.sigla, c.ufs, c.homologacao FROM concessionaria_padroes p
            JOIN concessionarias c ON c.id = p.concessionaria_id
            WHERE c.ativo = 1 AND (FIND_IN_SET(?, p.linhas) > 0 OR p.categoria = ?) ORDER BY c.nome, p.titulo');
        $s->execute([(string) $linha, (string) $categoria]);

        return array_map([self::class, 'normalizarPadrao'], $s->fetchAll());
    }
}
