<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Models\Lembrete;
use Neo\Models\Tarefa;

/** Calendario do usuario: os lembretes dele e os prazos das tarefas em que e responsavel. */
final class CalendarioController extends Controller
{
    public function index(): void
    {
        $usuario = $this->usuario();
        $mes = (string) $this->request->input('mes', '');
        $mes = preg_match('/^(20\d\d)-(0[1-9]|1[0-2])$/', $mes) ? $mes : date('Y-m');
        $primeiro = new \DateTimeImmutable($mes . '-01');
        // grade de semanas completas (domingo a sabado)
        $inicio = $primeiro->modify('-' . (int) $primeiro->format('w') . ' days');
        $ultimo = $primeiro->modify('last day of this month');
        $fim = $ultimo->modify('+' . (6 - (int) $ultimo->format('w')) . ' days');
        $dias = [];

        foreach (Lembrete::periodo($usuario->id, $inicio->format('Y-m-d'), $fim->format('Y-m-d')) as $l) {
            $dias[substr($l['quando'], 0, 10)][] = ['tipo' => 'lembrete'] + $l;
        }

        foreach (Tarefa::prazos($usuario->id, $inicio->format('Y-m-d'), $fim->format('Y-m-d')) as $t) {
            $dias[substr($t['prazo'], 0, 10)][] = ['tipo' => 'prazo', 'quando' => $t['prazo']] + $t;
        }

        foreach ($dias as &$itens) {
            usort($itens, static fn ($a, $b) => strcmp($a['quando'], $b['quando']));
        }

        $dia = (string) $this->request->input('dia', '');
        $dia = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia) ? $dia : ($mes === date('Y-m') ? date('Y-m-d') : $primeiro->format('Y-m-d'));

        $this->pagina('equipe.calendario', 'Calendário', 'calendario', [
            'mes' => $mes,
            'primeiro' => $primeiro,
            'inicio' => $inicio,
            'fim' => $fim,
            'dias' => $dias,
            'dia' => $dia,
            'proximos' => Lembrete::proximos($usuario->id, 6),
            'editar' => ctype_digit((string) $this->request->input('editar', '')) ? Lembrete::doUsuario((int) $this->request->input('editar'), $usuario->id) : null,
        ]);
    }

    public function criar(): void
    {
        $usuario = $this->usuario();
        [$titulo, $quando, $notas, $voltar] = $this->dados();
        Lembrete::criar($usuario->id, $titulo, $quando, $notas);
        $this->sucesso('Lembrete criado para ' . date('d/m/Y \à\s H:i', (int) strtotime($quando)) . '.');
        $this->redirect($voltar);
    }

    public function atualizar(string $id): void
    {
        $usuario = $this->usuario();
        $l = $this->lembrete($id, $usuario->id);
        [$titulo, $quando, $notas, $voltar] = $this->dados();
        Lembrete::atualizar((int) $l['id'], $usuario->id, $titulo, $quando, $notas);
        $this->sucesso('Lembrete atualizado.');
        $this->redirect($voltar);
    }

    public function feito(string $id): void
    {
        $usuario = $this->usuario();
        $l = $this->lembrete($id, $usuario->id);
        Lembrete::marcarFeito((int) $l['id'], $usuario->id, !$l['feito']);
        $this->redirect($this->voltar(substr($l['quando'], 0, 10)));
    }

    public function excluir(string $id): void
    {
        $usuario = $this->usuario();
        $l = $this->lembrete($id, $usuario->id);
        Lembrete::excluir((int) $l['id'], $usuario->id);
        $this->sucesso('Lembrete excluído.');
        $this->redirect($this->voltar(substr($l['quando'], 0, 10)));
    }

    private function lembrete(string $id, int $usuarioId): array
    {
        $l = ctype_digit($id) ? Lembrete::doUsuario((int) $id, $usuarioId) : null;

        if ($l === null) {
            $this->voltarComErro('Lembrete não encontrado.', '/equipe/calendario');
        }

        return $l;
    }

    /** @return array{0:string, 1:string, 2:?string, 3:string} */
    private function dados(): array
    {
        $titulo = trim((string) $this->request->input('titulo', ''));
        $data = (string) $this->request->input('data', '');
        $hora = (string) $this->request->input('hora', '') ?: '09:00';
        $notas = trim((string) $this->request->input('notas', ''));
        $d = \DateTime::createFromFormat('!Y-m-d H:i', $data . ' ' . $hora);
        $voltar = $this->voltar($d !== false ? $d->format('Y-m-d') : '');

        if ($titulo === '' || mb_strlen($titulo) > 160) {
            $this->voltarComErro('Escreva o lembrete (até 160 caracteres).', $voltar);
        }

        if ($d === false || (int) $d->format('Y') < 2000 || (int) $d->format('Y') > 2100) {
            $this->voltarComErro('Escolha uma data e hora válidas.', $voltar);
        }

        return [$titulo, $d->format('Y-m-d H:i:00'), $notas === '' ? null : mb_substr($notas, 0, 1000), $voltar];
    }

    private function voltar(string $dia): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia) ? '/equipe/calendario?mes=' . substr($dia, 0, 7) . '&dia=' . $dia : '/equipe/calendario';
    }
}
