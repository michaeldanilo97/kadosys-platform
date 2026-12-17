<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Models\LogOperacao;
use Neo\Models\Usuario;

/** Minha conta: troca da propria senha. */
final class PerfilController extends Controller
{
    public function mostrar(): void
    {
        $this->pagina('perfil.senha', 'Minha conta', 'perfil');
    }

    public function trocarSenha(): void
    {
        $usuario = $this->usuario();

        if (!$usuario->verificarSenha((string) $this->request->input('senha_atual', ''))) {
            $this->falha('A senha atual está incorreta.');
            $this->redirect('/perfil');
        }

        $erro = AuthController::validarSenha((string) $this->request->input('senha', ''), (string) $this->request->input('senha_confirmacao', ''));

        if ($erro !== null) {
            $this->falha($erro);
            $this->redirect('/perfil');
        }

        Usuario::trocarSenha($usuario->id, (string) $this->request->input('senha'));
        LogOperacao::registrar($usuario->id, 'senha_alterada', null, [], $this->ip());
        $this->sucesso('Senha alterada.');
        $this->redirect('/perfil');
    }
}
