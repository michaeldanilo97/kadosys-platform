<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Database;
use Neo\Core\Formato;
use Neo\Models\Familia;
use Neo\Models\GrupoEconomico;
use Neo\Models\Indicadores;
use Neo\Models\Inteligencia;
use Neo\Models\LogOperacao;

/** Fase 6: Inteligencia Comercial (resumos, quedas, crescimentos e alertas) e seus criterios. */
final class InteligenciaController extends Controller
{
    public function index(): void
    {
        $base = (string) $this->request->input('base', 'vendas');
        $base = isset(Indicadores::BASES[$base]) ? $base : 'vendas';
        $ref = (string) $this->request->input('referencia', date('Y-m-d'));
        $ref = preg_match('/^\d{4}-\d{2}-\d{2}$/', $ref) && strtotime($ref) !== false ? $ref : date('Y-m-d');
        $periodos = Indicadores::periodos($ref);
        $qual = (string) $this->request->input('periodo', 'ano');
        $qual = isset($periodos[$qual]) ? $qual : 'ano';
        $p = $periodos[$qual];
        $agrupar = (string) $this->request->input('agrupar', 'cliente');
        $agrupar = isset(Inteligencia::AGRUPAR[$agrupar]) ? $agrupar : 'cliente';

        $texto = fn (string $c, int $max): string => mb_substr(trim((string) $this->request->input($c, '')), 0, $max);
        $f = array_filter([
            'uf' => mb_strtoupper($texto('uf', 2)),
            'grupo' => $texto('grupo', 10),
            'familia' => ctype_digit($texto('familia', 10)) ? $texto('familia', 10) : '',
        ], static fn ($v) => $v !== '');

        $cfg = Inteligencia::config();
        $atual = ['de' => $p['atual'][0], 'ate' => $p['atual'][1]];

        $this->pagina('inteligencia.index', 'Inteligência Comercial', 'inteligencia', [
            'base' => $base,
            'referencia' => $ref,
            'periodos' => $periodos,
            'periodo' => $qual,
            'agrupar' => $agrupar,
            'filtro' => $f,
            'cfg' => $cfg,
            'quedas' => Inteligencia::consumo($base, $agrupar, 'queda', $f, $p, $cfg, 15),
            'crescimentos' => Inteligencia::consumo($base, $agrupar, 'crescimento', $f, $p, $cfg, 10),
            'novos' => Inteligencia::consumo($base, $agrupar, 'novo', $f, $p, $cfg, 10),
            'familiasQueda' => Inteligencia::consumo($base, 'total', 'queda', $f, $p, $cfg, 10),
            'familiasCrescimento' => Inteligencia::consumo($base, 'total', 'crescimento', $f, $p, $cfg, 10),
            'estados' => Inteligencia::estados($base, $f, $p, $cfg, 10),
            'participacao' => Inteligencia::participacao($base, $f, $p, $cfg, 10),
            'precos' => Inteligencia::precos($base, $f, $p, $cfg, 15),
            'pedidosFaturados' => Indicadores::pedidosFaturados($atual + $f, 1)['resumo'],
            'temRegra' => ['vendas' => Indicadores::temRegra('vendas'), 'faturamento' => Indicadores::temRegra('faturamento')],
            'coberturaNotas' => Database::connection()->query('SELECT MIN(data_faturamento) AS de, MAX(data_faturamento) AS ate FROM notas')->fetch() ?: [],
            'grupos' => GrupoEconomico::todos(),
            'familias' => Familia::todas(),
            'gestor' => $this->usuario()->ehGestor(),
        ]);
    }

    public function configuracao(): void
    {
        $this->pagina('inteligencia.configuracao', 'Critérios da Inteligência Comercial', 'inteligencia', [
            'cfg' => Inteligencia::config(),
        ]);
    }

    public function salvarConfiguracao(): void
    {
        $novos = [];

        foreach (Inteligencia::CONFIG as $chave => $c) {
            try {
                $v = Formato::decimal((string) $this->request->input($chave, ''), 2);
            } catch (\InvalidArgumentException $e) {
                $this->voltarComErro($c['rotulo'] . ': ' . $e->getMessage() . '.', '/comercial/inteligencia/criterios');
            }

            if ($v === null) {
                $this->voltarComErro($c['rotulo'] . ': informe um valor.', '/comercial/inteligencia/criterios');
            }

            if ($c['unidade'] === '%' && ((float) $v <= 0 || (float) $v > 1000)) {
                $this->voltarComErro($c['rotulo'] . ': use um percentual maior que 0 e até 1.000.', '/comercial/inteligencia/criterios');
            }

            if (strlen(explode('.', $v)[0]) > 13) {
                $this->voltarComErro($c['rotulo'] . ': valor grande demais.', '/comercial/inteligencia/criterios');
            }

            $novos[$chave] = self::duasCasas($v);
        }

        $n = Inteligencia::salvarConfig($novos, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'criterios_inteligencia', null, $novos, $this->ip());
        $this->sucesso($n > 0 ? 'Critérios salvos.' : 'Nada foi alterado.');
        $this->redirect('/comercial/inteligencia/criterios');
    }

    /** "20" -> "20.00", "5.5" -> "5.50" (texto, sem float). */
    private static function duasCasas(string $v): string
    {
        [$i, $d] = array_pad(explode('.', $v), 2, '');

        return $i . '.' . str_pad($d, 2, '0');
    }
}
