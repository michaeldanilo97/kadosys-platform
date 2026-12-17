<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Router;
use Neo\Models\Alteracao;
use Neo\Models\Cliente;
use Neo\Models\GrupoEconomico;
use Neo\Models\LogOperacao;

/** Grupos economicos e associacao de clientes. */
final class GrupoController extends Controller
{
    public function index(): void
    {
        $this->pagina('grupos.index', 'Grupos econômicos', 'grupos', ['grupos' => GrupoEconomico::todos()]);
    }

    public function criar(): void
    {
        $nome = $this->nome();
        $id = GrupoEconomico::criar($nome, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'grupo_criado', 'grupo:' . $id, ['nome' => $nome], $this->ip());
        $this->sucesso('Grupo "' . $nome . '" criado. Agora associe os clientes.');
        $this->redirect('/comercial/grupos/' . $id);
    }

    public function ver(string $id): void
    {
        $grupo = $this->buscar($id);
        $semGrupo = Cliente::buscar(['grupo' => 'sem'], 1, 500)['itens'];
        $outros = array_filter(Cliente::buscar([], 1, 2000)['itens'], static fn ($c) => $c['grupo_economico_id'] !== null && (int) $c['grupo_economico_id'] !== (int) $grupo['id']);

        $this->pagina('grupos.ver', $grupo['nome'], 'grupos', [
            'grupo' => $grupo,
            'clientes' => Cliente::doGrupo((int) $grupo['id']),
            'semGrupo' => $semGrupo,
            'outros' => array_values($outros),
            'podeExcluir' => GrupoEconomico::podeExcluir((int) $grupo['id']),
            'alteracoes' => Alteracao::de('grupo', (int) $grupo['id'], 30),
        ]);
    }

    public function atualizar(string $id): void
    {
        $grupo = $this->buscar($id);
        $nome = $this->nome((int) $grupo['id']);
        $ativo = (string) $this->request->input('ativo', '1') === '1';
        GrupoEconomico::atualizar($grupo, $nome, $ativo, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'grupo_alterado', 'grupo:' . $grupo['id'], ['nome' => $nome, 'ativo' => $ativo], $this->ip());
        $this->sucesso('Grupo atualizado.');
        $this->redirect('/comercial/grupos/' . $grupo['id']);
    }

    public function excluir(string $id): void
    {
        $grupo = $this->buscar($id);

        if (!GrupoEconomico::podeExcluir((int) $grupo['id'])) {
            $this->voltarComErro('Este grupo já teve clientes associados: para preservar o histórico, desative-o em vez de excluir.', '/comercial/grupos/' . $grupo['id']);
        }

        GrupoEconomico::excluir($grupo, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'grupo_excluido', 'grupo:' . $grupo['id'], ['nome' => $grupo['nome']], $this->ip());
        $this->sucesso('Grupo excluído.');
        $this->redirect('/comercial/grupos');
    }

    /** Associa um cliente ao grupo (troca de grupo fica no historico). */
    public function associar(string $id): void
    {
        $grupo = $this->buscar($id);
        $this->trocarGrupo((string) $this->request->input('cliente_id', ''), (int) $grupo['id'], '/comercial/grupos/' . $grupo['id']);
    }

    public function desassociar(string $id): void
    {
        $grupo = $this->buscar($id);
        $this->trocarGrupo((string) $this->request->input('cliente_id', ''), null, '/comercial/grupos/' . $grupo['id']);
    }

    private function trocarGrupo(string $clienteId, ?int $grupoId, string $voltar): never
    {
        $cliente = ctype_digit($clienteId) ? Cliente::find((int) $clienteId) : null;

        if ($cliente === null) {
            $this->voltarComErro('Escolha um cliente.', $voltar);
        }

        if ($grupoId !== null) {
            $grupo = GrupoEconomico::find($grupoId);

            if ($grupo === null || !$grupo['ativo']) {
                $this->voltarComErro('Grupo inativo: ative-o antes de associar clientes.', $voltar);
            }
        }

        $novo = $cliente;
        $novo['grupo_economico_id'] = $grupoId;
        Cliente::atualizar($cliente, $novo, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, $grupoId === null ? 'cliente_removido_do_grupo' : 'cliente_associado_ao_grupo', 'cliente:' . $cliente['id'], [
            'grupo_anterior' => $cliente['grupo_economico_id'], 'grupo_novo' => $grupoId,
        ], $this->ip());
        $this->sucesso($grupoId === null ? 'Cliente retirado do grupo.' : 'Cliente associado ao grupo.');
        $this->redirect($voltar);
    }

    private function nome(?int $ignorarId = null): string
    {
        $nome = trim(preg_replace('/\s+/u', ' ', (string) $this->request->input('nome', '')) ?? '');
        $voltar = $ignorarId !== null ? '/comercial/grupos/' . $ignorarId : '/comercial/grupos';

        if ($nome === '' || mb_strlen($nome) > 120) {
            $this->voltarComErro('Informe o nome do grupo (até 120 caracteres).', $voltar);
        }

        $existente = GrupoEconomico::idPorNome($nome);

        if ($existente !== null && $existente !== $ignorarId) {
            $this->voltarComErro('Já existe um grupo com este nome.', $voltar);
        }

        return $nome;
    }

    private function buscar(string $id): array
    {
        $grupo = ctype_digit($id) ? GrupoEconomico::find((int) $id) : null;

        if ($grupo === null) {
            Router::erro(404, 'Grupo não encontrado', 'Este grupo econômico não existe.', $this->config);
        }

        return $grupo;
    }
}
