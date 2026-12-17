<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\ImportadorCadastroProdutos;
use Neo\Core\Router;
use Neo\Models\Alteracao;
use Neo\Models\Familia;
use Neo\Models\LogOperacao;
use Neo\Models\Produto;

/** Produtos (chave: Codigo UNO) e importacao do cadastro. */
final class ProdutoController extends Controller
{
    private const TAMANHO_MAXIMO = 20 * 1024 * 1024;

    public function index(): void
    {
        $filtros = [
            'q' => (string) $this->request->input('q', ''),
            'unidade' => (string) $this->request->input('unidade', ''),
            'familia' => (string) $this->request->input('familia', ''),
            'subgrupo' => (string) $this->request->input('subgrupo', ''),
            'subgrupo_02' => (string) $this->request->input('subgrupo_02', ''),
            'situacao' => (string) $this->request->input('situacao', ''),
        ];

        $this->pagina('produtos.index', 'Produtos e famílias', 'produtos', [
            'filtros' => $filtros,
            'resultado' => Produto::buscar($filtros, $this->paginaAtual()),
            'paginaAtual' => $this->paginaAtual(),
            'familias' => Familia::todas(),
            'resumo' => Produto::resumo(),
        ]);
    }

    public function novo(): void
    {
        $this->formulario(null);
    }

    public function criar(): void
    {
        $d = $this->dados(null);
        $id = Produto::criar($d, 'manual', $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'produto_criado', 'produto:' . $id, ['codigo_uno' => $d['codigo_uno']], $this->ip());
        $this->sucesso('Produto ' . $d['codigo_uno'] . ' cadastrado.');
        $this->redirect('/comercial/produtos/' . $id);
    }

    public function ver(string $id): void
    {
        $produto = $this->buscar($id);
        $this->pagina('produtos.ver', $produto['codigo_uno'], 'produtos', [
            'produto' => $produto,
            'foto' => $produto['familia_id'] !== null ? Familia::fotoDe(['id' => $produto['familia_id'], 'subgrupo' => $produto['subgrupo'], 'subgrupo_02' => $produto['subgrupo_02']]) : null,
            'alteracoes' => Alteracao::de('produto', (int) $produto['id'], 50),
            'familias' => array_column(array_map(static fn ($f) => ['id' => $f['id'], 'nome' => Familia::nome($f)], Familia::todas()), 'nome', 'id'),
            'podeExcluir' => Produto::podeExcluir((int) $produto['id']),
            'precos' => $this->usuario()->pode('comercial.tabelas.ver') ? \Neo\Models\TabelaPreco::historicoProduto($produto['codigo_uno']) : null,
        ]);
    }

    public function editar(string $id): void
    {
        $this->formulario($this->buscar($id));
    }

    public function atualizar(string $id): void
    {
        $produto = $this->buscar($id);
        $d = $this->dados($produto);
        $campos = Produto::atualizar($produto, $d, 'manual', $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'produto_alterado', 'produto:' . $produto['id'], ['campos_alterados' => $campos], $this->ip());
        $this->sucesso($campos > 0 ? 'Produto atualizado (' . $campos . ' campo' . ($campos > 1 ? 's' : '') . ').' : 'Nada foi alterado.');
        $this->redirect('/comercial/produtos/' . $produto['id']);
    }

    public function excluir(string $id): void
    {
        $produto = $this->buscar($id);

        if (!Produto::podeExcluir((int) $produto['id'])) {
            $this->voltarComErro('Este produto aparece em pedidos, notas ou tabelas de preços: desative-o em vez de excluir.', '/comercial/produtos/' . $produto['id']);
        }

        Produto::excluir($produto, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'produto_excluido', 'produto:' . $produto['id'], ['codigo_uno' => $produto['codigo_uno']], $this->ip());
        $this->sucesso('Produto ' . $produto['codigo_uno'] . ' excluído.');
        // Excluido a partir da pagina da familia: volta para ela.
        $voltar = (string) $this->request->input('voltar', '');
        $this->redirect(preg_match('#^/comercial/familias/\d+$#', $voltar) ? $voltar : '/comercial/produtos');
    }

    // --- importacao do cadastro -------------------------------------------

    public function importar(): void
    {
        $this->pagina('produtos.importar', 'Importar cadastro de produtos', 'produtos', [
            'historico' => ImportadorCadastroProdutos::historico(),
        ]);
    }

    public function analisar(): void
    {
        $arquivo = $this->request->file('arquivo');

        if ($arquivo === null || $arquivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'])) {
            $this->voltarComErro('Escolha o arquivo da tabela de produtos (.xlsx ou .csv).', '/comercial/produtos/importar');
        }

        if ($arquivo['size'] > self::TAMANHO_MAXIMO) {
            $this->voltarComErro('Arquivo maior que 20 MB.', '/comercial/produtos/importar');
        }

        try {
            $analise = ImportadorCadastroProdutos::analisar($arquivo['tmp_name'], (string) $arquivo['name']);
        } catch (\InvalidArgumentException $e) {
            $this->voltarComErro($e->getMessage(), '/comercial/produtos/importar');
        }

        if ($analise['erro_estrutura'] !== null) {
            LogOperacao::registrar($this->usuario()->id, 'importacao_cadastro_produtos_recusada', null, ['arquivo' => $analise['arquivo'], 'motivo' => $analise['erro_estrutura']], $this->ip());
            $this->voltarComErro($analise['erro_estrutura'], '/comercial/produtos/importar');
        }

        $token = ImportadorCadastroProdutos::guardar($analise, $this->usuario()->id);
        $this->redirect('/comercial/produtos/importar/' . $token);
    }

    public function previa(string $token): void
    {
        $analise = $this->analiseDoUsuario($token);
        // Compara de novo: o banco pode ter mudado desde o envio.
        $analise = array_merge($analise, ImportadorCadastroProdutos::comparar($analise['produtos']));

        $this->pagina('produtos.previa', 'Prévia da importação', 'produtos', [
            'token' => $token,
            'analise' => $analise,
            'anterior' => ImportadorCadastroProdutos::importadoAntes($analise['hash']),
        ]);
    }

    public function confirmar(string $token): void
    {
        $analise = $this->analiseDoUsuario($token);
        $atualizar = (string) $this->request->input('atualizar_alterados', '') === '1';

        try {
            $totais = ImportadorCadastroProdutos::aplicar($analise, $atualizar, $this->usuario()->id, $this->ip());
        } catch (\RuntimeException $e) {
            $this->voltarComErro($e->getMessage(), '/comercial/produtos/importar/' . $token);
        }

        ImportadorCadastroProdutos::descartar($token);
        $this->sucesso(sprintf('Importação concluída: %d produto(s) novo(s), %d atualizado(s), %d sem alteração.', $totais['novos'], $totais['atualizados'], $totais['iguais']));
        $this->redirect('/comercial/produtos/importar');
    }

    public function cancelar(string $token): void
    {
        $this->analiseDoUsuario($token);
        ImportadorCadastroProdutos::descartar($token);
        $this->sucesso('Importação cancelada. Nada foi gravado.');
        $this->redirect('/comercial/produtos/importar');
    }

    private function analiseDoUsuario(string $token): array
    {
        $analise = ImportadorCadastroProdutos::carregar($token);

        if ($analise === null || (int) ($analise['usuario_id'] ?? 0) !== $this->usuario()->id) {
            $this->voltarComErro('Esta prévia expirou ou já foi usada. Envie o arquivo de novo.', '/comercial/produtos/importar');
        }

        return $analise;
    }

    // --- formulario ---------------------------------------------------------

    private function formulario(?array $produto): void
    {
        $this->pagina('produtos.form', $produto === null ? 'Novo produto' : 'Editar produto', 'produtos', [
            'produto' => $produto,
            'valores' => $this->dadosDevolvidos() ?? ($produto ?? ['ativo' => 1]),
            'familias' => Familia::todas(),
        ]);
    }

    private function dados(?array $atual): array
    {
        $txt = fn (string $c): string => trim(preg_replace('/\s+/u', ' ', (string) $this->request->input($c, '')) ?? '');
        $bruto = [
            'codigo_uno' => $txt('codigo_uno'), 'descricao_tecnica' => $txt('descricao_tecnica'), 'descricao_comercial' => $txt('descricao_comercial'),
            'unidade' => mb_strtoupper($txt('unidade')), 'tabela_preco_grupo' => $txt('tabela_preco_grupo'), 'secao' => $txt('secao'), 'familia_id' => $txt('familia_id'),
            'ativo' => (string) $this->request->input('ativo', '1') === '1' ? 1 : 0,
        ];
        $voltar = $atual === null ? '/comercial/produtos/novo' : '/comercial/produtos/' . $atual['id'] . '/editar';
        $erro = fn (string $m) => $this->voltarComErro($m, $voltar, $bruto);

        if ($bruto['codigo_uno'] === '' || mb_strlen($bruto['codigo_uno']) > 40) {
            $erro('Informe o Código UNO do produto (até 40 caracteres).');
        }

        $existente = Produto::idPorCodigo($bruto['codigo_uno']);

        if ($existente !== null && ($atual === null || $existente !== (int) $atual['id'])) {
            $erro('Já existe um produto com o Código UNO ' . $bruto['codigo_uno'] . '.');
        }

        if (!isset(Produto::UNIDADES[$bruto['unidade']])) {
            $erro('Escolha a unidade: MT ou KG.');
        }

        if (mb_strlen($bruto['descricao_tecnica']) > 500 || mb_strlen($bruto['descricao_comercial']) > 500 || mb_strlen($bruto['tabela_preco_grupo']) > 160 || mb_strlen($bruto['secao']) > 60) {
            $erro('Descrições até 500 caracteres e agrupamento até 160.');
        }

        $familiaId = null;

        if ($bruto['familia_id'] !== '') {
            if (!ctype_digit($bruto['familia_id']) || Familia::find((int) $bruto['familia_id']) === null) {
                $erro('Família inválida.');
            }

            $familiaId = (int) $bruto['familia_id'];
        }

        // Unidade de produto com historico: a troca muda a validacao das quantidades.
        return [
            'codigo_uno' => $bruto['codigo_uno'],
            'descricao_tecnica' => $bruto['descricao_tecnica'] !== '' ? $bruto['descricao_tecnica'] : null,
            'descricao_comercial' => $bruto['descricao_comercial'] !== '' ? $bruto['descricao_comercial'] : null,
            'unidade' => $bruto['unidade'],
            'tabela_preco_grupo' => $bruto['tabela_preco_grupo'] !== '' ? $bruto['tabela_preco_grupo'] : null,
            'secao' => $bruto['secao'] !== '' ? $bruto['secao'] : null,
            'familia_id' => $familiaId,
            'ativo' => (bool) $bruto['ativo'],
        ];
    }

    private function buscar(string $id): array
    {
        $produto = ctype_digit($id) ? Produto::find((int) $id) : null;

        if ($produto === null) {
            Router::erro(404, 'Produto não encontrado', 'Este produto não existe.', $this->config);
        }

        return $produto;
    }
}
