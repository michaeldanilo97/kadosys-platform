<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/** Numeros do marketing no periodo: uso dos materiais, envios e aberturas pelos clientes. */
final class MktDesempenho
{
    public const EVENTOS = ['visualizou' => 'Visualizações', 'baixou' => 'Downloads (equipe)', 'compartilhou' => 'Links enviados', 'cliente_abriu' => 'Aberturas por clientes', 'cliente_baixou' => 'Downloads por clientes'];

    /** @return array<string, int> tipo de evento => quantidade */
    public static function totais(string $de, string $ate): array
    {
        $s = Database::connection()->prepare('SELECT tipo, COUNT(*) AS n FROM mkt_eventos WHERE created_at BETWEEN ? AND ? GROUP BY tipo');
        $s->execute([$de . ' 00:00:00', $ate . ' 23:59:59']);
        $saida = array_fill_keys(array_keys(self::EVENTOS), 0);

        foreach ($s->fetchAll() as $r) {
            $saida[$r['tipo']] = (int) $r['n'];
        }

        return $saida;
    }

    /** Links criados no periodo e quantos foram abertos (taxa de abertura exata). */
    public static function links(string $de, string $ate): array
    {
        $s = Database::connection()->prepare('SELECT COUNT(*) AS enviados, COALESCE(SUM(aberturas > 0), 0) AS abertos FROM mkt_links WHERE created_at BETWEEN ? AND ?');
        $s->execute([$de . ' 00:00:00', $ate . ' 23:59:59']);
        $r = $s->fetch();
        $enviados = (int) $r['enviados'];
        $abertos = (int) $r['abertos'];

        return ['enviados' => $enviados, 'abertos' => $abertos, 'taxa' => $enviados === 0 ? null : number_format(round($abertos * 100 / $enviados, 1), 1, ',', '.')];
    }

    public static function materiais(string $de, string $ate, int $limite = 15): array
    {
        $s = Database::connection()->prepare("SELECT m.id, m.titulo, m.tipo, m.situacao,
                SUM(e.tipo = 'visualizou') AS visualizou, SUM(e.tipo = 'baixou') AS baixou, SUM(e.tipo = 'compartilhou') AS compartilhou,
                SUM(e.tipo = 'cliente_abriu') AS cliente_abriu, SUM(e.tipo = 'cliente_baixou') AS cliente_baixou, COUNT(*) AS total
            FROM mkt_eventos e JOIN mkt_materiais m ON m.id = e.material_id WHERE e.created_at BETWEEN ? AND ?
            GROUP BY m.id ORDER BY total DESC, m.titulo LIMIT " . max(1, $limite));
        $s->execute([$de . ' 00:00:00', $ate . ' 23:59:59']);

        return $s->fetchAll();
    }

    /** Quem mais usa: envios e aberturas por vendedor. */
    public static function equipe(string $de, string $ate): array
    {
        $s = Database::connection()->prepare("SELECT u.id, u.nome, u.foto_arquivo, u.setor,
                SUM(e.tipo = 'compartilhou') AS enviados, SUM(e.tipo IN ('visualizou', 'baixou')) AS usos,
                (SELECT COUNT(*) FROM mkt_eventos x JOIN mkt_links l ON l.id = x.link_id WHERE l.usuario_id = u.id AND x.tipo = 'cliente_abriu' AND x.created_at BETWEEN ? AND ?) AS aberturas
            FROM mkt_eventos e JOIN usuarios u ON u.id = e.usuario_id WHERE e.created_at BETWEEN ? AND ?
            GROUP BY u.id ORDER BY enviados DESC, aberturas DESC, usos DESC LIMIT 20");
        $p = [$de . ' 00:00:00', $ate . ' 23:59:59'];
        $s->execute([...$p, ...$p]);

        return $s->fetchAll();
    }

    /** Eventos por dia (grafico de barras). @return array<string, array<string,int>> dia => [tipo => n] */
    public static function porDia(string $de, string $ate): array
    {
        $s = Database::connection()->prepare('SELECT DATE(created_at) AS dia, tipo, COUNT(*) AS n FROM mkt_eventos WHERE created_at BETWEEN ? AND ? GROUP BY dia, tipo');
        $s->execute([$de . ' 00:00:00', $ate . ' 23:59:59']);
        $saida = [];

        for ($d = strtotime($de); $d <= strtotime($ate); $d += 86400) {
            $saida[date('Y-m-d', $d)] = ['uso' => 0, 'clientes' => 0];
        }

        foreach ($s->fetchAll() as $r) {
            $chave = in_array($r['tipo'], ['cliente_abriu', 'cliente_baixou'], true) ? 'clientes' : 'uso';
            $saida[$r['dia']][$chave] = ($saida[$r['dia']][$chave] ?? 0) + (int) $r['n'];
        }

        return $saida;
    }

    /** Biblioteca: publicados, rascunhos, vencendo em 15 dias e vencidos. */
    public static function biblioteca(): array
    {
        $r = Database::connection()->query("SELECT SUM(situacao = 'publicado' AND (validade IS NULL OR validade >= CURDATE())) AS publicados,
                SUM(situacao = 'rascunho') AS rascunhos,
                SUM(situacao = 'publicado' AND validade BETWEEN CURDATE() AND CURDATE() + INTERVAL 15 DAY) AS vencendo,
                SUM(situacao = 'publicado' AND validade < CURDATE()) AS vencidos
            FROM mkt_materiais")->fetch();

        return array_map('intval', $r ?: []);
    }
}
