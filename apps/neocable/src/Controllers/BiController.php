<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Regioes;
use Neo\Core\Router;
use Neo\Models\Cliente;
use Neo\Models\Familia;
use Neo\Models\GrupoEconomico;
use Neo\Models\Indicadores;

/** Fase 5: dashboard gerencial, analise de vendas, analise de faturamento e consumo. */
final class BiController extends Controller
{
    private const MESES = ['', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    public function dashboard(): void
    {
        [$f, $periodo] = $this->filtros();
        $base = $this->base('vendas');
        $anterior = Indicadores::anoAnterior($f);
        $totais = [];

        foreach (array_keys(Indicadores::BASES) as $b) {
            $totais[$b] = ['atual' => Indicadores::totais($b, $f), 'anterior' => $anterior ? Indicadores::totais($b, $anterior + $f) : null];
        }

        $this->pagina('bi.dashboard', 'Dashboard gerencial', 'dashboard', $this->comuns($f, $periodo) + [
            'base' => $base,
            'totais' => $totais,
            'mensal' => $this->mensal($f, array_keys(Indicadores::BASES)),
            'estados' => Indicadores::porChave($base, 'uf', $f),
            'regioes' => Indicadores::ranking($base, 'regiao', $f, 10),
            'rankings' => [
                'cliente' => Indicadores::ranking($base, 'cliente', $f, 10),
                'grupo' => Indicadores::ranking($base, 'grupo', $f, 10),
                'produto' => Indicadores::ranking($base, 'produto', $f, 10),
                'familia' => Indicadores::ranking($base, 'familia', $f, 10),
            ],
            'pedidosFaturados' => Indicadores::pedidosFaturados($f, 1)['resumo'],
        ]);
    }

    public function vendas(): void
    {
        $this->analise('vendas', 'Análise de vendas');
    }

    public function faturamento(): void
    {
        $this->analise('faturamento', 'Análise de faturamento');
    }

    private function analise(string $base, string $titulo): void
    {
        [$f, $periodo] = $this->filtros();
        $anterior = Indicadores::anoAnterior($f);
        $dimensao = (string) $this->request->input('dimensao', 'cliente');
        $dimensao = isset(Indicadores::DIMENSOES[$dimensao]) ? $dimensao : 'cliente';
        $ordem = in_array($this->request->input('ordem', 'valor'), ['valor', 'mt', 'kg'], true) ? (string) $this->request->input('ordem') : 'valor';

        $this->pagina('bi.analise', $titulo, $base, $this->comuns($f, $periodo) + [
            'base' => $base,
            'dimensao' => $dimensao,
            'ordem' => $ordem,
            'totais' => ['atual' => Indicadores::totais($base, $f), 'anterior' => $anterior ? Indicadores::totais($base, $anterior + $f) : null],
            'mensal' => $this->mensal($f, [$base]),
            'ranking' => Indicadores::ranking($base, $dimensao, $f, 50, $ordem),
            'rankingAnterior' => $anterior ? Indicadores::porChave($base, $dimensao, $anterior + $f) : null,
            'pedidosFaturados' => $base === 'faturamento' ? Indicadores::pedidosFaturados($f, 30) : null,
        ]);
    }

    /** Consumo de um cliente: periodos equivalentes por familia e produto. */
    public function consumoCliente(string $id): void
    {
        $cliente = ctype_digit($id) ? Cliente::find((int) $id) : null;

        if ($cliente === null) {
            Router::erro(404, 'Cliente não encontrado', 'Este cliente não existe.', $this->config);
        }

        $this->consumo(['clientes' => [(int) $cliente['id']]], $cliente['codigo_uno'] . ' · ' . $cliente['razao_social'], 'clientes', [
            'cliente' => $cliente,
        ]);
    }

    /** Consumo consolidado de um grupo economico, com detalhe por cliente (distribuidora). */
    public function consumoGrupo(string $id): void
    {
        $grupo = ctype_digit($id) ? GrupoEconomico::find((int) $id) : null;

        if ($grupo === null) {
            Router::erro(404, 'Grupo não encontrado', 'Este grupo econômico não existe.', $this->config);
        }

        $this->consumo(['grupo' => (string) $grupo['id']], $grupo['nome'], 'grupos', ['grupo' => $grupo]);
    }

    private function consumo(array $alvo, string $nome, string $menu, array $extra): void
    {
        $base = $this->base('vendas');
        $ref = (string) $this->request->input('referencia', date('Y-m-d'));
        $ref = preg_match('/^\d{4}-\d{2}-\d{2}$/', $ref) && strtotime($ref) !== false ? $ref : date('Y-m-d');
        $periodos = Indicadores::periodos($ref);
        $qual = (string) $this->request->input('periodo', '12m');
        $qual = isset($periodos[$qual]) ? $qual : '12m';
        $p = $periodos[$qual];
        $f = $alvo + ($this->request->input('familia', '') !== '' && ctype_digit((string) $this->request->input('familia')) ? ['familia' => (string) $this->request->input('familia')] : []);

        $doze = ['de' => (new \DateTimeImmutable($ref))->modify('first day of this month -23 months')->format('Y-m-d'), 'ate' => $ref];
        $totalGeral = Indicadores::totais($base, ['de' => $p['atual'][0], 'ate' => $p['atual'][1]]);
        $comparativo = Indicadores::comparativo($base, $f, $p);

        $this->pagina('bi.consumo', 'Consumo: ' . $nome, $menu, $extra + [
            'nome' => $nome,
            'base' => $base,
            'referencia' => $ref,
            'periodos' => $periodos,
            'periodo' => $qual,
            'familiaFiltro' => $f['familia'] ?? '',
            'familias' => Familia::todas(),
            'comparativo' => $comparativo,
            'participacao' => Indicadores::percentual($comparativo['total']['atual']['valor'], $totalGeral['valor']),
            'mensal' => $this->mensal($alvo + $doze, [$base]),
            'clientesDoGrupo' => isset($alvo['grupo']) ? $this->clientesDoGrupo($base, $alvo, $p) : null,
            'temRegra' => Indicadores::temRegra($base),
        ]);
    }

    /** Detalhe por distribuidora do grupo, nos dois periodos. */
    private function clientesDoGrupo(string $base, array $alvo, array $p): array
    {
        $atual = Indicadores::porChave($base, 'cliente', $alvo + ['de' => $p['atual'][0], 'ate' => $p['atual'][1]]);
        $anterior = Indicadores::porChave($base, 'cliente', $alvo + ['de' => $p['anterior'][0], 'ate' => $p['anterior'][1]]);
        $linhas = [];

        foreach (array_unique([...array_keys($atual), ...array_keys($anterior)]) as $k) {
            $a = $atual[$k] ?? null;
            $b = $anterior[$k] ?? null;
            $linhas[] = ['chave' => $k, 'nome' => ($a ?? $b)['nome'], 'atual' => $a, 'anterior' => $b, 'variacao' => Indicadores::variacao($a['valor'] ?? '0', $b['valor'] ?? null)];
        }

        usort($linhas, static fn ($x, $y) => (float) ($y['atual']['valor'] ?? 0) <=> (float) ($x['atual']['valor'] ?? 0));

        return $linhas;
    }

    // --- apoio -------------------------------------------------------------

    /** @return array{0: array, 1: array{rotulo:string, ano:string, mes:string, de:string, ate:string}} */
    private function filtros(): array
    {
        $hoje = date('Y-m-d');
        $data = static fn (string $v): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : '';
        $de = $data((string) $this->request->input('de', ''));
        $ate = $data((string) $this->request->input('ate', ''));
        $ano = (string) $this->request->input('ano', $de === '' && $ate === '' ? date('Y') : '');
        $mes = (string) $this->request->input('mes', '');
        $rotulo = 'Todo o período';

        if ($de !== '' || $ate !== '') {
            $ano = '';
            $mes = '';
            $rotulo = ($de !== '' ? date('d/m/Y', strtotime($de)) : 'início') . ' a ' . ($ate !== '' ? date('d/m/Y', strtotime($ate)) : 'hoje');
        } elseif (preg_match('/^\d{4}$/', $ano)) {
            if (ctype_digit($mes) && (int) $mes >= 1 && (int) $mes <= 12) {
                $de = sprintf('%s-%02d-01', $ano, $mes);
                $ate = date('Y-m-t', strtotime($de));
                $rotulo = self::MESES[(int) $mes] . ' de ' . $ano;
            } else {
                $mes = '';
                $de = $ano . '-01-01';
                $ate = $ano . '-12-31';
                $rotulo = 'Ano de ' . $ano;
            }

            // periodo em andamento: ate hoje (comparacao com o mesmo trecho do ano anterior)
            if ($ate > $hoje && $de <= $hoje) {
                $ate = $hoje;
                $rotulo .= ' (até ' . date('d/m', strtotime($hoje)) . ')';
            }
        } else {
            $ano = 'todos';
            $mes = '';
        }

        $texto = fn (string $c, int $max): string => mb_substr(trim((string) $this->request->input($c, '')), 0, $max);
        $regiao = $texto('regiao', 20);
        $f = [
            'de' => $de,
            'ate' => $ate,
            'cliente' => $texto('cliente', 100),
            'grupo' => $texto('grupo', 10),
            'uf' => mb_strtoupper($texto('uf', 2)),
            'regiao' => in_array($regiao, [...Regioes::NOMES, 'Sem UF'], true) ? $regiao : '',
            'produto' => $texto('produto', 40),
            'familia' => $texto('familia', 10),
            'vendedor' => $texto('vendedor', 190),
        ];

        return [$f, ['rotulo' => $rotulo, 'ano' => $ano, 'mes' => $mes, 'de' => $de, 'ate' => $ate]];
    }

    private function base(string $padrao): string
    {
        $b = (string) $this->request->input('base', $padrao);

        return isset(Indicadores::BASES[$b]) ? $b : $padrao;
    }

    private function comuns(array $f, array $periodo): array
    {
        return [
            'f' => $f,
            'periodo' => $periodo,
            'anterior' => Indicadores::anoAnterior($f),
            'grupos' => GrupoEconomico::todos(),
            'familias' => Familia::todas(),
            'vendedores' => Indicadores::vendedores(),
            'regras' => ['vendas' => Indicadores::temRegra('vendas'), 'faturamento' => Indicadores::temRegra('faturamento')],
            'meses' => self::MESES,
            'coberturaNotas' => $this->coberturaNotas(),
        ];
    }

    /** Serie mensal de cada base, com o ano anterior alinhado mes a mes. */
    private function mensal(array $f, array $bases): array
    {
        $anterior = Indicadores::anoAnterior($f);
        $saida = [];

        foreach ($bases as $b) {
            $saida[$b] = ['atual' => Indicadores::mensal($b, $f), 'anterior' => $anterior ? Indicadores::mensal($b, $anterior + $f) : []];
        }

        return $saida;
    }

    /** Primeira e ultima data de faturamento importadas (o relatorio de notas pode cobrir so parte do periodo). */
    private function coberturaNotas(): array
    {
        return \Neo\Core\Database::connection()->query('SELECT MIN(data_faturamento) AS de, MAX(data_faturamento) AS ate, COUNT(*) AS notas FROM notas')->fetch() ?: [];
    }
}
