<?php

declare(strict_types=1);

namespace Alelupi;

/**
 * Perfis da area das criancas. A crianca entra com apelido + personagem
 * + "senha de figurinhas" (4 figuras em ordem, 8 opcoes = 4096 combinacoes),
 * com bloqueio depois de erros seguidos.
 */
final class Perfil
{
    /** Figurinhas da senha: chave => [emoji, nome falado]. */
    public const FIGURAS = [
        'arcoiris' => ['🌈', 'arco-íris'],
        'estrela' => ['⭐', 'estrela'],
        'coracao' => ['❤️', 'coração'],
        'ovelha' => ['🐑', 'ovelha'],
        'peixe' => ['🐟', 'peixe'],
        'maca' => ['🍎', 'maçã'],
        'nota' => ['🎵', 'nota musical'],
        'pomba' => ['🕊️', 'pomba'],
    ];
    public const TAM_SENHA = 4;
    public const MAX_FALHAS_APELIDO = 5;
    public const MAX_FALHAS_IP = 30;
    public const BLOQUEIO_MIN = 15;

    /** Apelido: 3 a 20 letras, numeros ou espaco. */
    public static function apelidoValido(string $a): bool
    {
        return (bool) preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ]{1,18}[\p{L}\p{N}]$/u', $a);
    }

    public static function limparApelido(string $a): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $a));
    }

    /** @param list<string> $figuras */
    public static function senhaValida(array $figuras): bool
    {
        if (count($figuras) !== self::TAM_SENHA) {
            return false;
        }

        foreach ($figuras as $f) {
            if (!is_string($f) || !isset(self::FIGURAS[$f])) {
                return false;
            }
        }

        return true;
    }

    public static function avatarValido(string $a): bool
    {
        return isset(App::conteudo('turma')[$a]);
    }

    /** @param list<string> $figuras  @return int|string id ou mensagem de erro */
    public static function criar(string $apelido, string $avatar, array $figuras): int|string
    {
        $apelido = self::limparApelido($apelido);

        if (!self::apelidoValido($apelido)) {
            return 'O apelido precisa ter de 3 a 20 letras ou números.';
        }

        if (!self::avatarValido($avatar)) {
            return 'Escolha um amigo da Turma do Alelupi.';
        }

        if (!self::senhaValida($figuras)) {
            return 'Toque em ' . self::TAM_SENHA . ' figurinhas para a sua senha.';
        }

        $pdo = Db::pdo();
        $existe = $pdo->prepare('SELECT 1 FROM perfis WHERE apelido = ?');
        $existe->execute([$apelido]);

        if ($existe->fetchColumn()) {
            return 'Esse apelido já tem dono. Que tal outro?';
        }

        $pdo->prepare('INSERT INTO perfis (apelido, avatar, senha_hash, criado_em) VALUES (?, ?, ?, ?)')
            ->execute([$apelido, $avatar, password_hash(implode('-', $figuras), PASSWORD_DEFAULT), date('c')]);

        return (int) $pdo->lastInsertId();
    }

    /** @param list<string> $figuras  @return int|string id ou mensagem de erro */
    public static function entrar(string $apelido, array $figuras, string $ip): int|string
    {
        $apelido = self::limparApelido($apelido);
        $chaveA = 'a:' . mb_strtolower($apelido, 'UTF-8');
        $chaveIp = 'ip:' . $ip;

        if (self::bloqueado($chaveA, self::MAX_FALHAS_APELIDO) || self::bloqueado($chaveIp, self::MAX_FALHAS_IP)) {
            return 'Muitas tentativas. Espere ' . self::BLOQUEIO_MIN . ' minutinhos ou chame um adulto.';
        }

        $st = Db::pdo()->prepare('SELECT id, senha_hash FROM perfis WHERE apelido = ?');
        $st->execute([$apelido]);
        $p = $st->fetch();

        if (!$p || !self::senhaValida($figuras) || !password_verify(implode('-', $figuras), $p['senha_hash'])) {
            self::falhou($chaveA);
            self::falhou($chaveIp);

            return 'Ops! Apelido ou figurinhas não combinam. Tente de novo!';
        }

        self::limpar($chaveA);
        Db::pdo()->prepare('UPDATE perfis SET ultimo_acesso_em = ? WHERE id = ?')->execute([date('c'), $p['id']]);

        return (int) $p['id'];
    }

    public static function buscar(int $id): ?array
    {
        $st = Db::pdo()->prepare('SELECT p.id, p.apelido, p.avatar, p.criado_em, COALESCE(SUM(c.estrelas), 0) AS estrelas
            FROM perfis p LEFT JOIN conquistas c ON c.perfil_id = p.id WHERE p.id = ? GROUP BY p.id');
        $st->execute([$id]);
        $p = $st->fetch();

        if (!$p) {
            return null;
        }

        $p['estrelas'] = (int) $p['estrelas'];

        return $p;
    }

    /** Estrelas por jogo/chave (melhor resultado). @return array<string, int> */
    public static function conquistas(int $id): array
    {
        $st = Db::pdo()->prepare('SELECT jogo, chave, estrelas FROM conquistas WHERE perfil_id = ?');
        $st->execute([$id]);
        $r = [];

        foreach ($st->fetchAll() as $c) {
            $r[$c['jogo'] . ':' . $c['chave']] = (int) $c['estrelas'];
        }

        return $r;
    }

    /** Guarda o melhor resultado (0 a 3 estrelas). Devolve o total de estrelas. */
    public static function registrar(int $id, string $jogo, string $chave, int $estrelas): int
    {
        $estrelas = max(0, min(3, $estrelas));
        Db::pdo()->prepare('INSERT INTO conquistas (perfil_id, jogo, chave, estrelas, feito_em) VALUES (?, ?, ?, ?, ?)
            ON CONFLICT (perfil_id, jogo, chave) DO UPDATE SET estrelas = MAX(estrelas, excluded.estrelas), vezes = vezes + 1, feito_em = excluded.feito_em')
            ->execute([$id, $jogo, $chave, $estrelas, date('c')]);

        return (int) (self::buscar($id)['estrelas'] ?? 0);
    }

    public static function apagar(int $id): void
    {
        Db::pdo()->prepare('DELETE FROM perfis WHERE id = ?')->execute([$id]);
    }

    private static function bloqueado(string $chave, int $max): bool
    {
        $st = Db::pdo()->prepare('SELECT falhas, desde FROM tentativas WHERE chave = ?');
        $st->execute([$chave]);
        $t = $st->fetch();

        if (!$t) {
            return false;
        }

        if (strtotime($t['desde']) < time() - self::BLOQUEIO_MIN * 60) {
            self::limpar($chave);

            return false;
        }

        return (int) $t['falhas'] >= $max;
    }

    private static function falhou(string $chave): void
    {
        $pdo = Db::pdo();
        $pdo->prepare('DELETE FROM tentativas WHERE chave = ? AND desde < ?')->execute([$chave, date('c', time() - self::BLOQUEIO_MIN * 60)]);
        $pdo->prepare('INSERT INTO tentativas (chave, falhas, desde) VALUES (?, 1, ?) ON CONFLICT (chave) DO UPDATE SET falhas = falhas + 1')
            ->execute([$chave, date('c')]);
    }

    private static function limpar(string $chave): void
    {
        Db::pdo()->prepare('DELETE FROM tentativas WHERE chave = ?')->execute([$chave]);
    }
}
