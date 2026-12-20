<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Formato;
use Neo\Core\Router;
use Neo\Models\LogOperacao;
use Neo\Models\Proposta;
use Neo\Models\TabelaPreco;

/** Propostas comerciais e a pesquisa de preco do cabecalho. */
final class PropostaController extends Controller
{
    public function index(): void
    {
        $usuario = $this->usuario();
        $q = mb_substr(trim((string) $this->request->input('q', '')), 0, 80);
        $pagina = $this->paginaAtual();

        $this->pagina('propostas.index', 'Propostas', 'propostas', [
            'q' => $q,
            'pagina' => $pagina,
            'lista' => Proposta::listar($usuario->ehGestor() ? null : $usuario->id, $q, $pagina),
            'vigente' => TabelaPreco::vigente(),
        ]);
    }

    public function nova(): void
    {
        $vigente = TabelaPreco::vigente();
        $devolvidos = $this->dadosDevolvidos();
        $cab = ['cliente' => '', 'coluna' => '', 'validade' => '', 'condicao' => '', 'observacoes' => ''];
        $linhas = [];

        // duplicar: copia cabecalho e linhas; os precos vem da tabela vigente ao salvar
        $origem = (string) $this->request->input('duplicar', '');

        if ($devolvidos === null && ctype_digit($origem) && ($p = Proposta::find((int) $origem)) && Proposta::podeAcessar($p, $this->usuario())) {
            $cab = ['cliente' => $p['cliente_codigo'] !== null ? $p['cliente_codigo'] . ' · ' . $p['cliente_nome'] : $p['cliente_nome'], 'coluna' => $p['coluna_icms'],
                'validade' => '', 'condicao' => (string) $p['condicao_pagamento'], 'observacoes' => (string) $p['observacoes']];

            foreach (Proposta::itens((int) $p['id']) as $i) {
                $linhas[] = ['codigo' => $i['produto_codigo'], 'quantidade' => Formato::numero($i['quantidade']), 'desconto' => Formato::numero($i['desconto']),
                    'frete' => Formato::numero($i['frete']), 'target' => Formato::numero($i['preco_target'])];
            }
        }

        // vindo da pesquisa do cabecalho: ja abre com o codigo
        $codigo = mb_substr(trim((string) $this->request->input('codigo', '')), 0, 40);

        if ($devolvidos === null && $codigo !== '') {
            $linhas[] = ['codigo' => $codigo, 'quantidade' => '', 'desconto' => '', 'frete' => '', 'target' => ''];
        }

        $this->formulario(null, $vigente, $devolvidos['cab'] ?? $cab, $devolvidos['linhas'] ?? $linhas);
    }

    public function criar(): void
    {
        [$cab, $linhas] = $this->entrada();

        try {
            $id = Proposta::salvar(null, $cab, $linhas, $this->usuario()->id);
        } catch (\InvalidArgumentException $e) {
            $this->voltarComErro($e->getMessage(), '/comercial/propostas/nova', ['cab' => $cab, 'linhas' => $linhas]);
        }

        LogOperacao::registrar($this->usuario()->id, 'proposta.criar', 'proposta:' . $id, [], $this->ip());
        $this->sucesso('Proposta nº ' . Proposta::numero($id) . ' salva.');
        $this->redirect('/comercial/propostas/' . $id);
    }

    public function ver(string $id): void
    {
        $p = $this->carregar($id);

        $itens = Proposta::itens((int) $p['id']);
        $materiais = [];

        // marketing: catalogos e fichas dos cabos desta proposta, prontos para enviar
        if ($this->usuario()->pode('marketing.vitrine') && $itens !== []) {
            $codigos = array_values(array_unique(array_filter(array_column($itens, 'produto_codigo'))));

            if ($codigos !== []) {
                $s = \Neo\Core\Database::connection()->prepare('SELECT DISTINCT familia_id FROM produtos WHERE familia_id IS NOT NULL AND codigo_uno IN (' . implode(',', array_fill(0, count($codigos), '?')) . ')');
                $s->execute($codigos);
                $materiais = \Neo\Models\MktMaterial::paraFamilias($s->fetchAll(\PDO::FETCH_COLUMN));
            }
        }

        $this->pagina('propostas.ver', 'Proposta nº ' . Proposta::numero((int) $p['id']), 'propostas', [
            'p' => $p,
            'itens' => $itens,
            'materiaisMkt' => $materiais,
        ]);
    }

    public function editar(string $id): void
    {
        $p = $this->carregar($id);
        $devolvidos = $this->dadosDevolvidos();
        $cab = ['cliente' => $p['cliente_codigo'] !== null ? $p['cliente_codigo'] . ' · ' . $p['cliente_nome'] : $p['cliente_nome'], 'coluna' => $p['coluna_icms'],
            'validade' => (string) $p['validade'], 'condicao' => (string) $p['condicao_pagamento'], 'observacoes' => (string) $p['observacoes']];
        $linhas = array_map(static fn (array $i): array => ['codigo' => $i['produto_codigo'], 'quantidade' => Formato::numero($i['quantidade']),
            'desconto' => Formato::numero($i['desconto']), 'frete' => Formato::numero($i['frete']), 'target' => Formato::numero($i['preco_target'])], Proposta::itens((int) $p['id']));
        $tabela = $p['tabela_preco_id'] !== null ? ['id' => (int) $p['tabela_preco_id'], 'competencia' => $p['tabela_competencia'], 'versao' => 0, 'versoes' => 1] : null;

        $this->formulario($p, $tabela, $devolvidos['cab'] ?? $cab, $devolvidos['linhas'] ?? $linhas);
    }

    public function atualizar(string $id): void
    {
        $p = $this->carregar($id);
        [$cab, $linhas] = $this->entrada();

        try {
            Proposta::salvar($p, $cab, $linhas, $this->usuario()->id);
        } catch (\InvalidArgumentException $e) {
            $this->voltarComErro($e->getMessage(), '/comercial/propostas/' . $p['id'] . '/editar', ['cab' => $cab, 'linhas' => $linhas]);
        }

        LogOperacao::registrar($this->usuario()->id, 'proposta.editar', 'proposta:' . $p['id'], [], $this->ip());
        $this->sucesso('Proposta nº ' . Proposta::numero((int) $p['id']) . ' atualizada.');
        $this->redirect('/comercial/propostas/' . $p['id']);
    }

    public function excluir(string $id): void
    {
        $p = $this->carregar($id);
        Proposta::excluir((int) $p['id']);
        LogOperacao::registrar($this->usuario()->id, 'proposta.excluir', 'proposta:' . $p['id'], ['cliente' => $p['cliente_nome'], 'total' => $p['total']], $this->ip());
        $this->sucesso('Proposta nº ' . Proposta::numero((int) $p['id']) . ' excluída.');
        $this->redirect('/comercial/propostas');
    }

    /** Versao para imprimir / salvar em PDF pelo navegador (A4, sem menu). */
    public function imprimir(string $id): void
    {
        $p = $this->carregar($id);
        $mostrar = [];

        foreach (['tabela', 'frete', 'target'] as $c) {
            $mostrar[$c] = (string) $this->request->input($c, '1') === '1';
        }

        echo $this->view('propostas.imprimir', [
            'p' => $p,
            'itens' => Proposta::itens((int) $p['id']),
            'mostrar' => $mostrar,
            'usuario' => $this->usuario(),
            'auto' => (string) $this->request->input('auto', '') === '1',
        ]);
    }

    /** Pesquisa de preco (JSON): cabecalho e linhas da proposta. */
    public function consulta(): void
    {
        $usuario = $this->usuario();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        if (!$usuario->pode('comercial.tabelas.ver') && !$usuario->pode('comercial.propostas')) {
            http_response_code(403);
            echo json_encode(['erro' => 'Sem permissão para consultar preços.']);
            return;
        }

        $tabelaId = (string) $this->request->input('tabela', '');
        $tabela = null;

        if (ctype_digit($tabelaId)) {
            $t = TabelaPreco::find((int) $tabelaId);
            $tabela = $t ? ['id' => (int) $t['id'], 'competencia' => (string) $t['competencia']] : null;
        } else {
            $tabela = TabelaPreco::vigente();
        }

        if ($tabela === null) {
            http_response_code(404);
            echo json_encode(['erro' => 'Nenhuma tabela de preços vigente importada.']);
            return;
        }

        $q = mb_substr(trim((string) $this->request->input('q', '')), 0, 60);
        $itens = TabelaPreco::consultar($tabela['id'], $q, 12);

        if ((string) $this->request->input('exato', '') === '1') {
            $itens = array_values(array_filter($itens, static fn (array $i): bool => mb_strtoupper($i['codigo']) === mb_strtoupper($q)));
        }

        echo json_encode(['tabela' => TabelaPreco::competenciaTexto($tabela['competencia']), 'tabela_id' => $tabela['id'], 'itens' => $itens], JSON_UNESCAPED_UNICODE);
    }

    private function formulario(?array $p, ?array $tabela, array $cab, array $linhas): void
    {
        if ($linhas === []) {
            $linhas[] = ['codigo' => '', 'quantidade' => '', 'desconto' => '', 'frete' => '', 'target' => ''];
        }

        $this->pagina('propostas.form', $p === null ? 'Nova proposta' : 'Editar proposta nº ' . Proposta::numero((int) $p['id']), 'propostas', [
            'p' => $p,
            'tabela' => $tabela,
            'cab' => $cab,
            'linhas' => $linhas,
            'clientes' => Proposta::clientes(),
        ]);
    }

    /** @return array{0: array, 1: array} cabecalho e linhas como digitados */
    private function entrada(): array
    {
        $txt = fn (string $c, int $max): string => mb_substr(trim((string) (is_string($this->request->input($c)) ? $this->request->input($c) : '')), 0, $max);
        $cab = ['cliente' => $txt('cliente', 260), 'coluna' => $txt('coluna', 3), 'validade' => $txt('validade', 10), 'condicao' => $txt('condicao', 160), 'observacoes' => $txt('observacoes', 2000)];
        $col = static fn (mixed $v): array => is_array($v) ? array_values(array_map(static fn ($x) => is_string($x) ? mb_substr(trim($x), 0, 40) : '', $v)) : [];
        $codigos = $col($this->request->input('codigo'));
        $campos = ['quantidade' => $col($this->request->input('quantidade')), 'desconto' => $col($this->request->input('desconto')),
            'frete' => $col($this->request->input('frete')), 'target' => $col($this->request->input('target'))];
        $linhas = [];

        foreach (array_slice($codigos, 0, Proposta::MAX_LINHAS + 50) as $i => $codigo) {
            $linhas[] = ['codigo' => $codigo] + array_map(static fn (array $c): string => $c[$i] ?? '', $campos);
        }

        return [$cab, $linhas];
    }

    private function carregar(string $id): array
    {
        $p = ctype_digit($id) ? Proposta::find((int) $id) : null;

        if ($p === null || !Proposta::podeAcessar($p, $this->usuario())) {
            Router::erro(404, 'Proposta não encontrada', 'Esta proposta não existe ou não é sua.', $this->config);
        }

        return $p;
    }
}
