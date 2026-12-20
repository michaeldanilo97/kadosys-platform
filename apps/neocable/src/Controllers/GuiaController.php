<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\GuiaCenas;
use Neo\Core\Router;
use Neo\Models\GuiaCabos;
use Neo\Models\MktMaterial;

/** Guia de aplicacao dos cabos: busca, cenas interativas, desafio e vinculo das familias. */
final class GuiaController extends Controller
{
    public function index(): void
    {
        $q = mb_substr(trim((string) $this->request->input('q', '')), 0, 80);

        $this->pagina('guia.index', 'Guia de aplicação', 'guia', [
            'q' => $q,
            'resultado' => GuiaCabos::buscar($q),
            'porCena' => GuiaCabos::porCena(),
            'podeEditar' => $this->usuario()->pode('comercial.produtos.editar'),
        ]);
    }

    public function busca(): void
    {
        $q = mb_substr(trim((string) $this->request->input('q', '')), 0, 80);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(GuiaCabos::buscar($q), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function cena(string $id): void
    {
        if (!GuiaCenas::existe($id)) {
            Router::erro(404, 'Aplicação não encontrada', 'Esta aplicação não existe no guia.', $this->config);
        }

        $familias = GuiaCabos::porCena()[$id];
        $usuario = $this->usuario();

        $this->pagina('guia.cena', GuiaCenas::CENAS[$id]['titulo'], 'guia', [
            'id' => $id,
            'cena' => GuiaCenas::CENAS[$id],
            'familias' => $familias,
            'destaque' => (int) $this->request->input('familia', 0),
            'materiais' => $usuario->pode('marketing.vitrine') ? MktMaterial::paraFamilias(array_column($familias, 'id'), 4) : [],
        ]);
    }

    /** Miniatura da cena (SVG puro, com todos os estados ligados). */
    public function miniatura(string $id): void
    {
        if (!GuiaCenas::existe($id)) {
            http_response_code(404);
            exit;
        }

        header('Content-Type: image/svg+xml; charset=utf-8');
        header('Cache-Control: private, max-age=3600');
        $svg = $this->view('guia.partes-svg', ['cenaId' => $id, 'classes' => GuiaCenas::estadoFinal($id), 'rotuloSvg' => GuiaCenas::CENAS[$id]['titulo']]);
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/guia-cena.css');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . preg_replace('~(<svg[^>]*>)~', '$1<style>' . str_replace(']]>', '', $css) . '</style>', $svg, 1);
    }

    public function desafio(): void
    {
        $this->pagina('guia.desafio', 'Desafio do vendedor', 'guia', ['perguntas' => GuiaCenas::desafio()]);
    }

    public function familias(): void
    {
        $this->pagina('guia.familias', 'Vincular famílias ao guia', 'guia', ['familias' => GuiaCabos::familias()]);
    }

    public function salvarFamilias(): void
    {
        $dados = $this->request->input('familia', []);
        $total = GuiaCabos::salvar(is_array($dados) ? $dados : [], $this->usuario()->id);
        $this->sucesso($total . ' família(s) vinculada(s) ao guia.');
        $this->redirect('/comercial/guia/familias');
    }
}
