<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\MktArquivos;
use Neo\Core\Router;
use Neo\Models\MktMaterial;

/** Equipe > Arquivos: o que o marketing liberou para o setor de cada pessoa. */
final class ArquivosController extends Controller
{
    public function index(): void
    {
        $usuario = $this->usuario();
        $busca = mb_substr(trim((string) $this->request->input('busca', '')), 0, 80);

        $this->pagina('equipe.arquivos', 'Arquivos', 'arquivos', [
            'arquivos' => MktMaterial::paraSetor($usuario, $busca),
            'busca' => $busca,
            'destaque' => (int) $this->request->input('destaque', 0),
            'semSetor' => !$usuario->ehGestor() && !$usuario->pode('marketing.gerenciar') && !\Neo\Core\Setores::existe($usuario->setor),
        ]);
    }

    public function baixar(string $id): void
    {
        $usuario = $this->usuario();
        $m = $this->liberado($id);

        if ($m['arquivo'] === null) {
            if ($m['link_externo'] !== null) {
                header('Location: ' . $m['link_externo']);
                exit;
            }

            Router::erro(404, 'Sem arquivo', 'Este material não tem arquivo.', $this->config);
        }

        $ver = $this->request->input('ver') === '1';

        if (!$ver) {
            MktMaterial::evento($m['id'], 'baixou', $usuario->id);
        }

        MktArquivos::enviar((string) $m['arquivo'], (string) $m['mime'], (string) $m['nome_original'], $ver);
    }

    public function previa(string $id): void
    {
        $m = $this->liberado($id);

        if ($m['previa'] === null) {
            http_response_code(404);
            exit;
        }

        MktArquivos::enviar((string) $m['previa'], 'image/jpeg', 'previa.jpg', true);
    }

    private function liberado(string $id): array
    {
        $m = ctype_digit($id) ? MktMaterial::buscar((int) $id) : null;

        if ($m === null || !MktMaterial::liberadoPara($m, $this->usuario())) {
            Router::erro(404, 'Arquivo não encontrado', 'Este arquivo não existe ou não foi liberado para o seu setor.', $this->config);
        }

        return $m;
    }
}
