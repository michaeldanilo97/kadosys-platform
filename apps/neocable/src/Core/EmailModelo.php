<?php

declare(strict_types=1);

namespace Neo\Core;

/** Modelo simples dos e-mails de aviso (tarefas, lembretes, prazos, avisos da equipe). */
final class EmailModelo
{
    /**
     * @param string $selo  texto curto acima do titulo (ex.: "Nova tarefa")
     * @param array<int, string> $linhas paragrafos em texto puro (escapados aqui)
     */
    public static function html(string $selo, string $titulo, array $linhas, string $botao = '', string $url = '', string $cor = '#0D9488'): string
    {
        $e = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        $corpo = '';

        foreach ($linhas as $l) {
            if (trim($l) !== '') {
                $corpo .= '<p style="margin:0 0 12px;font-size:15px;line-height:1.55;color:#334155">' . nl2br($e($l)) . '</p>';
            }
        }

        $acao = $botao !== '' && $url !== ''
            ? '<p style="margin:20px 0 4px"><a href="' . $e($url) . '" style="display:inline-block;background:' . $e($cor) . ';color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:10px">' . $e($botao) . '</a></p>'
            : '';

        return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
            . '<body style="margin:0;padding:0;background:#EEF2F7;font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#0F172A">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EEF2F7"><tr><td align="center" style="padding:24px 12px">'
            . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:16px;overflow:hidden">'
            . '<tr><td style="height:6px;background:' . $e($cor) . '"></td></tr>'
            . '<tr><td style="padding:26px 28px">'
            . '<div style="font-size:12px;letter-spacing:.12em;text-transform:uppercase;font-weight:700;color:' . $e($cor) . '">' . $e($selo) . '</div>'
            . '<div style="font-size:21px;font-weight:800;color:#0F172A;margin:6px 0 16px">' . $e($titulo) . '</div>'
            . $corpo . $acao
            . '</td></tr>'
            . '<tr><td style="padding:14px 28px;background:#F8FAFC;font-size:12px;color:#64748B">NeoCable · e-mail automático. Para parar de receber lembretes e tarefas por e-mail, desmarque a opção em Meu perfil.</td></tr>'
            . '</table></td></tr></table></body></html>';
    }
}
