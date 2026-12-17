<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\ImportadorDocumentos;
use Neo\Core\ImportadorNotas;
use Neo\Core\ImportadorVendas;
use Neo\Core\PreviaImportacao;
use Neo\Core\Router;
use Neo\Models\AnalisePrecos;
use Neo\Models\Cliente;
use Neo\Models\Importacao;
use Neo\Models\LogOperacao;
use Neo\Models\RegraIndicador;

/** Importacao dos relatorios de Venda e de Notas, historico e regras dos indicadores. */
final class ImportacaoController extends Controller
{
    private const TAMANHO_MAXIMO = 30 * 1024 * 1024;

    /** @var array<string, class-string<ImportadorDocumentos>> */
    private const IMPORTADORES = ['vendas' => ImportadorVendas::class, 'notas' => ImportadorNotas::class];

    public function index(): void
    {
        $this->pagina('importacao.index', 'Importação de dados', 'importacao', [
            'recentes' => Importacao::buscar([], 1, 10)['itens'],
        ]);
    }

    public function analisar(): void
    {
        $tipo = (string) $this->request->input('tipo', '');
        $voltar = '/comercial/importacao';

        if (!isset(self::IMPORTADORES[$tipo])) {
            $this->voltarComErro('Escolha o tipo de relatório: Venda (pedidos) ou Notas.', $voltar);
        }

        $arquivo = $this->arquivoEnviado('arquivo', $voltar, self::TAMANHO_MAXIMO, 'o arquivo do relatório (.csv ou .xlsx)');
        $classe = self::IMPORTADORES[$tipo];

        try {
            $analise = $classe::analisar($arquivo['tmp_name'], (string) $arquivo['name']);
        } catch (\InvalidArgumentException $e) {
            $this->voltarComErro($e->getMessage(), $voltar);
        }

        if ($analise['erro_estrutura'] !== null) {
            $outro = $tipo === 'vendas' ? 'notas' : 'vendas';
            $outra = self::IMPORTADORES[$outro]::analisar($arquivo['tmp_name'], (string) $arquivo['name']);
            $dica = $outra['erro_estrutura'] === null
                ? ' Este arquivo parece ser o ' . ($outro === 'vendas' ? 'Relatório de Venda' : 'Relatório de Notas') . ': escolha esse tipo e envie de novo.'
                : '';
            LogOperacao::registrar($this->usuario()->id, 'importacao_' . $tipo . '_recusada', null, ['arquivo' => $analise['arquivo'], 'motivo' => $analise['erro_estrutura']], $this->ip());
            $this->voltarComErro($analise['erro_estrutura'] . $dica, $voltar);
        }

        $token = PreviaImportacao::guardar($tipo, $analise, $this->usuario()->id);
        $this->redirect('/comercial/importacao/' . $token);
    }

    public function previa(string $token): void
    {
        $analise = $this->analiseDoUsuario($token);
        $classe = self::IMPORTADORES[$analise['tipo']];

        $this->pagina('importacao.previa', 'Prévia da importação', 'importacao', [
            'token' => $token,
            'analise' => $analise,
            'cmp' => $classe::comparar($analise),
            'anterior' => $classe::importadoAntes($analise['hash']),
            'documento' => $classe::nomeDocumento(),
        ]);
    }

    public function confirmar(string $token): void
    {
        $analise = $this->analiseDoUsuario($token);
        $classe = self::IMPORTADORES[$analise['tipo']];
        $atualizar = (string) $this->request->input('atualizar_divergentes', '') === '1';

        try {
            $t = $classe::aplicar($analise, $atualizar, $this->usuario()->id, $this->ip());
        } catch (\RuntimeException $e) {
            $this->voltarComErro($e->getMessage(), '/comercial/importacao/' . $token);
        }

        PreviaImportacao::descartar($token);
        // Fase 5: grupo vigente na data de cada documento; Fase 4: ICMS
        // herdado das notas e pendencias de preco
        Cliente::grupoDosDocumentos(\Neo\Core\Database::connection());
        $p = AnalisePrecos::sincronizar($t['importacao_id'], $this->usuario()->id);
        $this->sucesso(sprintf(
            'Importação concluída: %d novo(s), %d já existente(s) ignorado(s), %d atualizado(s)%s, %d pendência(s) nova(s). Análise de preços: %d pendência(s) nova(s), %d resolvida(s).',
            $t['novos'], $t['iguais'], $t['atualizados'], $t['nao_aplicados'] > 0 ? ', ' . $t['nao_aplicados'] . ' divergente(s) não aplicado(s)' : '', $t['pendencias'], $p['abertas'], $p['resolvidas']
        ));
        $this->redirect('/comercial/importacoes/' . $t['importacao_id']);
    }

    public function cancelar(string $token): void
    {
        $this->analiseDoUsuario($token);
        PreviaImportacao::descartar($token);
        $this->sucesso('Importação cancelada. Nada foi gravado.');
        $this->redirect('/comercial/importacao');
    }

    // --- historico ----------------------------------------------------------

    public function historico(): void
    {
        $filtros = ['tipo' => (string) $this->request->input('tipo', '')];
        $this->pagina('importacao.historico', 'Histórico de importações', 'historico', [
            'filtros' => $filtros,
            'resultado' => Importacao::buscar($filtros, $this->paginaAtual()),
            'paginaAtual' => $this->paginaAtual(),
        ]);
    }

    public function ver(string $id): void
    {
        $importacao = ctype_digit($id) ? Importacao::find((int) $id) : null;

        if ($importacao === null) {
            Router::erro(404, 'Importação não encontrada', 'Esta importação não existe.', $this->config);
        }

        $this->pagina('importacao.ver', 'Importação #' . $importacao['id'], 'historico', [
            'importacao' => $importacao,
            'resumo' => json_decode((string) $importacao['resumo'], true) ?: [],
            'pendencias' => Importacao::pendencias((int) $importacao['id']),
        ]);
    }

    // --- regras dos indicadores (gestor) ------------------------------------

    public function regras(): void
    {
        $this->pagina('importacao.regras', 'Situações e NOPs nos indicadores', 'importacao', [
            'regras' => RegraIndicador::todas(),
        ]);
    }

    public function salvarRegras(): void
    {
        $tipo = (string) $this->request->input('tipo', '');

        if (!isset(RegraIndicador::TIPOS[$tipo])) {
            $this->voltarComErro('Tipo de regra inválido.', '/comercial/regras');
        }

        $marcadas = array_map('strval', (array) $this->request->input('conta', []));
        $n = RegraIndicador::salvar($tipo, $marcadas, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'regras_indicadores', $tipo, ['alteradas' => $n], $this->ip());
        $this->sucesso($n > 0 ? 'Configuração salva (' . $n . ' alteração(ões)).' : 'Nada foi alterado.');
        $this->redirect('/comercial/regras');
    }

    // ------------------------------------------------------------------------

    private function analiseDoUsuario(string $token): array
    {
        $analise = PreviaImportacao::carregar($token, array_keys(self::IMPORTADORES), $this->usuario()->id);

        if ($analise === null) {
            $this->voltarComErro('Esta prévia expirou ou já foi usada. Envie o arquivo de novo.', '/comercial/importacao');
        }

        return $analise;
    }
}
