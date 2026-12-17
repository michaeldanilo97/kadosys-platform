<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Router;
use Neo\Models\Alteracao;
use Neo\Models\LogOperacao;
use Neo\Models\Pendencia;
use Neo\Models\Usuario;

/** Central de pendencias: consulta e tratamento (status, responsavel, justificativa). */
final class PendenciaController extends Controller
{
    public function index(): void
    {
        $filtros = [
            'tipo' => (string) $this->request->input('tipo', ''),
            'status' => (string) $this->request->input('status', 'abertas'),
            'q' => (string) $this->request->input('q', ''),
            'importacao' => (string) $this->request->input('importacao', ''),
            'responsavel' => (string) $this->request->input('responsavel', ''),
        ];

        $this->pagina('pendencias.index', 'Central de pendências', 'pendencias', [
            'filtros' => $filtros,
            'resultado' => Pendencia::buscar($filtros, $this->paginaAtual()),
            'paginaAtual' => $this->paginaAtual(),
            'contagem' => Pendencia::contagem(),
            'usuarios' => $this->usuariosAtivos(),
        ]);
    }

    public function ver(string $id): void
    {
        $p = $this->buscar($id);
        $this->pagina('pendencias.ver', 'Pendência #' . $p['id'], 'pendencias', [
            'p' => $p,
            'dados' => json_decode((string) $p['dados'], true),
            'alteracoes' => Alteracao::de('pendencia', (int) $p['id']),
            'usuarios' => $this->usuariosAtivos(),
        ]);
    }

    public function tratar(string $id): void
    {
        $p = $this->buscar($id);
        $voltar = '/comercial/pendencias/' . $p['id'];
        $status = (string) $this->request->input('status', '');
        $responsavel = (string) $this->request->input('responsavel_id', '');
        $justificativa = trim((string) $this->request->input('justificativa', ''));

        if (!isset(Pendencia::STATUS[$status])) {
            $this->voltarComErro('Escolha o status.', $voltar);
        }

        if ($responsavel !== '' && !isset($this->usuariosAtivos()[(int) $responsavel])) {
            $this->voltarComErro('Responsável inválido.', $voltar);
        }

        if ($status === 'descartado' && $justificativa === '') {
            $this->voltarComErro('Para descartar uma pendência, escreva a justificativa.', $voltar);
        }

        if (mb_strlen($justificativa) > 2000) {
            $this->voltarComErro('Justificativa com até 2.000 caracteres.', $voltar);
        }

        $n = Pendencia::tratar($p, $status, $responsavel !== '' ? (int) $responsavel : null, $justificativa !== '' ? $justificativa : null, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'pendencia_tratada', 'pendencia:' . $p['id'], ['status' => $status, 'campos_alterados' => $n], $this->ip());
        $this->sucesso($n > 0 ? 'Pendência atualizada.' : 'Nada foi alterado.');
        $this->redirect($voltar);
    }

    /** @return array<int, string> id => nome */
    private function usuariosAtivos(): array
    {
        $saida = [];

        foreach (Usuario::todos() as $u) {
            if ($u->ativo) {
                $saida[$u->id] = $u->nome;
            }
        }

        return $saida;
    }

    private function buscar(string $id): array
    {
        $p = ctype_digit($id) ? Pendencia::find((int) $id) : null;

        if ($p === null) {
            Router::erro(404, 'Pendência não encontrada', 'Esta pendência não existe.', $this->config);
        }

        return $p;
    }
}
