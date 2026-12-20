<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;
use Neo\Core\Formato;

/**
 * Mencoes (@pessoa) e referencias ao sistema (#cliente, #proposta, #tarefa,
 * #produto, #grupo) dentro das mensagens do bate-papo.
 *
 * Na mensagem fica so o codigo: @{u:5}, #{cliente:12}. Quem LE a mensagem
 * ve o cartao montado com as permissoes DELE: sem permissao, aparece so
 * "Cliente (sem acesso)", sem nenhum dado.
 */
final class ChatReferencias
{
    public const TIPOS = ['cliente' => 'Cliente', 'proposta' => 'Proposta', 'tarefa' => 'Tarefa', 'produto' => 'Produto', 'grupo' => 'Grupo econômico', 'material' => 'Material de marketing'];
    public const REGEX = '/@\{u:(\d+)\}|#\{(cliente|proposta|tarefa|produto|grupo|material):(\d+)\}/';

    /** @return array<int, int> ids mencionados */
    public static function mencionados(string $texto): array
    {
        preg_match_all('/@\{u:(\d+)\}/', $texto, $m);

        return array_values(array_unique(array_map('intval', $m[1])));
    }

    /** Pode ver o cartao desse tipo? */
    private static function pode(Usuario $u, string $tipo): bool
    {
        return match ($tipo) {
            'cliente' => $u->pode('comercial.clientes.ver'),
            'proposta' => $u->pode('comercial.propostas'),
            'produto' => $u->pode('comercial.produtos.ver'),
            'grupo' => $u->pode('comercial.grupos.ver'),
            'material' => $u->pode('marketing.vitrine') || $u->pode('marketing.gerenciar'),
            default => true, // tarefa: checada linha a linha
        };
    }

    /**
     * Quebra cada texto em partes (texto, mencao, referencia), resolvendo
     * tudo de uma vez para o leitor.
     * @param array<int, string> $textos
     * @return array<int, array<int, array>> mesmas chaves de $textos
     */
    public static function partes(array $textos, Usuario $leitor, string $base): array
    {
        $ids = ['u' => []] + array_fill_keys(array_keys(self::TIPOS), []);

        foreach ($textos as $texto) {
            preg_match_all(self::REGEX, $texto, $m, PREG_SET_ORDER);

            foreach ($m as $x) {
                if ($x[1] !== '') {
                    $ids['u'][(int) $x[1]] = true;
                } else {
                    $ids[$x[2]][(int) $x[3]] = true;
                }
            }
        }

        $cartoes = self::resolver(array_map('array_keys', $ids), $leitor, $base);
        $saida = [];

        foreach ($textos as $k => $texto) {
            $partes = [];
            $pos = 0;
            preg_match_all(self::REGEX, $texto, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach ($m as $x) {
                if ($x[0][1] > $pos) {
                    $partes[] = ['t' => 'texto', 'v' => substr($texto, $pos, $x[0][1] - $pos)];
                }

                if ($x[1][0] !== '') {
                    $id = (int) $x[1][0];
                    $partes[] = ['t' => 'mencao', 'nome' => $cartoes['u'][$id] ?? 'alguém', 'eu' => $id === $leitor->id];
                } else {
                    $tipo = $x[2][0];
                    $partes[] = ['t' => 'ref', 'tipo' => $tipo] + ($cartoes[$tipo][(int) $x[3][0]] ?? ['bloqueado' => true, 'titulo' => self::TIPOS[$tipo] . ' (sem acesso ou excluído)']);
                }

                $pos = $x[0][1] + strlen($x[0][0]);
            }

            if ($pos < strlen($texto)) {
                $partes[] = ['t' => 'texto', 'v' => substr($texto, $pos)];
            }

            $saida[$k] = $partes;
        }

        return $saida;
    }

    /** @param array<string, array<int, int>> $ids */
    private static function resolver(array $ids, Usuario $leitor, string $base): array
    {
        $pdo = Database::connection();
        $em = static fn (array $lista) => implode(',', array_map('intval', $lista ?: [0]));
        $r = ['u' => [], 'cliente' => [], 'proposta' => [], 'tarefa' => [], 'produto' => [], 'grupo' => [], 'material' => []];

        if ($ids['u'] !== []) {
            foreach ($pdo->query('SELECT id, nome FROM usuarios WHERE id IN (' . $em($ids['u']) . ')')->fetchAll() as $x) {
                $r['u'][(int) $x['id']] = (string) $x['nome'];
            }
        }

        if ($ids['cliente'] !== [] && self::pode($leitor, 'cliente')) {
            foreach ($pdo->query('SELECT c.id, c.codigo_uno, c.razao_social, c.cidade, c.uf, g.nome AS grupo FROM clientes c LEFT JOIN grupos_economicos g ON g.id = c.grupo_economico_id WHERE c.id IN (' . $em($ids['cliente']) . ')')->fetchAll() as $x) {
                $r['cliente'][(int) $x['id']] = ['titulo' => $x['codigo_uno'] . ' · ' . $x['razao_social'], 'sub' => implode(' · ', array_filter([trim(($x['cidade'] ?? '') . ($x['uf'] ? '/' . $x['uf'] : ''), '/'), $x['grupo']])), 'url' => $base . '/comercial/clientes/' . $x['id']];
            }
        }

        if ($ids['proposta'] !== [] && self::pode($leitor, 'proposta')) {
            foreach ($pdo->query('SELECT id, cliente_nome, total, usuario_id, created_at FROM propostas WHERE id IN (' . $em($ids['proposta']) . ')')->fetchAll() as $x) {
                if (Proposta::podeAcessar($x, $leitor)) {
                    $r['proposta'][(int) $x['id']] = ['titulo' => 'Proposta nº ' . Proposta::numero((int) $x['id']), 'sub' => $x['cliente_nome'] . ' · R$ ' . Formato::valor((string) $x['total']) . ' · ' . date('d/m/Y', (int) strtotime($x['created_at'])), 'url' => $base . '/comercial/propostas/' . $x['id']];
                }
            }
        }

        if ($ids['tarefa'] !== []) {
            foreach ($pdo->query('SELECT t.id, t.titulo, t.situacao, t.prazo, t.criado_por, t.responsavel_id, u.nome AS resp FROM tarefas t LEFT JOIN usuarios u ON u.id = t.responsavel_id WHERE t.id IN (' . $em($ids['tarefa']) . ')')->fetchAll() as $x) {
                if (Tarefa::podeVer($x, $leitor)) {
                    $r['tarefa'][(int) $x['id']] = ['titulo' => $x['titulo'], 'sub' => Tarefa::SITUACOES[$x['situacao']] . ' · ' . ($x['resp'] ?? 'sem responsável') . ($x['prazo'] ? ' · até ' . date('d/m H:i', (int) strtotime($x['prazo'])) : ''), 'url' => $base . '/equipe/tarefas/' . $x['id'], 'situacao' => $x['situacao']];
                }
            }
        }

        if ($ids['produto'] !== [] && self::pode($leitor, 'produto')) {
            foreach ($pdo->query("SELECT p.id, p.codigo_uno, COALESCE(p.descricao_comercial, p.descricao_tecnica, '') AS descricao, p.unidade, COALESCE(f.nome_exibicao, TRIM(CONCAT(f.subgrupo_02, ' ', f.secao))) AS familia FROM produtos p LEFT JOIN familias f ON f.id = p.familia_id WHERE p.id IN (" . $em($ids['produto']) . ')')->fetchAll() as $x) {
                $r['produto'][(int) $x['id']] = ['titulo' => $x['codigo_uno'] . ($x['descricao'] !== '' ? ' · ' . mb_strimwidth($x['descricao'], 0, 70, '…') : ''), 'sub' => implode(' · ', array_filter([$x['unidade'], $x['familia']])), 'url' => $base . '/comercial/produtos/' . $x['id']];
            }
        }

        if ($ids['grupo'] !== [] && self::pode($leitor, 'grupo')) {
            foreach ($pdo->query('SELECT g.id, g.nome, (SELECT COUNT(*) FROM clientes c WHERE c.grupo_economico_id = g.id) AS clientes FROM grupos_economicos g WHERE g.id IN (' . $em($ids['grupo']) . ')')->fetchAll() as $x) {
                $r['grupo'][(int) $x['id']] = ['titulo' => $x['nome'], 'sub' => $x['clientes'] . ' cliente(s)', 'url' => $base . '/comercial/grupos/' . $x['id']];
            }
        }

        if ($ids['material'] !== [] && self::pode($leitor, 'material')) {
            foreach ($pdo->query('SELECT m.*, (m.validade IS NOT NULL AND m.validade < CURDATE()) AS vencido FROM mkt_materiais m WHERE m.id IN (' . $em($ids['material']) . ')')->fetchAll() as $x) {
                $x['vencido'] = (bool) $x['vencido'];

                if (MktMaterial::podeVer($x, $leitor)) {
                    $r['material'][(int) $x['id']] = ['titulo' => (string) $x['titulo'], 'sub' => (MktMaterial::TIPOS[$x['tipo']][0] ?? 'Material') . ' · v' . (int) $x['versao'], 'url' => $base . '/comercial/vitrine/' . $x['id']];
                }
            }
        }

        return $r;
    }

    /**
     * Busca para o "#" do campo de mensagem: so o que o usuario pode ver.
     * @return array<int, array{token:string, tipo:string, rotulo:string, sub:string}>
     */
    public static function buscar(string $q, Usuario $u): array
    {
        $q = trim($q);
        $pdo = Database::connection();
        $like = '%' . $q . '%';
        $saida = [];
        $add = static function (string $tipo, int $id, string $rotulo, string $sub) use (&$saida): void {
            $saida[] = ['token' => '#{' . $tipo . ':' . $id . '}', 'tipo' => $tipo, 'tipo_rotulo' => self::TIPOS[$tipo], 'rotulo' => $rotulo, 'sub' => $sub];
        };

        if (self::pode($u, 'cliente')) {
            $s = $pdo->prepare('SELECT id, codigo_uno, razao_social, uf FROM clientes WHERE codigo_uno LIKE ? OR razao_social LIKE ? OR nome_fantasia LIKE ? ORDER BY codigo_uno = ? DESC, razao_social LIMIT 4');
            $s->execute([$q . '%', $like, $like, $q]);
            foreach ($s->fetchAll() as $x) {
                $add('cliente', (int) $x['id'], $x['codigo_uno'] . ' · ' . $x['razao_social'], (string) $x['uf']);
            }
        }

        if (self::pode($u, 'grupo')) {
            $s = $pdo->prepare('SELECT id, nome FROM grupos_economicos WHERE nome LIKE ? ORDER BY nome LIMIT 3');
            $s->execute([$like]);
            foreach ($s->fetchAll() as $x) {
                $add('grupo', (int) $x['id'], (string) $x['nome'], 'Grupo econômico');
            }
        }

        if (self::pode($u, 'produto')) {
            $s = $pdo->prepare('SELECT id, codigo_uno, COALESCE(descricao_comercial, descricao_tecnica, \'\') AS d FROM produtos WHERE codigo_uno LIKE ? OR descricao_tecnica LIKE ? OR descricao_comercial LIKE ? ORDER BY codigo_uno LIMIT 4');
            $s->execute([$q . '%', $like, $like]);
            foreach ($s->fetchAll() as $x) {
                $add('produto', (int) $x['id'], (string) $x['codigo_uno'], mb_strimwidth((string) $x['d'], 0, 60, '…'));
            }
        }

        if (self::pode($u, 'proposta')) {
            $num = ltrim(preg_replace('/\D/', '', $q) ?? '', '0');
            $s = $pdo->prepare('SELECT id, cliente_nome, total FROM propostas WHERE (cliente_nome LIKE ? OR id = ?)' . ($u->ehGestor() ? '' : ' AND usuario_id = ' . $u->id) . ' ORDER BY id DESC LIMIT 3');
            $s->execute([$like, $num === '' ? 0 : (int) $num]);
            foreach ($s->fetchAll() as $x) {
                $add('proposta', (int) $x['id'], 'Proposta nº ' . Proposta::numero((int) $x['id']), $x['cliente_nome'] . ' · R$ ' . Formato::valor((string) $x['total']));
            }
        }

        if (self::pode($u, 'material')) {
            $s = $pdo->prepare("SELECT id, titulo, tipo FROM mkt_materiais WHERE titulo LIKE ? AND situacao = 'publicado' AND (validade IS NULL OR validade >= CURDATE()) AND para_comercial = 1 ORDER BY publicado_em DESC LIMIT 3");
            $s->execute([$like]);
            foreach ($s->fetchAll() as $x) {
                $add('material', (int) $x['id'], (string) $x['titulo'], MktMaterial::TIPOS[$x['tipo']][0] ?? 'Material');
            }
        }

        $s = $pdo->prepare("SELECT id, titulo, situacao FROM tarefas WHERE (titulo LIKE ? OR id = ?)" . ($u->ehGestor() ? '' : ' AND (criado_por = ' . $u->id . ' OR responsavel_id = ' . $u->id . ')') . " ORDER BY situacao IN ('concluida', 'cancelada'), id DESC LIMIT 3");
        $s->execute([$like, ctype_digit($q) ? (int) $q : 0]);
        foreach ($s->fetchAll() as $x) {
            $add('tarefa', (int) $x['id'], (string) $x['titulo'], 'Tarefa · ' . Tarefa::SITUACOES[$x['situacao']]);
        }

        return $saida;
    }
}
