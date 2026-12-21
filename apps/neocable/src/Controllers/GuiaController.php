<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\CatalogoNeo;
use Neo\Core\Controller;
use Neo\Core\GuiaCategorias;
use Neo\Core\GuiaCenas;
use Neo\Core\Router;
use Neo\Models\Concessionaria;
use Neo\Models\GuiaCabos;
use Neo\Models\MktMaterial;

/**
 * Guia de aplicacao dos cabos: busca, ficha tecnica de cada produto (catalogo
 * Neocable), linhas, glossario, categorias de aplicacao (com animacao quando
 * existe), desafio e vinculo das familias.
 */
final class GuiaController extends Controller
{
    public function index(): void
    {
        $q = mb_substr(trim((string) $this->request->input('q', '')), 0, 80);

        $this->pagina('guia.index', 'Guia de aplicação', 'guia', [
            'q' => $q,
            'resultado' => GuiaCabos::buscar($q),
            'porCategoria' => GuiaCabos::porCategoria(),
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

    public function produto(string $id): void
    {
        $p = ctype_digit($id) ? GuiaCabos::produto((int) $id) : null;

        if ($p === null) {
            Router::erro(404, 'Produto não encontrado', 'Este produto não existe.', $this->config);
        }

        $usuario = $this->usuario();

        $this->pagina('guia.produto', $p['codigo'], 'guia', [
            'p' => $p,
            'linha' => $p['linha'] !== null ? CatalogoNeo::linha($p['linha']) : null,
            'padroes' => Concessionaria::padroesPara($p['linha'], $p['categoria']),
            'materiais' => $usuario->pode('marketing.vitrine') && $p['familia_id'] !== null ? MktMaterial::paraFamilias([$p['familia_id']], 4) : [],
            'podeEditar' => $usuario->pode('comercial.produtos.editar'),
        ]);
    }

    public function linha(string $slug): void
    {
        $linha = CatalogoNeo::linha($slug);

        if ($linha === null) {
            Router::erro(404, 'Linha não encontrada', 'Esta linha não está no catálogo.', $this->config);
        }

        $this->pagina('guia.linha', $linha['nome'], 'guia', [
            'linha' => $linha,
            'produtos' => GuiaCabos::produtosDaLinha($slug),
            'categorias' => GuiaCategorias::daLinha($slug),
            'padroes' => Concessionaria::padroesPara($slug, null),
        ]);
    }

    public function glossario(): void
    {
        $this->pagina('guia.glossario', 'Glossário do cabo', 'guia', ['termos' => CatalogoNeo::glossario()]);
    }

    /** Pagina da categoria de aplicacao; mostra a animacao quando a categoria tem uma. */
    public function categoria(string $id): void
    {
        if (!GuiaCategorias::existe($id)) {
            Router::erro(404, 'Aplicação não encontrada', 'Esta aplicação não existe no guia.', $this->config);
        }

        $cat = GuiaCategorias::CATEGORIAS[$id];
        $familias = GuiaCabos::porCategoria()[$id];
        $usuario = $this->usuario();

        $this->pagina('guia.cena', $cat['titulo'], 'guia', [
            'id' => $id,
            'categoria' => $cat,
            'cena' => $cat['cena'] !== null ? GuiaCenas::CENAS[$cat['cena']] : null,
            'familias' => $familias,
            'destaque' => (int) $this->request->input('familia', 0),
            'padroes' => Concessionaria::padroesPara(null, $id),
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
        $this->pagina('guia.familias', 'Categoria de aplicação das famílias', 'guia', ['familias' => GuiaCabos::familias()]);
    }

    public function salvarFamilias(): void
    {
        $dados = $this->request->input('familia', []);
        $total = GuiaCabos::salvar(is_array($dados) ? $dados : [], $this->usuario()->id);
        $this->sucesso($total . ' família(s) com categoria de aplicação.');
        $this->redirect('/comercial/guia/familias');
    }
}
