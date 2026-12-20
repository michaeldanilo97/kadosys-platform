<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Models\Chat;
use Neo\Models\Lembrete;
use Neo\Models\Tarefa;
use Neo\Models\Usuario;

/**
 * Pessoas da equipe e o "pulso" da tela: a cada poucos segundos a pagina
 * pergunta se ha mensagens novas, lembretes na hora ou tarefas recebidas.
 * O pulso nao conta como uso (nao segura a sessao aberta).
 */
final class EquipeController extends Controller
{
    public function pessoas(): void
    {
        $this->pagina('equipe.pessoas', 'Pessoas', 'pessoas', ['equipe' => Usuario::equipe()]);
    }

    public function pulso(): void
    {
        $usuario = $this->usuario();
        Usuario::marcarVisto($usuario->id);

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode([
            'chat' => Chat::totalNaoLidas($usuario->id),
            'tarefas' => Tarefa::contarAbertas($usuario->id),
            'lembretes' => array_map(static fn ($l) => $l + ['hora' => date('d/m H:i', (int) strtotime($l['quando']))], Lembrete::vencidosParaAvisar($usuario->id)),
            'novas_tarefas' => Tarefa::novasParaAvisar($usuario->id),
            'mencoes' => Chat::mencoesParaAvisar($usuario->id),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
