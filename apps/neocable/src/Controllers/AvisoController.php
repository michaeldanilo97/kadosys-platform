<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Core\Router;
use Neo\Core\Setores;
use Neo\Models\Aviso;
use Neo\Models\LogOperacao;
use Neo\Models\Usuario;

/** Avisos: quem recebe ve o historico; quem tem equipe.avisos cria e acompanha. */
final class AvisoController extends Controller
{
    public function index(): void
    {
        $usuario = $this->usuario();
        $criar = $usuario->pode('equipe.avisos');
        $aba = $this->request->input('aba') === 'enviados' && $criar ? 'enviados' : 'recebidos';

        $this->pagina('equipe.avisos', 'Avisos', 'avisos', [
            'aba' => $aba,
            'criar' => $criar,
            'recebidos' => $aba === 'recebidos' ? Aviso::recebidos($usuario->id) : [],
            'enviados' => $aba === 'enviados' ? Aviso::enviados($usuario->ehGestor() ? null : $usuario->id) : [],
        ]);
    }

    public function novo(): void
    {
        $equipe = array_values(array_filter(Usuario::equipe(), fn ($p) => (int) $p['id'] !== $this->usuario()->id));
        $porSetor = [];

        foreach ($equipe as $p) {
            $porSetor[(string) ($p['setor'] ?? '')] = ($porSetor[(string) ($p['setor'] ?? '')] ?? 0) + 1;
        }

        $this->pagina('equipe.aviso-form', 'Novo aviso', 'avisos', ['equipe' => $equipe, 'porSetor' => $porSetor, 'form' => $this->dadosDevolvidos()]);
    }

    public function criar(): void
    {
        $usuario = $this->usuario();
        $form = [];

        foreach (['titulo', 'mensagem', 'nivel', 'publico', 'link', 'inicio', 'fim', 'enviar_email', 'na_tv', 'setores', 'usuarios'] as $c) {
            $form[$c] = $this->request->input($c);
        }

        $texto = fn (string $c, int $max) => mb_substr(trim((string) ($this->request->input($c, '') ?? '')), 0, $max);
        $nivel = (string) $this->request->input('nivel', 'importante');
        $publico = (string) $this->request->input('publico', 'setores');
        $setores = array_values(array_filter((array) $this->request->input('setores', []), static fn ($s) => is_string($s) && Setores::existe($s)));
        $usuarios = array_values(array_filter(array_map('intval', (array) $this->request->input('usuarios', []))));
        $link = $texto('link', 500);

        $d = [
            'titulo' => $texto('titulo', 150),
            'mensagem' => $texto('mensagem', 4000),
            'nivel' => isset(Aviso::NIVEIS[$nivel]) ? $nivel : 'importante',
            'link' => $link === '' ? null : $link,
            'para_todos' => $publico === 'todos',
            'enviar_email' => $this->request->input('enviar_email') === '1',
            'na_tv' => $this->request->input('na_tv') === '1' && $usuario->pode('marketing.tv'),
            'inicio' => $this->dataHora($texto('inicio', 20)) ?? date('Y-m-d H:i:s'),
            'fim' => $this->dataHora($texto('fim', 20)),
        ];

        $erro = match (true) {
            $d['titulo'] === '' => 'Escreva o título do aviso.',
            $d['mensagem'] === '' => 'Escreva a mensagem.',
            $d['link'] !== null && !preg_match('~^(https?://|/(?!/))~', $d['link']) => 'O link precisa começar com https:// ou com / (página do sistema).',
            $publico === 'setores' && $setores === [] => 'Escolha pelo menos um setor.',
            $publico === 'pessoas' && $usuarios === [] => 'Escolha pelo menos uma pessoa.',
            !in_array($publico, ['todos', 'setores', 'pessoas', 'misto'], true) => 'Escolha para quem enviar.',
            $publico === 'misto' && $setores === [] && $usuarios === [] => 'Escolha setores ou pessoas.',
            $d['fim'] !== null && $d['fim'] <= $d['inicio'] => 'O fim precisa ser depois do início.',
            default => null,
        };

        if ($erro !== null) {
            $this->voltarComErro($erro, '/equipe/avisos/novo', array_filter($form, static fn ($v) => $v !== null));
        }

        $id = Aviso::criar($d, $publico === 'pessoas' ? [] : $setores, $publico === 'setores' ? [] : $usuarios, $usuario->id);
        LogOperacao::registrar($usuario->id, 'aviso_criado', '#' . $id, ['publico' => $publico, 'setores' => $setores, 'usuarios' => count($usuarios), 'nivel' => $d['nivel']], $this->ip());
        $total = count(Aviso::destinatarios($id));
        $this->sucesso($d['inicio'] > date('Y-m-d H:i:s')
            ? 'Aviso agendado para ' . date('d/m H:i', (int) strtotime($d['inicio'])) . ' (' . $total . ' pessoa(s)).'
            : 'Aviso disparado para ' . $total . ' pessoa(s). Aparece na tela de cada uma em segundos.');
        $this->redirect('/equipe/avisos/' . $id);
    }

    public function ver(string $id): void
    {
        $usuario = $this->usuario();
        $a = $this->aviso($id);

        if (!Aviso::podeVer($a, $usuario)) {
            Router::erro(404, 'Aviso não encontrado', 'Este aviso não existe ou não foi enviado para você.', $this->config);
        }

        $acompanhar = Aviso::podeAcompanhar($a, $usuario);
        $this->pagina('equipe.aviso', $a['titulo'], 'avisos', [
            'a' => $a,
            'acompanhar' => $acompanhar,
            'destinatarios' => $acompanhar ? Aviso::destinatarios((int) $a['id']) : [],
        ]);
    }

    /** "Entendi" (vem do alerta na tela via fetch, ou do formulario da pagina). */
    public function confirmar(string $id): void
    {
        $ok = ctype_digit($id) && Aviso::confirmar((int) $id, $this->usuario()->id);

        if (str_contains((string) ($this->request->server['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => $ok]);
            exit;
        }

        $this->redirect('/equipe/avisos/' . (int) $id);
    }

    public function cancelar(string $id): void
    {
        $usuario = $this->usuario();
        $a = $this->aviso($id);

        if (!Aviso::podeAcompanhar($a, $usuario)) {
            Router::erro(403, 'Sem permissão', 'Só quem criou o aviso (ou o gestor) pode cancelar.', $this->config);
        }

        Aviso::cancelar((int) $a['id']);
        LogOperacao::registrar($usuario->id, 'aviso_cancelado', '#' . $a['id'], [], $this->ip());
        $this->sucesso('Aviso cancelado: saiu da tela de quem ainda não tinha confirmado.');
        $this->redirect('/equipe/avisos/' . $a['id']);
    }

    private function aviso(string $id): array
    {
        $a = ctype_digit($id) ? Aviso::buscar((int) $id) : null;

        if ($a === null) {
            Router::erro(404, 'Aviso não encontrado', 'Este aviso não existe.', $this->config);
        }

        return $a;
    }

    private function dataHora(string $valor): ?string
    {
        if ($valor === '') {
            return null;
        }

        $d = \DateTime::createFromFormat('!Y-m-d\TH:i', $valor);

        return $d === false || (int) $d->format('Y') < 2000 ? null : $d->format('Y-m-d H:i:00');
    }
}
