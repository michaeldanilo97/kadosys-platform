<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Session;
use Neo\Models\Assistente;
use Neo\Models\Usuario;

/**
 * Neozin: perguntas ao assistente (JSON) e tutorial do sistema. A conversa
 * guarda so o contexto da ultima resposta (para "e no ano passado?"), na
 * sessao do usuario.
 */
final class AssistenteController extends Controller
{
    private const CONTEXTO = 'neozin_contexto';

    public function perguntar(): void
    {
        $usuario = $this->usuario();

        if ($this->request->input('reiniciar') === '1') {
            Session::remove(self::CONTEXTO);
            $this->json(['ok' => true]);
        }

        $pergunta = $this->request->input('pergunta');
        $pergunta = is_string($pergunta) ? $pergunta : '';
        $contexto = Session::get(self::CONTEXTO, []);
        $resposta = (new Assistente($usuario))->responder($pergunta, is_array($contexto) ? $contexto : []);

        if ($resposta['contexto'] !== []) {
            Session::set(self::CONTEXTO, $resposta['contexto']);
        }

        unset($resposta['contexto']);
        $this->json($resposta);
    }

    public function tutorialVisto(): void
    {
        Usuario::marcarTutorialVisto($this->usuario()->id);
        $this->json(['ok' => true]);
    }

    private function json(array $dados): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
