<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Models\Apresentacao;
use Neo\Models\Indicadores;
use Neo\Models\LogOperacao;
use Neo\Models\Meta;

/**
 * Metas de vendas e faturamento (R$, mensais), por grupo economico e por
 * familia de cabos, e o acompanhamento meta x realizado.
 */
final class MetaController extends Controller
{
    public function index(): void
    {
        $usuario = $this->usuario();
        $bases = array_filter(Indicadores::BASES, static fn ($b) => Apresentacao::podeBase($usuario, $b), ARRAY_FILTER_USE_KEY);
        [$competencia, $base] = $this->escolha($bases);
        $acumulado = $this->request->input('ver') === 'ano';
        $dados = [];

        if ($base !== null) {
            foreach (array_keys(Meta::TIPOS) as $tipo) {
                $dados[$tipo] = Meta::acompanhamento($base, $tipo, $competencia, $acumulado);
            }
        }

        $this->pagina('metas.index', 'Metas de vendas e faturamento', 'metas', [
            'bases' => $bases,
            'base' => $base,
            'competencia' => $competencia,
            'acumulado' => $acumulado,
            'dados' => $dados,
            'temDocumentos' => $base !== null && Indicadores::temDocumentos($base),
            'temRegra' => $base !== null && Indicadores::temRegra($base),
            'podeEditar' => $usuario->pode('comercial.metas.editar'),
        ]);
    }

    public function cadastro(): void
    {
        [$competencia, $base] = $this->escolha(Indicadores::BASES);
        $tipo = $this->tipo();

        $this->pagina('metas.cadastro', 'Cadastrar metas', 'metas', [
            'base' => $base,
            'tipo' => $tipo,
            'competencia' => $competencia,
            'alvos' => Meta::alvos($tipo),
            'valores' => $this->dadosDevolvidos() ?? Meta::doMes($base, $tipo, $competencia),
            'anterior' => date('Y-m', (int) strtotime($competencia . '-01 -1 month')),
        ]);
    }

    public function salvar(): void
    {
        [$competencia, $base] = $this->escolha(Indicadores::BASES);
        $tipo = $this->tipo();
        $voltar = '/comercial/metas/cadastro?' . http_build_query(['mes' => $competencia, 'base' => $base, 'tipo' => $tipo]);
        $valores = $this->request->input('meta', []);
        $valores = is_array($valores) ? array_map(static fn ($v) => is_string($v) ? $v : '', $valores) : [];

        try {
            $n = Meta::salvar($base, $tipo, $competencia, $valores, $this->usuario()->id);
        } catch (\InvalidArgumentException $e) {
            $this->voltarComErro($e->getMessage(), $voltar, $valores);
        }

        LogOperacao::registrar($this->usuario()->id, 'metas_salvas', $base . ' · ' . $tipo . ' · ' . $competencia, $n, $this->ip());
        $this->sucesso('Metas de ' . self::mesTexto($competencia) . ' salvas: ' . $n['gravadas'] . ' com valor' . ($n['removidas'] > 0 ? ', ' . $n['removidas'] . ' removida(s)' : '') . '.');
        $this->redirect($voltar);
    }

    public function copiar(): void
    {
        [$competencia, $base] = $this->escolha(Indicadores::BASES);
        $tipo = $this->tipo();
        $de = (string) $this->request->input('de', '');
        $voltar = '/comercial/metas/cadastro?' . http_build_query(['mes' => $competencia, 'base' => $base, 'tipo' => $tipo]);

        if (!Meta::competenciaValida($de) || $de === $competencia) {
            $this->voltarComErro('Escolha o mês de origem.', $voltar);
        }

        $n = Meta::copiar($base, $tipo, $de, $competencia, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'metas_copiadas', $base . ' · ' . $tipo . ' · ' . $de . ' → ' . $competencia, ['copiadas' => $n], $this->ip());
        $this->sucesso($n > 0 ? $n . ' meta(s) copiada(s) de ' . self::mesTexto($de) . '. Confira e ajuste os valores.' : 'Nada para copiar: ' . self::mesTexto($de) . ' não tem metas que faltem neste mês.');
        $this->redirect($voltar);
    }

    /** @return array{0:string, 1:?string} competencia e base (validadas) */
    private function escolha(array $bases): array
    {
        $competencia = (string) $this->request->input('mes', '');
        $competencia = Meta::competenciaValida($competencia) ? $competencia : date('Y-m');
        $base = (string) $this->request->input('base', '');
        $base = isset($bases[$base]) ? $base : (array_key_first($bases) ?? null);

        return [$competencia, $base];
    }

    private function tipo(): string
    {
        $tipo = (string) $this->request->input('tipo', '');

        return isset(Meta::TIPOS[$tipo]) ? $tipo : 'grupo';
    }

    public static function mesTexto(string $competencia): string
    {
        $meses = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

        return $meses[(int) substr($competencia, 5, 2)] . ' de ' . substr($competencia, 0, 4);
    }
}
