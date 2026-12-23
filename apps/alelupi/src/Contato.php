<?php

declare(strict_types=1);

namespace Alelupi;

/**
 * Contato de adultos (empresas, igrejas, imprensa). As mensagens ficam no
 * banco para o painel /admin e, se houver e-mail configurado, chega um aviso.
 */
final class Contato
{
    public const MAX_POR_HORA = 5;
    public const TEMPO_MINIMO_SEG = 3;

    /** @var (callable(string, string, string, string): bool)|null para os testes */
    public static $enviarEmail = null;

    /**
     * @param array<string, mixed> $d
     * @return array{0: ?array, 1: array<string, string>} [dados limpos, erros por campo]
     */
    public static function validar(array $d): array
    {
        $v = [
            'assunto' => (string) ($d['assunto'] ?? ''),
            'nome' => self::linha($d['nome'] ?? '', 100),
            'empresa' => self::linha($d['empresa'] ?? '', 120),
            'email' => mb_strtolower(self::linha($d['email'] ?? '', 160), 'UTF-8'),
            'telefone' => self::linha($d['telefone'] ?? '', 30),
            'mensagem' => trim(str_replace("\r", '', (string) ($d['mensagem'] ?? ''))),
        ];
        $e = [];

        if (!isset(App::conteudo('assuntos')[$v['assunto']])) {
            $e['assunto'] = 'Escolha o assunto.';
        }

        if (mb_strlen($v['nome']) < 2) {
            $e['nome'] = 'Informe o seu nome.';
        }

        if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            $e['email'] = 'Informe um e-mail válido.';
        }

        if ($v['telefone'] !== '' && !preg_match('/^[0-9 ()+\-.]{8,30}$/', $v['telefone'])) {
            $e['telefone'] = 'Telefone com números, espaço, parênteses ou traço.';
        }

        $tam = mb_strlen($v['mensagem']);

        if ($tam < 10 || $tam > 3000) {
            $e['mensagem'] = 'Escreva a mensagem (de 10 a 3.000 letras).';
        }

        if (($d['aceite'] ?? '') !== '1') {
            $e['aceite'] = 'Marque a autorização para podermos responder.';
        }

        return [$e === [] ? $v : null, $e];
    }

    /** Limite de mensagens por IP (a IP nao e guardada junto da mensagem). */
    public static function liberado(string $ip): bool
    {
        $st = Db::pdo()->prepare('SELECT falhas, desde FROM tentativas WHERE chave = ?');
        $st->execute(['contato:' . $ip]);
        $t = $st->fetch();

        return !$t || strtotime($t['desde']) < time() - 3600 || (int) $t['falhas'] < self::MAX_POR_HORA;
    }

    public static function salvar(array $v, string $ip): int
    {
        $pdo = Db::pdo();
        $pdo->prepare('DELETE FROM tentativas WHERE chave = ? AND desde < ?')->execute(['contato:' . $ip, date('c', time() - 3600)]);
        $pdo->prepare('INSERT INTO tentativas (chave, falhas, desde) VALUES (?, 1, ?) ON CONFLICT (chave) DO UPDATE SET falhas = falhas + 1')
            ->execute(['contato:' . $ip, date('c')]);
        $pdo->prepare('INSERT INTO mensagens (assunto, nome, empresa, email, telefone, mensagem, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$v['assunto'], $v['nome'], $v['empresa'] ?: null, $v['email'], $v['telefone'] ?: null, $v['mensagem'], date('c')]);
        $id = (int) $pdo->lastInsertId();
        self::avisar($v);

        return $id;
    }

    /** Aviso por e-mail para o canal (se configurado). Falhar aqui nao perde a mensagem. */
    private static function avisar(array $v): void
    {
        $para = (string) App::config('contato.email');

        if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $assunto = 'Contato pelo site: ' . App::conteudo('assuntos')[$v['assunto']] . ' - ' . $v['nome'];
        $corpo = 'Assunto: ' . App::conteudo('assuntos')[$v['assunto']] . "\n"
            . 'Nome: ' . $v['nome'] . "\n"
            . ($v['empresa'] !== '' ? 'Empresa/igreja: ' . $v['empresa'] . "\n" : '')
            . 'E-mail: ' . $v['email'] . "\n"
            . ($v['telefone'] !== '' ? 'Telefone: ' . $v['telefone'] . "\n" : '')
            . "\n" . $v['mensagem'] . "\n\n-- \nMensagem guardada também no painel: " . App::config('url') . "/admin\n";

        if (self::$enviarEmail !== null) {
            (self::$enviarEmail)($para, $assunto, $corpo, $v['email']);

            return;
        }

        $host = (string) (parse_url((string) App::config('url'), PHP_URL_HOST) ?: 'localhost');
        $cab = 'From: Site Alelupi <nao-responda@' . $host . ">\r\nReply-To: " . $v['email'] . "\r\nContent-Type: text/plain; charset=UTF-8";
        @mail($para, '=?UTF-8?B?' . base64_encode($assunto) . '?=', $corpo, $cab);
    }

    /** @return list<array> */
    public static function listar(): array
    {
        return Db::pdo()->query('SELECT * FROM mensagens ORDER BY (lida_em IS NOT NULL), id DESC LIMIT 500')->fetchAll();
    }

    public static function naoLidas(): int
    {
        return (int) Db::pdo()->query('SELECT COUNT(*) FROM mensagens WHERE lida_em IS NULL')->fetchColumn();
    }

    public static function marcarLida(int $id, bool $lida): void
    {
        Db::pdo()->prepare('UPDATE mensagens SET lida_em = ? WHERE id = ?')->execute([$lida ? date('c') : null, $id]);
    }

    public static function apagar(int $id): void
    {
        Db::pdo()->prepare('DELETE FROM mensagens WHERE id = ?')->execute([$id]);
    }

    /** Uma linha de texto, sem quebras (evita injecao em cabecalho de e-mail). */
    private static function linha(mixed $s, int $max): string
    {
        return mb_substr(trim((string) preg_replace('/[\r\n\t\x00-\x1F\x7F]+/u', ' ', (string) $s)), 0, $max);
    }
}
