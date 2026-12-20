<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\MktArquivos;
use Neo\Core\Session;
use Neo\Models\MktLink;
use Neo\Models\MktMaterial;

/**
 * Pagina publica do material enviado ao cliente (/m/{token}), sem login.
 * Mostra so o material (sempre a versao atual) e o primeiro nome de quem
 * enviou. Conta a abertura sem guardar IP ou dado de quem abriu; robos de
 * pre-visualizacao (WhatsApp, e-mail) e o proprio vendedor nao contam.
 */
final class LinkPublicoController extends Controller
{
    public function ver(string $token): void
    {
        [$link, $m] = $this->resolver($token);

        if ($m === null) {
            http_response_code(410);
            echo $this->view('marketing.publico', ['m' => null, 'link' => null, 'token' => $token, 'pageTitle' => 'Material indisponível - NeoCable']);

            return;
        }

        if ($this->contar($link)) {
            MktLink::registrarAbertura($link);
        }

        header('Cache-Control: private, no-store');
        echo $this->view('marketing.publico', [
            'm' => $m,
            'link' => $link,
            'token' => $token,
            'vendedor' => explode(' ', trim((string) $link['vendedor']))[0],
            'video' => MktMaterial::videoEmbutido($m['link_externo']),
            'urlPagina' => $this->urlAbsoluta('/m/' . $token),
            'pageTitle' => $m['titulo'] . ' - NeoCable',
        ]);
    }

    public function arquivo(string $token): void
    {
        [$link, $m] = $this->resolver($token);

        if ($m === null || $m['arquivo'] === null) {
            http_response_code(404);
            exit('Material indisponível.');
        }

        $ver = $this->request->input('ver') === '1';

        if (!$ver && $this->contar($link)) {
            MktLink::registrarDownload($link);
        }

        MktArquivos::enviar((string) $m['arquivo'], (string) $m['mime'], (string) $m['nome_original'], $ver);
    }

    public function previa(string $token): void
    {
        [, $m] = $this->resolver($token);

        if ($m === null || $m['previa'] === null) {
            http_response_code(404);
            exit;
        }

        MktArquivos::enviar((string) $m['previa'], 'image/jpeg', 'previa.jpg', true, true);
    }

    /** @return array{0:?array, 1:?array} link e material (null se indisponivel) */
    private function resolver(string $token): array
    {
        $link = MktLink::porToken($token);
        $m = $link !== null ? MktMaterial::buscar((int) $link['material_id']) : null;

        return $m !== null && MktMaterial::compartilhavel($m) ? [$link, $m] : [$link, null];
    }

    private function contar(array $link): bool
    {
        $agente = (string) ($this->request->server['HTTP_USER_AGENT'] ?? '');

        return !MktLink::ehRobo($agente) && (int) Session::get('_neo_usuario_id', 0) !== (int) $link['usuario_id'];
    }
}
