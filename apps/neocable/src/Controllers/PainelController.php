<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Menu;
use Neo\Core\Noticias;
use Neo\Core\Router;

final class PainelController extends Controller
{
    /** Pagina inicial: o que o usuario pode acessar. */
    public function index(): void
    {
        $usuario = $this->usuario();
        $mes = null;

        // pulso do mes (mesmas regras do painel), so para quem ve o dashboard
        if ($usuario->pode('comercial.dashboard')) {
            $f = ['de' => date('Y-m-01'), 'ate' => date('Y-m-d')];
            $mes = [
                'vendas' => \Neo\Models\Indicadores::totais('vendas', $f),
                'faturamento' => \Neo\Models\Indicadores::totais('faturamento', $f),
                'regras' => ['vendas' => \Neo\Models\Indicadores::temRegra('vendas'), 'faturamento' => \Neo\Models\Indicadores::temRegra('faturamento')],
            ];
        }

        $ultimaImportacao = null;

        if ($usuario->pode('comercial.importar') || $usuario->pode('comercial.importacoes.ver')) {
            $ultimaImportacao = \Neo\Core\Database::connection()
                ->query("SELECT tipo, COALESCE(concluida_em, created_at) AS quando FROM importacoes WHERE status = 'concluida' ORDER BY COALESCE(concluida_em, created_at) DESC LIMIT 1")
                ->fetch() ?: null;
        }

        $this->pagina('painel.index', 'Início', 'inicio', [
            'modulos' => Menu::doUsuario($usuario),
            'mes' => $mes,
            'ultimaImportacao' => $ultimaImportacao,
            'campanhasMkt' => $usuario->pode('marketing.vitrine') ? \Neo\Models\MktCampanha::ativas($usuario->id, true) : [],
            'tutorialAuto' => !\Neo\Models\Usuario::viuTutorial($usuario->id),
        ]);
    }

    /** Paginas do Comercial ainda nao entregues: explicam o que vira e em qual fase. */
    public function modulo(string $chave): void
    {
        $item = Menu::item($chave);

        if ($item === null) {
            Router::erro(404, 'Página não encontrada', 'O endereço acessado não existe.', $this->config);
        }

        $this->pagina('modulos.em-construcao', $item['rotulo'], $chave, ['item' => $item]);
    }

    /** Noticias do segmento para a faixa do cabecalho (JSON, cache de 10 min no servidor). */
    public function noticias(): void
    {
        $dados = Noticias::ultimas();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-cache');
        echo json_encode([
            'atualizado' => $dados['atualizado'],
            'itens' => array_map(static fn (array $n): array => [
                'assunto' => $n['assunto'], 'rotulo' => $n['rotulo'], 'titulo' => $n['titulo'], 'fonte' => $n['fonte'], 'link' => $n['link'], 'data' => $n['data'],
            ], array_slice($dados['itens'], 0, 24)),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function logistica(): void
    {
        $this->pagina('modulos.logistica', 'Logística', 'logistica');
    }
}
