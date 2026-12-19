<?php

declare(strict_types=1);

namespace Neo\Controllers;

use Neo\Core\Controller;
use Neo\Models\LogOperacao;
use Neo\Models\ResumoSemanal;

/** Resumo semanal por e-mail (so gestor): configuracao, previa e envio manual. */
final class ResumoController extends Controller
{
    public function mostrar(): void
    {
        $dados = ResumoSemanal::dados();

        $this->pagina('resumo.index', 'Resumo semanal', 'resumo', [
            'cfg' => ResumoSemanal::config(),
            'destinos' => ResumoSemanal::destinatarios(),
            'dados' => $dados,
            'previa' => ResumoSemanal::html($dados, $this->urlAbsoluta('/')),
            'script' => dirname(__DIR__, 2) . '/bin/resumo-semanal.php',
        ]);
    }

    public function salvar(): void
    {
        $texto = trim((string) $this->request->input('destinatarios', ''));
        $emails = ResumoSemanal::listaEmails($texto);
        $invalidos = array_values(array_filter(preg_split('/[\s,;]+/', mb_strtolower($texto)) ?: [], static fn (string $e) => $e !== '' && !filter_var($e, FILTER_VALIDATE_EMAIL)));

        if ($invalidos !== []) {
            $this->voltarComErro('E-mail inválido: ' . implode(', ', array_slice($invalidos, 0, 3)) . '.', '/resumo-semanal');
        }

        if (strlen(implode(', ', $emails)) > 190) {
            $this->voltarComErro('Lista de e-mails longa demais (até 190 caracteres). Deixe em branco para enviar a todos os gestores ativos.', '/resumo-semanal');
        }

        $ativo = $this->request->input('ativo', '') === '1';
        ResumoSemanal::salvarConfig($ativo, $emails, $this->usuario()->id);
        LogOperacao::registrar($this->usuario()->id, 'resumo_semanal_config', null, ['ativo' => $ativo, 'destinatarios' => count($emails)], $this->ip());
        $this->sucesso('Configuração do resumo semanal salva.');
        $this->redirect('/resumo-semanal');
    }

    public function enviar(): void
    {
        $usuario = $this->usuario();
        $paraMim = $this->request->input('para', '') === 'mim';

        if ($paraMim && ($usuario->email ?? '') === '') {
            $this->voltarComErro('Seu usuário não tem e-mail cadastrado.', '/resumo-semanal');
        }

        $r = ResumoSemanal::enviar($this->urlAbsoluta('/'), $paraMim ? [['email' => (string) $usuario->email, 'nome' => $usuario->nome]] : null);
        LogOperacao::registrar($usuario->id, 'resumo_semanal_envio', null, ['para' => $paraMim ? 'mim' : 'todos', 'enviados' => $r['enviados'], 'falhas' => count($r['falhas'])], $this->ip());

        if ($r['motivo'] !== null) {
            $this->voltarComErro($r['motivo'], '/resumo-semanal');
        }

        if ($r['enviados'] === 0) {
            $this->voltarComErro('O servidor não aceitou o envio. Confira o remetente em config/mail.php (ou mail.local.php).', '/resumo-semanal');
        }

        $this->sucesso('Resumo enviado para ' . $r['enviados'] . ' destinatário(s)' . ($r['falhas'] !== [] ? '; falhou para ' . implode(', ', $r['falhas']) : '') . '.');
        $this->redirect('/resumo-semanal');
    }
}
