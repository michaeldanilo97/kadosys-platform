<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;
use Neo\Core\Formato;
use Neo\Core\Mailer;
use Neo\Core\Noticias;
use Neo\Core\View;

/**
 * Resumo semanal por e-mail para os gestores.
 *
 * Semana = ultima semana completa (segunda a domingo) antes da data de
 * referencia, comparada com a semana anterior. Todos os numeros vem das
 * mesmas consultas do painel (Indicadores, respeitando as regras de
 * indicadores); nada e estimado. O dolar e as noticias sao informativos:
 * se a fonte nao responder, o bloco sai do e-mail.
 */
final class ResumoSemanal
{
    public const CHAVE_ATIVO = 'resumo_semanal_ativo';
    public const CHAVE_DESTINOS = 'resumo_semanal_destinatarios';
    public const CHAVE_ULTIMA = 'resumo_semanal_ultima';

    private const URL_DOLAR = 'https://economia.awesomeapi.com.br/json/last/USD-BRL';

    // --- configuracao -----------------------------------------------------------

    /** @return array{ativo:bool, destinatarios:array<int,string>, ultima:?string} */
    public static function config(): array
    {
        $v = [];

        $stmt = Database::connection()->prepare('SELECT chave, valor FROM configuracoes WHERE chave IN (?, ?, ?)');
        $stmt->execute([self::CHAVE_ATIVO, self::CHAVE_DESTINOS, self::CHAVE_ULTIMA]);

        foreach ($stmt->fetchAll() as $r) {
            $v[$r['chave']] = (string) $r['valor'];
        }

        return [
            'ativo' => ($v[self::CHAVE_ATIVO] ?? '1') === '1',
            'destinatarios' => self::listaEmails($v[self::CHAVE_DESTINOS] ?? ''),
            'ultima' => $v[self::CHAVE_ULTIMA] ?? null,
        ];
    }

    /** Separa e valida e-mails (virgula, ponto e virgula, espaco ou linha). @return array<int, string> */
    public static function listaEmails(string $texto): array
    {
        $saida = [];

        foreach (preg_split('/[\s,;]+/', mb_strtolower(trim($texto))) ?: [] as $e) {
            if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) {
                $saida[$e] = $e;
            }
        }

        return array_values($saida);
    }

    public static function salvarConfig(bool $ativo, array $destinatarios, int $usuarioId): void
    {
        self::gravar(self::CHAVE_ATIVO, $ativo ? '1' : '0', $usuarioId);
        self::gravar(self::CHAVE_DESTINOS, implode(', ', $destinatarios), $usuarioId);
    }

    private static function gravar(string $chave, string $valor, ?int $usuarioId): void
    {
        Database::connection()->prepare(
            'INSERT INTO configuracoes (chave, valor, atualizado_por) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor), atualizado_por = VALUES(atualizado_por)'
        )->execute([$chave, $valor, $usuarioId]);
    }

    /**
     * Quem recebe: os e-mails configurados; se nenhum, os gestores ativos.
     * @return array<int, array{email:string, nome:string}>
     */
    public static function destinatarios(): array
    {
        $lista = self::config()['destinatarios'];

        if ($lista !== []) {
            return array_map(static fn (string $e) => ['email' => $e, 'nome' => $e], $lista);
        }

        $rows = Database::connection()->query("SELECT email, nome FROM usuarios WHERE perfil = 'gestor' AND ativo = 1 AND email IS NOT NULL AND email <> '' ORDER BY nome")->fetchAll();

        return array_map(static fn (array $r) => ['email' => (string) $r['email'], 'nome' => (string) $r['nome']], $rows);
    }

    // --- dados ------------------------------------------------------------------

    /** Ultima semana completa (seg-dom) antes de $referencia e a semana anterior a ela. */
    public static function semana(string $referencia = 'today'): array
    {
        $ref = new \DateTimeImmutable($referencia);
        // domingo mais recente antes da data de referencia (se hoje e domingo, a semana ainda nao fechou)
        $fim = $ref->modify('last sunday');
        $inicio = $fim->modify('-6 days');

        return [
            'atual' => [$inicio->format('Y-m-d'), $fim->format('Y-m-d')],
            'anterior' => [$inicio->modify('-7 days')->format('Y-m-d'), $fim->modify('-7 days')->format('Y-m-d')],
            'chave' => $inicio->format('o-\WW'),
        ];
    }

    /** Tudo o que vai no e-mail. $comExternos = buscar dolar e noticias. */
    public static function dados(string $referencia = 'today', bool $comExternos = true): array
    {
        $semana = self::semana($referencia);
        $bases = [];

        foreach (['vendas', 'faturamento'] as $base) {
            $atual = Indicadores::totais($base, ['de' => $semana['atual'][0], 'ate' => $semana['atual'][1]]);
            $anterior = Indicadores::totais($base, ['de' => $semana['anterior'][0], 'ate' => $semana['anterior'][1]]);
            $bases[$base] = [
                'atual' => $atual,
                'anterior' => $anterior,
                'variacao' => Indicadores::variacao($atual['valor'] ?? '0', $anterior['valor'] ?? null),
            ];
        }

        // maiores quedas de volume por familia (mesma unidade), semana x semana anterior
        $comparativo = Indicadores::comparativo('vendas', [], $semana);
        $quedas = array_slice(array_values(array_filter($comparativo['familias'], static fn (array $l) => str_starts_with((string) $l['dif'], '-'))), 0, 5);

        return [
            'semana' => $semana,
            'vendas' => $bases['vendas'],
            'faturamento' => $bases['faturamento'],
            'quedas' => $quedas,
            'propostas' => self::propostas($semana),
            'dolar' => $comExternos ? self::dolar() : null,
            'noticias' => $comExternos ? self::noticias() : [],
        ];
    }

    /** Propostas criadas na semana e as que estao com validade em vigor. */
    private static function propostas(array $semana): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT COUNT(*) AS qtd, COALESCE(SUM(total), 0) AS total FROM propostas WHERE created_at >= ? AND created_at < ? + INTERVAL 1 DAY');
        $stmt->execute([$semana['atual'][0], $semana['atual'][1]]);
        $criadas = $stmt->fetch();
        $vigentes = $pdo->query('SELECT COUNT(*) AS qtd, COALESCE(SUM(total), 0) AS total FROM propostas WHERE validade IS NOT NULL AND validade >= CURDATE()')->fetch();

        return [
            'criadas' => ['qtd' => (int) $criadas['qtd'], 'total' => (string) $criadas['total']],
            'vigentes' => ['qtd' => (int) $vigentes['qtd'], 'total' => (string) $vigentes['total']],
        ];
    }

    /** Dolar comercial no momento do envio (AwesomeAPI). null se nao responder. */
    public static function dolar(): ?array
    {
        if (!function_exists('curl_init')) {
            return null;
        }

        $ch = curl_init(self::URL_DOLAR);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_USERAGENT => 'NeoCable Intelligence']);
        $corpo = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $json = is_string($corpo) && $status === 200 ? json_decode($corpo, true) : null;
        $d = $json['USDBRL'] ?? null;

        if (!is_array($d) || !is_numeric($d['bid'] ?? null)) {
            return null;
        }

        return [
            'valor' => (string) $d['bid'],
            'venda' => is_numeric($d['ask'] ?? null) ? (string) $d['ask'] : null,
            'variacao' => is_numeric($d['pctChange'] ?? null) ? (string) $d['pctChange'] : null,
            'hora' => isset($d['create_date']) ? (string) $d['create_date'] : null,
        ];
    }

    /** As 6 noticias mais recentes do cache do cabecalho. @return array<int, array> */
    private static function noticias(): array
    {
        try {
            $itens = Noticias::ultimas()['itens'];
        } catch (\Throwable) {
            return [];
        }

        usort($itens, static fn ($a, $b) => strcmp((string) ($b['data'] ?? ''), (string) ($a['data'] ?? '')));

        return array_slice($itens, 0, 6);
    }

    // --- envio ------------------------------------------------------------------

    /**
     * Envia para os destinatarios (ou so para $somente). Com $cron, nao manda
     * de novo a mesma semana nem envia se estiver desligado.
     * @return array{enviados:int, falhas:array<int,string>, motivo:?string}
     */
    public static function enviar(string $urlSistema = '', ?array $somente = null, bool $cron = false): array
    {
        $cfg = self::config();

        if ($cron && !$cfg['ativo']) {
            return ['enviados' => 0, 'falhas' => [], 'motivo' => 'Resumo semanal desligado.'];
        }

        if ($cron && $cfg['ultima'] === self::semana()['chave']) {
            return ['enviados' => 0, 'falhas' => [], 'motivo' => 'Resumo desta semana já enviado.'];
        }

        $para = $somente ?? self::destinatarios();

        if ($para === []) {
            return ['enviados' => 0, 'falhas' => [], 'motivo' => 'Nenhum destinatário com e-mail.'];
        }

        $dados = self::dados();
        $html = self::html($dados, $urlSistema);
        $assunto = 'Resumo semanal NeoCable · ' . self::rotuloSemana($dados['semana']['atual']);
        $enviados = 0;
        $falhas = [];

        foreach ($para as $d) {
            if (Mailer::enviar($d['email'], $d['nome'], $assunto, $html)) {
                $enviados++;
            } else {
                $falhas[] = $d['email'];
            }
        }

        if ($somente === null && $enviados > 0) {
            self::gravar(self::CHAVE_ULTIMA, $dados['semana']['chave'], null);
        }

        return ['enviados' => $enviados, 'falhas' => $falhas, 'motivo' => null];
    }

    public static function rotuloSemana(array $periodo): string
    {
        return date('d/m', strtotime($periodo[0])) . ' a ' . date('d/m/Y', strtotime($periodo[1]));
    }

    // --- e-mail (HTML com estilos inline, para os clientes de e-mail) -----------

    public static function html(array $d, string $urlSistema = ''): string
    {
        $e = static fn ($v): string => View::e((string) $v);
        $reais = static fn (?string $v): string => $v === null ? '—' : 'R$ ' . Formato::valor($v);
        $variacao = static function (?string $v): string {
            if ($v === null) {
                return '<span style="color:#64748B">sem base na semana anterior</span>';
            }

            $sobe = !str_starts_with($v, '-') && (float) $v != 0.0;
            $desce = str_starts_with($v, '-');
            $cor = $sobe ? '#059669' : ($desce ? '#DC2626' : '#64748B');

            return '<span style="color:' . $cor . ';font-weight:700">' . ($sobe ? '▲ +' : ($desce ? '▼ ' : '■ ')) . Formato::valor($v) . '%</span> <span style="color:#64748B">vs semana anterior</span>';
        };
        $semana = $d['semana'];

        $cartao = static function (string $titulo, array $b, string $docs) use ($reais, $variacao): string {
            return '<td width="50%" valign="top" style="padding:6px">'
                . '<div style="border:1px solid #E2E8F0;border-radius:14px;padding:16px 18px;background:#ffffff">'
                . '<div style="font-size:11px;letter-spacing:.08em;text-transform:uppercase;font-weight:700;color:#475569">' . $titulo . '</div>'
                . '<div style="font-size:22px;font-weight:800;color:#0F172A;margin:6px 0 4px">' . $reais($b['atual']['valor'] ?? null) . '</div>'
                . '<div style="font-size:12px">' . $variacao($b['variacao']) . '</div>'
                . '<div style="font-size:12px;color:#64748B;margin-top:6px">' . number_format((int) ($b['atual']['docs'] ?? 0), 0, ',', '.') . ' ' . $docs
                . ' · semana anterior ' . $reais($b['anterior']['valor'] ?? null) . '</div>'
                . '</div></td>';
        };

        $h = '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
            . '<body style="margin:0;padding:0;background:#EEF2F7;font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#0F172A">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EEF2F7"><tr><td align="center" style="padding:24px 12px">'
            . '<table role="presentation" width="640" cellpadding="0" cellspacing="0" style="max-width:640px;width:100%">'
            // cabecalho
            . '<tr><td style="border-radius:18px 18px 0 0;padding:26px 28px;background:#0B1424;background-image:linear-gradient(135deg,#0B1424 0%,#0F2A3A 60%,#0D4F57 100%)">'
            . '<div style="font-size:12px;letter-spacing:.16em;text-transform:uppercase;color:#2DD4BF;font-weight:700">NeoCable Intelligence</div>'
            . '<div style="font-size:24px;font-weight:800;color:#F8FAFC;margin-top:6px">Resumo semanal</div>'
            . '<div style="font-size:14px;color:#94A3B8;margin-top:4px">Semana de ' . $e(self::rotuloSemana($semana['atual'])) . ' · comparada com ' . $e(self::rotuloSemana($semana['anterior'])) . '</div>'
            . '<div style="height:4px;border-radius:4px;margin-top:16px;background:#14B8A6;background-image:linear-gradient(90deg,#F59E0B,#2DD4BF,#0EA5E9)"></div>'
            . '</td></tr>'
            . '<tr><td style="background:#F8FAFC;padding:18px 22px;border-radius:0 0 18px 18px">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
            . $cartao('Vendas (pedidos)', $d['vendas'], 'pedido(s)')
            . $cartao('Faturamento (notas)', $d['faturamento'], 'nota(s)')
            . '</tr></table>'
            . '<p style="font-size:11px;color:#64748B;margin:4px 6px 18px">Valores sem IPI, pelas mesmas regras de indicadores do painel.</p>';

        // maiores quedas
        $h .= '<h2 style="font-size:15px;margin:8px 6px 8px">Maiores quedas de volume por família</h2>';

        if ($d['quedas'] === []) {
            $h .= '<p style="font-size:13px;color:#64748B;margin:0 6px 16px">Nenhuma família com queda de volume em relação à semana anterior.</p>';
        } else {
            $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:13px;border-collapse:collapse;background:#fff;border:1px solid #E2E8F0;border-radius:12px;margin-bottom:16px">'
                . '<tr style="background:#F1F5F9;color:#475569;font-size:11px;text-transform:uppercase;letter-spacing:.05em"><th align="left" style="padding:8px 10px">Família</th><th align="right" style="padding:8px 10px">Semana</th><th align="right" style="padding:8px 10px">Anterior</th><th align="right" style="padding:8px 10px">Diferença</th></tr>';

            foreach ($d['quedas'] as $q) {
                $un = $q['unidade'] !== '' ? ' ' . $e($q['unidade']) : '';
                $h .= '<tr style="border-top:1px solid #E2E8F0"><td style="padding:8px 10px">' . $e($q['nome']) . '</td>'
                    . '<td align="right" style="padding:8px 10px;white-space:nowrap">' . Formato::valor($q['atual'] ?? '0', 3) . $un . '</td>'
                    . '<td align="right" style="padding:8px 10px;white-space:nowrap">' . Formato::valor($q['anterior'] ?? '0', 3) . $un . '</td>'
                    . '<td align="right" style="padding:8px 10px;color:#DC2626;font-weight:700"><span style="white-space:nowrap">' . Formato::valor($q['dif'], 3) . $un . '</span>'
                    . ($q['pct'] !== null ? '<br><span style="font-size:12px">' . Formato::valor($q['pct']) . '%</span>' : '') . '</td></tr>';
            }

            $h .= '</table>';
        }

        // propostas
        $p = $d['propostas'];
        $h .= '<h2 style="font-size:15px;margin:8px 6px 8px">Propostas</h2>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:13px;margin-bottom:16px"><tr>'
            . '<td width="50%" style="padding:0 6px"><div style="background:#fff;border:1px solid #E2E8F0;border-radius:12px;padding:12px 14px"><b style="font-size:18px">' . $p['criadas']['qtd'] . '</b> criada(s) na semana<br><span style="color:#64748B">total ' . $reais($p['criadas']['total']) . '</span></div></td>'
            . '<td width="50%" style="padding:0 6px"><div style="background:#fff;border:1px solid #E2E8F0;border-radius:12px;padding:12px 14px"><b style="font-size:18px">' . $p['vigentes']['qtd'] . '</b> com validade em vigor<br><span style="color:#64748B">total ' . $reais($p['vigentes']['total']) . '</span></div></td>'
            . '</tr></table>';

        // dolar
        if ($d['dolar'] !== null) {
            $dv = $d['dolar'];
            $var = $dv['variacao'] !== null ? ' <span style="color:' . (str_starts_with($dv['variacao'], '-') ? '#DC2626' : '#059669') . ';font-weight:700">' . (str_starts_with($dv['variacao'], '-') ? '▼ ' : '▲ +') . Formato::valor($dv['variacao']) . '%</span> no dia' : '';
            $h .= '<div style="margin:0 6px 16px;padding:12px 14px;border-radius:12px;background:#0B1424;color:#E2E8F0;font-size:13px">'
                . '<span style="font-size:11px;letter-spacing:.1em;color:#2DD4BF;font-weight:700">DÓLAR COMERCIAL</span>&nbsp; compra <b style="font-size:16px;color:#fff">R$ ' . Formato::valor($dv['valor'], 4) . '</b>'
                . ($dv['venda'] !== null ? ' · venda <b style="font-size:16px;color:#fff">R$ ' . Formato::valor($dv['venda'], 4) . '</b>' : '') . $var
                . ($dv['hora'] ? ' <span style="color:#94A3B8">· ' . $e(date('d/m H:i', strtotime($dv['hora']))) . '</span>' : '') . '</div>';
        }

        // noticias
        if ($d['noticias'] !== []) {
            $h .= '<h2 style="font-size:15px;margin:8px 6px 8px">Notícias do segmento</h2><div style="margin:0 6px 16px;background:#fff;border:1px solid #E2E8F0;border-radius:12px">';

            foreach ($d['noticias'] as $i => $n) {
                $h .= '<div style="padding:10px 14px;' . ($i > 0 ? 'border-top:1px solid #E2E8F0;' : '') . 'font-size:13px">'
                    . '<span style="font-size:10px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#0D9488">' . $e($n['rotulo'] ?? '') . '</span><br>'
                    . '<a href="' . $e($n['link']) . '" style="color:#0F172A;text-decoration:none;font-weight:600">' . $e($n['titulo']) . '</a>'
                    . (($n['fonte'] ?? '') !== '' ? ' <span style="color:#64748B">· ' . $e($n['fonte']) . '</span>' : '') . '</div>';
            }

            $h .= '</div>';
        }

        if ($urlSistema !== '') {
            $h .= '<div style="text-align:center;margin:8px 0 10px"><a href="' . $e($urlSistema) . '/comercial/dashboard" style="display:inline-block;padding:11px 22px;border-radius:12px;background:#0D9488;color:#fff;font-weight:700;text-decoration:none;font-size:14px">Abrir o dashboard</a></div>';
        }

        $h .= '<p style="font-size:11px;color:#94A3B8;text-align:center;margin:12px 0 0">Enviado automaticamente pelo NeoCable Intelligence. O gestor pode desligar ou mudar os destinatários em Administração › Resumo semanal.</p>'
            . '</td></tr></table></td></tr></table></body></html>';

        return $h;
    }
}
