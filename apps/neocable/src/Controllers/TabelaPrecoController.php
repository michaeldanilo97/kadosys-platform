<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\ImportadorTabelaPrecos;
use Neo\Core\PreviaImportacao;
use Neo\Core\Router;
use Neo\Models\AnalisePrecos;
use Neo\Models\LogOperacao;
use Neo\Models\TabelaPreco;

/** Tabelas de precos: versoes por competencia, importacao, consulta e comparacao. */
final class TabelaPrecoController extends Controller
{
    private const TAMANHO_MAXIMO = 20 * 1024 * 1024;

    public function index(): void
    {
        $this->pagina('tabelas.index', 'Tabelas de preços', 'tabelas', [
            'tabelas' => TabelaPreco::todas(),
            'competenciaSugerida' => date('Y-m'),
        ]);
    }

    public function analisar(): void
    {
        $voltar = '/comercial/tabelas';
        $competencia = (string) $this->request->input('competencia', '');
        $observacao = trim((string) $this->request->input('observacao', ''));

        if (!preg_match('/^(\d{4})-(\d{2})$/', $competencia, $m) || (int) $m[2] < 1 || (int) $m[2] > 12 || (int) $m[1] < 2000) {
            $this->voltarComErro('Informe a competência da tabela (mês e ano).', $voltar);
        }

        if (mb_strlen($observacao) > 255) {
            $this->voltarComErro('Observação com até 255 caracteres.', $voltar);
        }

        $arquivo = $this->arquivoEnviado('arquivo', $voltar, self::TAMANHO_MAXIMO, 'o arquivo da tabela de preços (.xlsx ou .csv)');

        try {
            $analise = ImportadorTabelaPrecos::analisar($arquivo['tmp_name'], (string) $arquivo['name'], $competencia);
        } catch (\InvalidArgumentException $e) {
            $this->voltarComErro($e->getMessage(), $voltar);
        }

        if ($analise['erro_estrutura'] !== null) {
            LogOperacao::registrar($this->usuario()->id, 'importacao_tabela_precos_recusada', null, ['arquivo' => $analise['arquivo'], 'motivo' => $analise['erro_estrutura']], $this->ip());
            $this->voltarComErro($analise['erro_estrutura'], $voltar);
        }

        $analise['observacao'] = $observacao !== '' ? $observacao : null;
        $token = PreviaImportacao::guardar('tabela_precos', $analise, $this->usuario()->id);
        $this->redirect('/comercial/tabelas/importar/' . $token);
    }

    public function previa(string $token): void
    {
        $analise = $this->analiseDoUsuario($token);
        $this->pagina('tabelas.previa', 'Prévia da tabela de preços', 'tabelas', [
            'token' => $token,
            'analise' => $analise,
            'cmp' => ImportadorTabelaPrecos::comparar($analise),
        ]);
    }

    public function confirmar(string $token): void
    {
        $analise = $this->analiseDoUsuario($token);

        try {
            $t = ImportadorTabelaPrecos::aplicar($analise, $analise['observacao'] ?? null, $this->usuario()->id, $this->ip());
        } catch (\RuntimeException $e) {
            $this->voltarComErro($e->getMessage(), '/comercial/tabelas/importar/' . $token);
        }

        PreviaImportacao::descartar($token);
        $p = AnalisePrecos::sincronizar($t['importacao_id'] ?? null, $this->usuario()->id);
        $this->sucesso(sprintf('Tabela %s importada: %d produtos, %d preços, %d pendência(s) nova(s). Análise de preços: %d pendência(s) nova(s), %d resolvida(s).', TabelaPreco::competenciaTexto($analise['competencia']), $t['produtos'], $t['precos'], $t['pendencias'], $p['abertas'], $p['resolvidas']));
        $this->redirect('/comercial/tabelas/' . $t['tabela_preco_id']);
    }

    public function cancelar(string $token): void
    {
        $this->analiseDoUsuario($token);
        PreviaImportacao::descartar($token);
        $this->sucesso('Importação cancelada. Nada foi gravado.');
        $this->redirect('/comercial/tabelas');
    }

    public function ver(string $id): void
    {
        $tabela = $this->buscar($id);
        $filtros = ['q' => (string) $this->request->input('q', ''), 'sem' => (string) $this->request->input('sem', '')];

        $this->pagina('tabelas.ver', 'Tabela ' . TabelaPreco::competenciaTexto($tabela['competencia']), 'tabelas', [
            'tabela' => $tabela,
            'anterior' => TabelaPreco::anterior((int) $tabela['id']),
            'atual' => TabelaPreco::atual(),
            'filtros' => $filtros,
            'resultado' => TabelaPreco::itens((int) $tabela['id'], $filtros, $this->paginaAtual()),
            'paginaAtual' => $this->paginaAtual(),
            'semPreco' => TabelaPreco::semPrecoPorColuna((int) $tabela['id']),
        ]);
    }

    public function comparar(): void
    {
        $todas = TabelaPreco::todas();

        if (count($todas) < 2) {
            $this->voltarComErro('É preciso ter pelo menos duas tabelas importadas para comparar.', '/comercial/tabelas');
        }

        $para = (string) $this->request->input('para', (string) $todas[0]['id']);
        $paraTabela = ctype_digit($para) ? TabelaPreco::find((int) $para) : null;
        $de = (string) $this->request->input('de', '');
        $deTabela = ctype_digit($de) ? TabelaPreco::find((int) $de) : ($paraTabela !== null ? TabelaPreco::anterior((int) $paraTabela['id']) : null);

        if ($paraTabela === null || $deTabela === null || $deTabela['id'] === $paraTabela['id']) {
            $this->voltarComErro('Escolha duas tabelas diferentes para comparar.', '/comercial/tabelas');
        }

        $this->pagina('tabelas.comparar', 'Comparar tabelas de preços', 'tabelas', [
            'todas' => $todas,
            'de' => $deTabela,
            'para' => $paraTabela,
            'diff' => TabelaPreco::comparar((int) $deTabela['id'], (int) $paraTabela['id']),
        ]);
    }

    private function buscar(string $id): array
    {
        $tabela = ctype_digit($id) ? TabelaPreco::find((int) $id) : null;

        if ($tabela === null) {
            Router::erro(404, 'Tabela não encontrada', 'Esta tabela de preços não existe.', $this->config);
        }

        return $tabela;
    }

    private function analiseDoUsuario(string $token): array
    {
        $analise = PreviaImportacao::carregar($token, ['tabela_precos'], $this->usuario()->id);

        if ($analise === null) {
            $this->voltarComErro('Esta prévia expirou ou já foi usada. Envie o arquivo de novo.', '/comercial/tabelas');
        }

        return $analise;
    }
}
