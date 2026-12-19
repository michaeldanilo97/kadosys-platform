<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Regioes;
use Neo\Models\Apresentacao;
use Neo\Models\Familia;
use Neo\Models\GrupoEconomico;
use Neo\Models\LogOperacao;

/** Gerar apresentacao (PowerPoint) para a diretoria com os assuntos e o periodo escolhidos. */
final class ApresentacaoController extends Controller
{
    public function index(): void
    {
        $u = $this->usuario();
        $hoje = date('Y-m-d');
        $padrao = [
            'de' => date('Y-01-01'), 'ate' => $hoje,
            'base' => Apresentacao::podeBase($u, 'vendas') ? 'vendas' : 'faturamento',
            'top' => '10', 'titulo' => 'Resultados comerciais', 'publico' => 'Diretoria',
            'secoes' => array_keys(Apresentacao::secoesDoUsuario($u)), 'uf' => '', 'grupo' => '', 'familia' => '',
        ];

        $this->pagina('apresentacao.index', 'Gerar apresentação', 'apresentacao', [
            'valores' => ($this->dadosDevolvidos() ?? []) + $padrao,
            'secoes' => Apresentacao::secoesDoUsuario($u),
            'bases' => array_filter(['vendas' => 'Vendas (pedidos)', 'faturamento' => 'Faturamento (notas)'], static fn ($k) => Apresentacao::podeBase($u, $k), ARRAY_FILTER_USE_KEY),
            'grupos' => GrupoEconomico::todos(),
            'familias' => Familia::todas(),
            'ufs' => array_keys(Regioes::POR_UF),
            'hoje' => $hoje,
        ]);
    }

    public function gerar(): void
    {
        $u = $this->usuario();
        $txt = fn (string $c, int $max): string => mb_substr(trim((string) $this->request->input($c, '')), 0, $max);
        $secoes = $this->request->input('secoes', []);
        $dados = [
            'de' => $txt('de', 10), 'ate' => $txt('ate', 10), 'base' => $txt('base', 20), 'top' => $txt('top', 3),
            'titulo' => $txt('titulo', 80), 'publico' => $txt('publico', 40),
            'uf' => mb_strtoupper($txt('uf', 2)), 'grupo' => $txt('grupo', 10), 'familia' => $txt('familia', 10),
            'secoes' => is_array($secoes) ? array_values(array_filter(array_map('strval', $secoes), static fn ($s) => isset(Apresentacao::SECOES[$s]))) : [],
        ];
        $voltar = fn (string $m) => $this->voltarComErro($m, '/comercial/apresentacao', $dados);
        $data = static fn (string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1 && \DateTimeImmutable::createFromFormat('!Y-m-d', $d)?->format('Y-m-d') === $d;

        if (!$data($dados['de']) || !$data($dados['ate'])) {
            $voltar('Informe o período com data inicial e final.');
        }

        if ($dados['de'] > $dados['ate']) {
            $voltar('A data inicial precisa ser antes da final.');
        }

        if ((new \DateTimeImmutable($dados['de']))->modify('+5 years') < new \DateTimeImmutable($dados['ate'])) {
            $voltar('Escolha um período de até 5 anos.');
        }

        if (!in_array($dados['base'], ['vendas', 'faturamento'], true)) {
            $voltar('Escolha a base: vendas ou faturamento.');
        }

        if ($dados['uf'] !== '' && !isset(Regioes::POR_UF[$dados['uf']])) {
            $voltar('UF inválida.');
        }

        if (($dados['grupo'] !== '' && !ctype_digit($dados['grupo'])) || ($dados['familia'] !== '' && !ctype_digit($dados['familia']))) {
            $voltar('Filtro inválido.');
        }

        $ap = new Apresentacao($u, ['top' => (int) $dados['top']] + $dados);
        $arquivo = tempnam(sys_get_temp_dir(), 'neoppt');

        try {
            $slides = $ap->gerar($arquivo);
        } catch (\InvalidArgumentException $e) {
            @unlink($arquivo);
            $voltar($e->getMessage());
        }

        LogOperacao::registrar($u->id, 'apresentacao_gerada', null, ['de' => $dados['de'], 'ate' => $dados['ate'], 'base' => $dados['base'], 'secoes' => $dados['secoes'], 'slides' => $slides], $this->ip());

        $nome = $ap->nomeArquivo();
        header('Content-Type: application/vnd.openxmlformats-officedocument.presentationml.presentation');
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $nome) . '"; filename*=UTF-8\'\'' . rawurlencode($nome));
        header('Content-Length: ' . filesize($arquivo));
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($arquivo);
        @unlink($arquivo);
        exit;
    }
}
