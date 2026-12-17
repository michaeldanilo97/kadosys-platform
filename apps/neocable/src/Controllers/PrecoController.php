<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Models\AnalisePrecos;
use Neo\Models\Familia;
use Neo\Models\GrupoEconomico;
use Neo\Models\LogOperacao;

/** Fase 4: Analise de precos (Tabela x Venda, Tabela x Faturamento, Venda x Faturamento). */
final class PrecoController extends Controller
{
    private const POR_PAGINA = 50;

    public function index(): void
    {
        $aba = (string) $this->request->input('aba', 'vendas');
        $aba = isset(AnalisePrecos::ABAS[$aba]) ? $aba : 'vendas';
        $data = static fn (string $v): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : '';
        $temRegra = AnalisePrecos::temRegra($aba);
        $situacao = (string) $this->request->input('situacao', $temRegra ? 'contam' : 'todas');

        $filtros = [
            'aba' => $aba,
            'de' => $data((string) $this->request->input('de', '')),
            'ate' => $data((string) $this->request->input('ate', '')),
            'q' => mb_substr(trim((string) $this->request->input('q', '')), 0, 100),
            'grupo' => (string) $this->request->input('grupo', ''),
            'familia' => (string) $this->request->input('familia', ''),
            'uf' => mb_strtoupper(mb_substr(trim((string) $this->request->input('uf', '')), 0, 2)),
            'situacao' => mb_substr($situacao, 0, 60),
            'resultado' => (string) $this->request->input('resultado', ''),
            'ordem' => isset(AnalisePrecos::ORDENS[(string) $this->request->input('ordem', '')]) ? (string) $this->request->input('ordem') : 'data',
        ];

        $this->pagina('precos.index', 'Análise de preços', 'precos', [
            'aba' => $aba,
            'filtros' => $filtros,
            'temRegra' => $temRegra,
            'situacoes' => AnalisePrecos::situacoes($aba),
            'grupos' => GrupoEconomico::todos(),
            'familias' => Familia::todas(),
            'analise' => AnalisePrecos::analisar($aba, $filtros, $this->paginaAtual(), self::POR_PAGINA),
            'paginaAtual' => $this->paginaAtual(),
            'porPagina' => self::POR_PAGINA,
        ]);
    }

    /** Recalcula ICMS herdado das notas e as pendencias de preco. */
    public function sincronizar(): void
    {
        $r = AnalisePrecos::sincronizar(null, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'precos_recalculados', null, $r, $this->ip());
        $this->sucesso(sprintf('Análise recalculada: %d pendência(s) nova(s), %d resolvida(s) automaticamente.', $r['abertas'], $r['resolvidas']));
        $this->redirect('/comercial/precos');
    }
}
