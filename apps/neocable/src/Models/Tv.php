<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;
use Neo\Core\Formato;
use Neo\Core\MktArquivos;
use PDO;

/**
 * TVs da empresa: telas (cada TV tem um link secreto), slides com agenda
 * (periodo, dias da semana, horario e em quais telas) e a conexao de uma TV
 * nova por codigo de 6 numeros.
 */
final class Tv
{
    public const TIPOS = [
        'imagem' => ['Imagem', '🖼️'],
        'video' => ['Vídeo (MP4)', '🎬'],
        'texto' => ['Texto', '🅰️'],
        'youtube' => ['YouTube / Vimeo', '▶️'],
        'indicador' => ['Indicador de metas', '📈'],
    ];

    public const ESTILOS = ['energia' => 'Energia (gradiente)', 'escuro' => 'Escuro', 'claro' => 'Claro', 'destaque' => 'Cor sólida'];
    public const DIAS = [1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 7 => 'Dom'];
    public const DURACAO_MIN = 4;
    public const DURACAO_MAX = 600;
    public const ONLINE_SEGUNDOS = 150;

    // ---- Visual (fundo, texto, logo, transicao) ------------------------------

    public const FUNDOS = ['estilo' => 'Modelo pronto', 'cor' => 'Cor sólida', 'gradiente' => 'Degradê', 'imagem' => 'Imagem de fundo'];
    public const TEXTO_CORES = ['auto' => 'Automática', 'claro' => 'Branca', 'escuro' => 'Escura', 'cor' => 'Escolher'];
    public const TRANSICOES = ['suave' => 'Suave (esmaecer)', 'deslizar' => 'Deslizar para o lado', 'subir' => 'Subir', 'zoom' => 'Zoom', 'nenhuma' => 'Sem transição (corte)'];
    public const LOGO_POS = ['se' => 'Em cima, à esquerda', 'sd' => 'Em cima, à direita', 'ie' => 'Embaixo, à esquerda', 'id' => 'Embaixo, à direita'];
    public const TAMANHOS = ['p' => 'Pequeno', 'm' => 'Médio', 'g' => 'Grande'];
    public const LOGOS = ['nenhum' => 'Sem logo', 'empresa' => 'Logo da empresa', 'proprio' => 'Outra imagem'];
    public const BORDAS = ['desfocado' => 'A própria imagem desfocada', 'cor' => 'Cor'];
    public const AJUSTES = ['inteira' => 'Mostrar inteira', 'preencher' => 'Preencher a tela (pode cortar)'];
    public const VIDEO_FIM = ['proximo' => 'Passar para o próximo quando o vídeo acabar', 'repetir' => 'Repetir até acabar o tempo na tela'];
    public const LOGO_MIMES = ['image/png', 'image/jpeg', 'image/webp'];

    public const VISUAL_PADRAO = [
        'fundo' => 'estilo', 'cor2' => '#0B1424', 'fundo_img' => null, 'escurecer' => 35,
        'texto_cor' => 'auto', 'texto_hex' => '#FFFFFF', 'alinhar' => 'esquerda', 'letra' => 'm',
        'logo' => 'nenhum', 'logo_img' => null, 'logo_mime' => null, 'logo_pos' => 'se', 'logo_tam' => 'm',
        'transicao' => 'suave', 'transicao_seg' => 1.0,
        'video_fim' => 'proximo', 'bordas' => 'desfocado', 'bordas_cor' => '#000000', 'ajuste' => 'inteira',
    ];

    /** Visual dos avisos na TV (configuracoes.tv_aviso). */
    public const AVISO_PADRAO = ['logo' => 'nenhum', 'logo_pos' => 'se', 'logo_tam' => 'm', 'transicao' => 'suave', 'transicao_seg' => 1.0, 'duracao' => 15, 'autor' => true];

    // ---- Telas -----------------------------------------------------------------

    public static function telas(): array
    {
        $s = Database::connection()->query('SELECT t.*, (t.visto_em IS NOT NULL AND t.visto_em > NOW() - INTERVAL ' . self::ONLINE_SEGUNDOS . ' SECOND) AS online
            FROM tv_telas t ORDER BY t.nome, t.id');

        return array_map(static fn ($t) => ['id' => (int) $t['id'], 'online' => (bool) $t['online'], 'ativo' => (bool) $t['ativo'], 'mostrar_relogio' => (bool) $t['mostrar_relogio']] + $t, $s->fetchAll());
    }

    public static function tela(int $id): ?array
    {
        $s = Database::connection()->prepare('SELECT * FROM tv_telas WHERE id = ?');
        $s->execute([$id]);

        return $s->fetch() ?: null;
    }

    public static function telaPorToken(string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{32}$/', $token) !== 1) {
            return null;
        }

        $s = Database::connection()->prepare('SELECT * FROM tv_telas WHERE token = ? AND ativo = 1');
        $s->execute([$token]);

        return $s->fetch() ?: null;
    }

    /** @param array{nome:string, local:?string, orientacao:string, letreiro:?string, mostrar_relogio:bool, ativo:bool} $d */
    public static function criarTela(array $d, int $usuarioId): int
    {
        Database::connection()->prepare('INSERT INTO tv_telas (nome, local, token, orientacao, letreiro, mostrar_relogio, ativo, criado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$d['nome'], $d['local'], bin2hex(random_bytes(16)), $d['orientacao'], $d['letreiro'], (int) $d['mostrar_relogio'], (int) $d['ativo'], $usuarioId]);

        return (int) Database::connection()->lastInsertId();
    }

    public static function atualizarTela(int $id, array $d): void
    {
        Database::connection()->prepare('UPDATE tv_telas SET nome = ?, local = ?, orientacao = ?, letreiro = ?, mostrar_relogio = ?, ativo = ? WHERE id = ?')
            ->execute([$d['nome'], $d['local'], $d['orientacao'], $d['letreiro'], (int) $d['mostrar_relogio'], (int) $d['ativo'], $id]);
    }

    public static function excluirTela(int $id): void
    {
        Database::connection()->prepare('DELETE FROM tv_telas WHERE id = ?')->execute([$id]);
    }

    /** A TV recarrega a pagina na proxima consulta (~1 min). */
    public static function recarregar(int $id): void
    {
        Database::connection()->prepare('UPDATE tv_telas SET recarregar_em = NOW() WHERE id = ?')->execute([$id]);
    }

    /** Link novo: o antigo para de funcionar na hora. */
    public static function novoToken(int $id): void
    {
        Database::connection()->prepare('UPDATE tv_telas SET token = ? WHERE id = ?')->execute([bin2hex(random_bytes(16)), $id]);
    }

    public static function marcarVista(int $id): void
    {
        Database::connection()->prepare('UPDATE tv_telas SET visto_em = NOW() WHERE id = ?')->execute([$id]);
    }

    // ---- Slides ----------------------------------------------------------------

    public static function slides(): array
    {
        $linhas = Database::connection()->query('SELECT s.*, u.nome AS autor, m.titulo AS material_titulo FROM tv_slides s
            LEFT JOIN usuarios u ON u.id = s.criado_por LEFT JOIN mkt_materiais m ON m.id = s.material_id ORDER BY s.ordem, s.id')->fetchAll();
        $telas = self::telasDosSlides();

        return array_map(static fn ($s) => self::normalizar($s, $telas[(int) $s['id']] ?? []), $linhas);
    }

    public static function slide(int $id): ?array
    {
        $s = Database::connection()->prepare('SELECT s.*, u.nome AS autor, m.titulo AS material_titulo FROM tv_slides s
            LEFT JOIN usuarios u ON u.id = s.criado_por LEFT JOIN mkt_materiais m ON m.id = s.material_id WHERE s.id = ?');
        $s->execute([$id]);
        $r = $s->fetch();

        return $r ? self::normalizar($r, self::telasDosSlides($id)[$id] ?? []) : null;
    }

    /** @return array<int, array<int, int>> slide => telas */
    private static function telasDosSlides(?int $slideId = null): array
    {
        $s = Database::connection()->prepare('SELECT slide_id, tela_id FROM tv_slide_telas' . ($slideId === null ? '' : ' WHERE slide_id = ?'));
        $s->execute($slideId === null ? [] : [$slideId]);
        $saida = [];

        foreach ($s->fetchAll() as $r) {
            $saida[(int) $r['slide_id']][] = (int) $r['tela_id'];
        }

        return $saida;
    }

    private static function normalizar(array $s, array $telas): array
    {
        foreach (['id', 'duracao', 'ordem'] as $c) {
            $s[$c] = (int) $s[$c];
        }

        $s['material_id'] = $s['material_id'] === null ? null : (int) $s['material_id'];
        $s['criado_por'] = $s['criado_por'] === null ? null : (int) $s['criado_por'];
        $s['tamanho'] = $s['tamanho'] === null ? null : (int) $s['tamanho'];
        $s['ativo'] = (bool) $s['ativo'];
        $s['todas_telas'] = (bool) $s['todas_telas'];
        $s['telas'] = $telas;
        $s['dias_lista'] = self::dias($s['dias']);
        $s['config_dados'] = self::config($s['config']);
        $s['visual_dados'] = self::visual($s['visual'] ?? null);

        return $s;
    }

    /** "1,2,3" => [1,2,3]; vazio = todos os dias. @return array<int, int> */
    public static function dias(?string $dias): array
    {
        if ($dias === null || trim($dias) === '') {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', explode(',', $dias)), static fn ($d) => $d >= 1 && $d <= 7)));
    }

    public static function config(?string $json): array
    {
        $c = $json === null ? null : json_decode($json, true);

        return is_array($c) ? $c : [];
    }

    /**
     * @param array<string, mixed> $d colunas de tv_slides (sem id/ordem)
     * @param array<int, int> $telas
     */
    public static function criarSlide(array $d, array $telas, int $usuarioId): int
    {
        return Database::transacao(static function (PDO $pdo) use ($d, $telas, $usuarioId): int {
            $ordem = (int) $pdo->query('SELECT COALESCE(MAX(ordem), 0) + 1 FROM tv_slides')->fetchColumn();
            $cols = array_keys($d);
            $pdo->prepare('INSERT INTO tv_slides (' . implode(', ', $cols) . ', ordem, criado_por) VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ', ?, ?)')
                ->execute([...array_values($d), $ordem, $usuarioId]);
            $id = (int) $pdo->lastInsertId();
            self::gravarTelas($pdo, $id, $telas);

            return $id;
        });
    }

    public static function atualizarSlide(int $id, array $d, array $telas): void
    {
        Database::transacao(static function (PDO $pdo) use ($id, $d, $telas): void {
            $sets = implode(', ', array_map(static fn ($c) => $c . ' = ?', array_keys($d)));
            $pdo->prepare('UPDATE tv_slides SET ' . $sets . ' WHERE id = ?')->execute([...array_values($d), $id]);
            $pdo->prepare('DELETE FROM tv_slide_telas WHERE slide_id = ?')->execute([$id]);
            self::gravarTelas($pdo, $id, $telas);
        });
    }

    private static function gravarTelas(PDO $pdo, int $slideId, array $telas): void
    {
        $s = $pdo->prepare('INSERT IGNORE INTO tv_slide_telas (slide_id, tela_id) SELECT ?, id FROM tv_telas WHERE id = ?');

        foreach (array_unique(array_map('intval', $telas)) as $t) {
            $s->execute([$slideId, $t]);
        }
    }

    public static function excluirSlide(int $id): void
    {
        $s = self::slide($id);

        if ($s === null) {
            return;
        }

        Database::connection()->prepare('DELETE FROM tv_slides WHERE id = ?')->execute([$id]);
        MktArquivos::apagar($s['arquivo'], ...self::arquivosVisual($s['visual_dados']));
    }

    public static function alternar(int $id): void
    {
        Database::connection()->prepare('UPDATE tv_slides SET ativo = 1 - ativo WHERE id = ?')->execute([$id]);
    }

    /** @param array<int, int> $ids na ordem nova */
    public static function ordenar(array $ids): void
    {
        $s = Database::connection()->prepare('UPDATE tv_slides SET ordem = ? WHERE id = ?');

        foreach (array_values(array_unique(array_map('intval', $ids))) as $i => $id) {
            $s->execute([$i + 1, $id]);
        }
    }

    // ---- Visual -----------------------------------------------------------------

    /**
     * Visual normalizado: so valores conhecidos, cores #RRGGBB, numeros no intervalo.
     * Aceita o JSON gravado, um array (formulario ja lido) ou nada (padrao).
     */
    public static function visual(array|string|null $v): array
    {
        if (is_string($v)) {
            $v = json_decode($v, true);
        }

        $v = is_array($v) ? $v : [];
        $p = self::VISUAL_PADRAO;
        $opcao = static fn (string $k, array $lista) => is_string($v[$k] ?? null) && isset($lista[$v[$k]]) ? $v[$k] : $p[$k];
        $hex = static fn (string $k) => is_string($v[$k] ?? null) && preg_match('/^#[0-9A-Fa-f]{6}$/', $v[$k]) ? strtoupper($v[$k]) : $p[$k];
        $arq = static fn (string $k) => is_string($v[$k] ?? null) && MktArquivos::valido($v[$k]) ? $v[$k] : null;

        $saida = [
            'fundo' => $opcao('fundo', self::FUNDOS),
            'cor2' => $hex('cor2'),
            'fundo_img' => $arq('fundo_img'),
            'escurecer' => max(0, min(80, (int) ($v['escurecer'] ?? $p['escurecer']))),
            'texto_cor' => $opcao('texto_cor', self::TEXTO_CORES),
            'texto_hex' => $hex('texto_hex'),
            'alinhar' => ($v['alinhar'] ?? '') === 'centro' ? 'centro' : 'esquerda',
            'letra' => $opcao('letra', self::TAMANHOS),
            'logo' => $opcao('logo', self::LOGOS),
            'logo_img' => $arq('logo_img'),
            'logo_mime' => in_array($v['logo_mime'] ?? null, self::LOGO_MIMES, true) ? $v['logo_mime'] : null,
            'logo_pos' => $opcao('logo_pos', self::LOGO_POS),
            'logo_tam' => $opcao('logo_tam', self::TAMANHOS),
            'transicao' => $opcao('transicao', self::TRANSICOES),
            'transicao_seg' => round(max(0.3, min(3.0, (float) ($v['transicao_seg'] ?? $p['transicao_seg']))), 1),
            'video_fim' => $opcao('video_fim', self::VIDEO_FIM),
            'bordas' => $opcao('bordas', self::BORDAS),
            'bordas_cor' => $hex('bordas_cor'),
            'ajuste' => $opcao('ajuste', self::AJUSTES),
        ];

        // arquivo so vale com a opcao que o usa
        if ($saida['fundo'] !== 'imagem' || $saida['fundo_img'] === null) {
            $saida['fundo_img'] = null;
            $saida['fundo'] = $saida['fundo'] === 'imagem' ? 'estilo' : $saida['fundo'];
        }

        if ($saida['logo'] !== 'proprio' || $saida['logo_img'] === null || $saida['logo_mime'] === null) {
            $saida['logo_img'] = $saida['logo_mime'] = null;
            $saida['logo'] = $saida['logo'] === 'proprio' ? 'nenhum' : $saida['logo'];
        }

        return $saida;
    }

    /** @return array<int, string> arquivos guardados no disco pelo visual */
    public static function arquivosVisual(array $v): array
    {
        return array_values(array_filter([$v['fundo_img'] ?? null, $v['logo_img'] ?? null]));
    }

    /** Visual que vai para a TV (sem nome de arquivo; com os enderecos das imagens). */
    public static function visualPublico(array $v, ?string $urlFundo, ?string $urlLogo, string $urlLogoEmpresa): array
    {
        $p = $v;
        unset($p['fundo_img'], $p['logo_img'], $p['logo_mime']);
        $p['fundo_url'] = $v['fundo_img'] !== null ? $urlFundo : null;
        $p['logo_url'] = match ($v['logo']) {
            'empresa' => $urlLogoEmpresa,
            'proprio' => $urlLogo,
            default => null,
        };

        return $p;
    }

    // ---- Identidade das TVs (logo da empresa e visual dos avisos) ------------

    public static function identidade(): array
    {
        $c = [];

        foreach (Database::connection()->query("SELECT chave, valor FROM configuracoes WHERE chave IN ('tv_logo', 'tv_logo_mime', 'tv_aviso')") as $r) {
            $c[$r['chave']] = (string) $r['valor'];
        }

        $logo = isset($c['tv_logo']) && MktArquivos::valido($c['tv_logo']) && in_array($c['tv_logo_mime'] ?? '', self::LOGO_MIMES, true) ? $c['tv_logo'] : null;

        return [
            'logo' => $logo,
            'logo_mime' => $logo !== null ? $c['tv_logo_mime'] : null,
            'aviso' => self::avisoVisual(isset($c['tv_aviso']) ? json_decode($c['tv_aviso'], true) : null),
        ];
    }

    public static function avisoVisual(mixed $a): array
    {
        $a = is_array($a) ? $a : [];
        $p = self::AVISO_PADRAO;

        return [
            'logo' => in_array($a['logo'] ?? null, ['nenhum', 'empresa'], true) ? $a['logo'] : $p['logo'],
            'logo_pos' => is_string($a['logo_pos'] ?? null) && isset(self::LOGO_POS[$a['logo_pos']]) ? $a['logo_pos'] : $p['logo_pos'],
            'logo_tam' => is_string($a['logo_tam'] ?? null) && isset(self::TAMANHOS[$a['logo_tam']]) ? $a['logo_tam'] : $p['logo_tam'],
            'transicao' => is_string($a['transicao'] ?? null) && isset(self::TRANSICOES[$a['transicao']]) ? $a['transicao'] : $p['transicao'],
            'transicao_seg' => round(max(0.3, min(3.0, (float) ($a['transicao_seg'] ?? $p['transicao_seg']))), 1),
            'duracao' => max(self::DURACAO_MIN, min(120, (int) ($a['duracao'] ?? $p['duracao']))),
            'autor' => array_key_exists('autor', $a) ? (bool) $a['autor'] : $p['autor'],
        ];
    }

    /**
     * Grava a identidade. $logo: arquivo novo ja salvo [arquivo, mime], false = remover, null = manter.
     * @return ?string logo antigo para apagar do disco
     */
    public static function salvarIdentidade(array $aviso, array|false|null $logo, int $usuarioId): ?string
    {
        $atual = self::identidade();
        $grava = Database::connection()->prepare('INSERT INTO configuracoes (chave, valor, atualizado_por) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE valor = VALUES(valor), atualizado_por = VALUES(atualizado_por)');
        $grava->execute(['tv_aviso', (string) json_encode(self::avisoVisual($aviso)), $usuarioId]);

        if ($logo === null) {
            return null;
        }

        if ($logo === false) {
            Database::connection()->exec("DELETE FROM configuracoes WHERE chave IN ('tv_logo', 'tv_logo_mime')");
        } else {
            $grava->execute(['tv_logo', $logo['arquivo'], $usuarioId]);
            $grava->execute(['tv_logo_mime', $logo['mime'], $usuarioId]);
        }

        return $atual['logo'];
    }

    // ---- O que passa agora -----------------------------------------------------

    /** O slide esta valendo neste momento (periodo, dia da semana e horario)? */
    public static function noAr(array $s, \DateTimeImmutable $agora): bool
    {
        if (!$s['ativo']) {
            return false;
        }

        $momento = $agora->format('Y-m-d H:i:s');

        if (($s['inicio'] !== null && $s['inicio'] > $momento) || ($s['fim'] !== null && $s['fim'] <= $momento)) {
            return false;
        }

        $dias = $s['dias_lista'] ?? self::dias($s['dias']);

        if ($dias !== [] && !in_array((int) $agora->format('N'), $dias, true)) {
            return false;
        }

        if ($s['hora_ini'] !== null && $s['hora_fim'] !== null) {
            $h = $agora->format('H:i:s');
            $ini = (string) $s['hora_ini'];
            $fim = (string) $s['hora_fim'];

            // 22:00-06:00 atravessa a meia-noite
            return $ini <= $fim ? ($h >= $ini && $h < $fim) : ($h >= $ini || $h < $fim);
        }

        return true;
    }

    public static function vaiNaTela(array $s, int $telaId): bool
    {
        return $s['todas_telas'] || in_array($telaId, $s['telas'], true);
    }

    /** Slides que a tela deve passar agora, na ordem. */
    public static function playlist(int $telaId, ?\DateTimeImmutable $agora = null): array
    {
        $agora ??= new \DateTimeImmutable();

        return array_values(array_filter(self::slides(), static fn ($s) => self::vaiNaTela($s, $telaId) && self::noAr($s, $agora)));
    }

    /**
     * Numeros do slide de indicador, calculados agora (Meta::acompanhamento).
     * Quem criou precisa continuar podendo ver metas e a base; se nao puder, o slide nao passa.
     */
    public static function indicador(array $s, ?string $competencia = null): ?array
    {
        $c = $s['config_dados'];
        $base = (string) ($c['base'] ?? '');
        $tipo = (string) ($c['tipo'] ?? '');
        $periodo = ($c['periodo'] ?? 'mes') === 'ano' ? 'ano' : 'mes';
        $limite = max(1, min(8, (int) ($c['limite'] ?? 5)));

        if (!isset(Indicadores::BASES[$base], Meta::TIPOS[$tipo]) || $s['criado_por'] === null) {
            return null;
        }

        $autor = Usuario::find($s['criado_por']);

        if ($autor === null || !$autor->ativo || !self::podeIndicador($autor, $base)) {
            return null;
        }

        $competencia ??= date('Y-m');
        $a = Meta::acompanhamento($base, $tipo, $competencia, $periodo === 'ano');
        $t = $a['total'];
        $linhas = array_slice($a['linhas'], 0, $limite);

        return [
            'rotulo' => Indicadores::BASES[$base] . ' · ' . Meta::TIPOS[$tipo] . ' · ' . ($periodo === 'ano' ? 'acumulado de ' . substr($competencia, 0, 4) : self::mesTexto($competencia)),
            'tem_meta' => $a['linhas'] !== [],
            'meta' => 'R$ ' . Formato::valor($t['meta']),
            'realizado' => 'R$ ' . Formato::valor($t['realizado']),
            'pct' => $t['pct'] === null ? null : Formato::valor($t['pct']) . '%',
            'pct_num' => $t['pct'] === null ? 0 : min(100, (float) $t['pct']),
            'falta' => 'R$ ' . Formato::valor($t['falta']),
            'batida' => $t['batida'],
            'linhas' => array_map(static fn ($l) => [
                'nome' => $l['nome'],
                'pct' => $l['pct'] === null ? '—' : Formato::valor($l['pct']) . '%',
                'pct_num' => $l['pct'] === null ? 0 : min(100, (float) $l['pct']),
                'realizado' => 'R$ ' . Formato::valor($l['realizado']),
                'batida' => $l['batida'],
            ], $linhas),
        ];
    }

    public static function podeIndicador(Usuario $u, string $base): bool
    {
        return $u->pode('comercial.metas') && Apresentacao::podeBase($u, $base);
    }

    private static function mesTexto(string $competencia): string
    {
        $meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        [$a, $m] = explode('-', $competencia);

        return $meses[(int) $m - 1] . ' de ' . $a;
    }

    /** Materiais da biblioteca que podem ir para a TV (publicados, com imagem, MP4 ou video do YouTube/Vimeo). */
    public static function materiais(): array
    {
        return Database::connection()->query("SELECT id, titulo, tipo, mime, previa, link_externo, arquivo FROM mkt_materiais
            WHERE situacao = 'publicado' AND (validade IS NULL OR validade >= CURDATE())
            AND (previa IS NOT NULL OR mime = 'video/mp4' OR mime LIKE 'image/%' OR link_externo LIKE '%youtu%' OR link_externo LIKE '%vimeo.com%')
            ORDER BY publicado_em DESC, id DESC LIMIT 200")->fetchAll();
    }

    // ---- Conectar TV por codigo ------------------------------------------------

    /** A TV pede um codigo: 6 numeros validos por 15 minutos. @return array{codigo:string, segredo:string} */
    public static function iniciarPareamento(): array
    {
        $pdo = Database::connection();
        $pdo->exec('DELETE FROM tv_pareamentos WHERE expira_em < NOW() - INTERVAL 1 HOUR');

        for ($i = 0; $i < 20; $i++) {
            $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $s = $pdo->prepare('SELECT 1 FROM tv_pareamentos WHERE codigo = ? AND expira_em > NOW()');
            $s->execute([$codigo]);

            if (!$s->fetchColumn()) {
                break;
            }
        }

        $segredo = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO tv_pareamentos (codigo, segredo, expira_em) VALUES (?, ?, NOW() + INTERVAL 15 MINUTE)')->execute([$codigo, $segredo]);

        return ['codigo' => $codigo, 'segredo' => $segredo];
    }

    /** @return array{situacao:string, token?:string} aguardando | conectada | expirado */
    public static function situacaoPareamento(string $segredo): array
    {
        if (preg_match('/^[a-f0-9]{64}$/', $segredo) !== 1) {
            return ['situacao' => 'expirado'];
        }

        $s = Database::connection()->prepare('SELECT p.tela_id, p.expira_em > NOW() AS valido, t.token FROM tv_pareamentos p LEFT JOIN tv_telas t ON t.id = p.tela_id AND t.ativo = 1 WHERE p.segredo = ?');
        $s->execute([$segredo]);
        $r = $s->fetch();

        if (!$r) {
            return ['situacao' => 'expirado'];
        }

        if ($r['token'] !== null) {
            // usado uma vez: depois de entregar o link, o pareamento acaba
            Database::connection()->prepare('DELETE FROM tv_pareamentos WHERE segredo = ?')->execute([$segredo]);

            return ['situacao' => 'conectada', 'token' => (string) $r['token']];
        }

        return ['situacao' => (int) $r['valido'] === 1 ? 'aguardando' : 'expirado'];
    }

    /** O marketing digita o codigo que aparece na TV. */
    public static function conectar(string $codigo, int $telaId): bool
    {
        if (preg_match('/^\d{6}$/', $codigo) !== 1) {
            return false;
        }

        $s = Database::connection()->prepare('UPDATE tv_pareamentos SET tela_id = ? WHERE codigo = ? AND tela_id IS NULL AND expira_em > NOW() ORDER BY id DESC LIMIT 1');
        $s->execute([$telaId, $codigo]);

        return $s->rowCount() === 1;
    }

    public static function tempoTexto(int $segundos): string
    {
        return $segundos >= 60 ? intdiv($segundos, 60) . ' min' . ($segundos % 60 ? ' ' . ($segundos % 60) . ' s' : '') : $segundos . ' s';
    }
}
