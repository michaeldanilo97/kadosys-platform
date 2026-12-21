<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\MktArquivos;
use Neo\Core\Router;
use Neo\Models\Concessionaria;

/** Padroes de construcao das concessionarias: consulta (comercial) e cadastro (gestor). */
final class ConcessionariaController extends Controller
{
    private const MAXIMO_PDF = 40 * 1024 * 1024;

    public function index(): void
    {
        $q = mb_substr(trim((string) $this->request->input('q', '')), 0, 80);
        $podeEditar = $this->usuario()->pode('comercial.produtos.editar');

        $this->pagina('concessionarias.index', 'Padrões das concessionárias', 'concessionarias', [
            'q' => $q,
            'lista' => Concessionaria::lista($q, $podeEditar),
            'podeEditar' => $podeEditar,
        ]);
    }

    public function ver(string $id): void
    {
        $c = $this->carregar($id);
        $podeEditar = $this->usuario()->pode('comercial.produtos.editar');

        if (!$c['ativo'] && !$podeEditar) {
            Router::erro(404, 'Concessionária não encontrada', 'Esta concessionária não está disponível.', $this->config);
        }

        $this->pagina('concessionarias.ver', $c['nome'], 'concessionarias', [
            'c' => $c,
            'padroes' => Concessionaria::padroes((int) $c['id']),
            'podeEditar' => $podeEditar,
            'editarPadrao' => ctype_digit((string) $this->request->input('padrao', '')) ? Concessionaria::padrao((int) $this->request->input('padrao')) : null,
            'devolvido' => $this->dadosDevolvidos(),
        ]);
    }

    public function novo(): void
    {
        $this->pagina('concessionarias.form', 'Nova concessionária', 'concessionarias', ['c' => $this->dadosDevolvidos() ?? ['ativo' => 1, 'homologacao' => 'nao_informado'], 'id' => null]);
    }

    public function editar(string $id): void
    {
        $c = $this->carregar($id);
        $this->pagina('concessionarias.form', 'Editar ' . $c['nome'], 'concessionarias', ['c' => $this->dadosDevolvidos() ?? $c, 'id' => (int) $c['id']]);
    }

    public function criar(): void
    {
        $this->gravar(null);
    }

    public function atualizar(string $id): void
    {
        $this->gravar((int) $this->carregar($id)['id']);
    }

    private function gravar(?int $id): void
    {
        $dados = $this->request->body;

        try {
            $novo = Concessionaria::salvar($dados, $id, $this->usuario()->id);
        } catch (\InvalidArgumentException $e) {
            $this->voltarComErro($e->getMessage(), $id === null ? '/comercial/concessionarias/nova' : '/comercial/concessionarias/' . $id . '/editar', $dados);
        }

        $this->sucesso('Concessionária salva.');
        $this->redirect('/comercial/concessionarias/' . $novo);
    }

    public function excluir(string $id): void
    {
        $c = $this->carregar($id);
        MktArquivos::apagar(...Concessionaria::excluir((int) $c['id'], $this->usuario()->id));
        $this->sucesso('Concessionária "' . $c['nome'] . '" excluída com os padrões dela.');
        $this->redirect('/comercial/concessionarias');
    }

    public function salvarPadrao(string $id, ?string $padraoId = null): void
    {
        $c = $this->carregar($id);
        $voltar = '/comercial/concessionarias/' . $c['id'];
        $pid = null;

        if ($padraoId !== null) {
            $p = ctype_digit($padraoId) ? Concessionaria::padrao((int) $padraoId) : null;

            if ($p === null || (int) $p['concessionaria_id'] !== (int) $c['id']) {
                Router::erro(404, 'Padrão não encontrado', 'Este padrão não existe.', $this->config);
            }

            $pid = (int) $p['id'];
        }

        $salvo = null;
        $f = $this->request->file('arquivo');

        try {
            if ($f !== null) {
                if (mb_strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)) !== 'pdf') {
                    throw new \InvalidArgumentException('Envie a norma em PDF.');
                }

                if ((int) ($f['size'] ?? 0) > self::MAXIMO_PDF) {
                    throw new \InvalidArgumentException('PDF maior que ' . intdiv(self::MAXIMO_PDF, 1048576) . ' MB.');
                }

                $salvo = MktArquivos::salvar($f);
            }

            $r = Concessionaria::salvarPadrao((int) $c['id'], $this->request->body, $salvo, $pid, $this->usuario()->id);
        } catch (\InvalidArgumentException $e) {
            if ($salvo !== null) {
                MktArquivos::apagar($salvo['arquivo']);
            }

            $this->voltarComErro($e->getMessage(), $voltar . ($pid ? '?padrao=' . $pid : '') . '#padrao-form');
        }

        MktArquivos::apagar($r['antigo']);
        $this->sucesso('Padrão salvo.');
        $this->redirect($voltar . '#padrao-' . $r['id']);
    }

    public function excluirPadrao(string $id, string $padraoId): void
    {
        $c = $this->carregar($id);
        $p = ctype_digit($padraoId) ? Concessionaria::padrao((int) $padraoId) : null;

        if ($p !== null && (int) $p['concessionaria_id'] === (int) $c['id']) {
            MktArquivos::apagar(Concessionaria::excluirPadrao((int) $p['id'], $this->usuario()->id));
            $this->sucesso('Padrão excluído.');
        }

        $this->redirect('/comercial/concessionarias/' . $c['id']);
    }

    public function arquivo(string $id, string $padraoId): void
    {
        $c = $this->carregar($id);
        $p = ctype_digit($padraoId) ? Concessionaria::padrao((int) $padraoId) : null;

        if ($p === null || (int) $p['concessionaria_id'] !== (int) $c['id'] || $p['arquivo'] === null
            || (!$c['ativo'] && !$this->usuario()->pode('comercial.produtos.editar'))) {
            Router::erro(404, 'Arquivo não encontrado', 'Este padrão não tem PDF.', $this->config);
        }

        MktArquivos::enviar((string) $p['arquivo'], 'application/pdf', (string) $p['arquivo_nome'], $this->request->input('ver') === '1');
    }

    private function carregar(string $id): array
    {
        $c = ctype_digit($id) ? Concessionaria::buscar((int) $id) : null;

        if ($c === null) {
            Router::erro(404, 'Concessionária não encontrada', 'Esta concessionária não existe.', $this->config);
        }

        return $c;
    }
}
