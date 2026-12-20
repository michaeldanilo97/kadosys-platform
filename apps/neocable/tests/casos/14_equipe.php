<?php

declare(strict_types=1);

use Neo\Controllers\ChatController;
use Neo\Models\Chat;
use Neo\Models\ChatReferencias;
use Neo\Models\Lembrete;
use Neo\Models\Tarefa;
use Neo\Models\Usuario;

// Equipe: tarefas, lembretes, bate-papo (acesso, mencoes, reacoes, referencias por permissao).

Teste::caso('tarefas: quem vê e quem altera', function (): void {
    $ana = Usuario::find(Fx::usuario('ana', []));
    $beto = Usuario::find(Fx::usuario('beto', []));
    $gestor = Usuario::find(Fx::$gestor);
    $id = Tarefa::criar(['titulo' => 'Enviar catálogo', 'descricao' => null, 'responsavel_id' => $beto->id, 'prazo' => '2026-12-23 17:00:00', 'prioridade' => 'alta'], $ana->id, '2026-12-22 09:00:00');
    $t = Tarefa::buscar($id);
    $carla = Usuario::find(Fx::usuario('carla', []));
    Teste::verdade(Tarefa::podeVer($t, $ana) && Tarefa::podeVer($t, $beto) && Tarefa::podeVer($t, $gestor), 'criador, responsável e gestor veem');
    Teste::verdade(!Tarefa::podeVer($t, $carla), 'outra pessoa não vê');
    Teste::verdade(Tarefa::podeEditar($t, $ana) && !Tarefa::podeEditar($t, $beto), 'só criador (ou gestor) edita');
    Teste::igual(1, count(Tarefa::lista($beto, 'minhas', 'abertas')), 'aparece para o responsável');
    Teste::igual(0, count(Tarefa::lista($carla, 'todas', 'todas')), 'não aparece para quem não participa');
    Teste::igual('2026-12-22 09:00:00', Fx::um('SELECT quando FROM lembretes WHERE tarefa_id = ? AND usuario_id = ?', [$id, $beto->id]), 'lembrete vai para o responsável');
    Teste::igual(1, count(Tarefa::novasParaAvisar($beto->id)), 'responsável é avisado uma vez');
    Teste::igual(0, count(Tarefa::novasParaAvisar($beto->id)), 'não repete o aviso');
});

Teste::caso('lembretes: aviso na hora, uma vez só, só do dono', function (): void {
    $ana = Fx::usuario('ana', []);
    $beto = Fx::usuario('beto', []);
    Lembrete::criar($ana, 'Ligar', date('Y-m-d H:i:s', time() - 60));
    Lembrete::criar($ana, 'Futuro', date('Y-m-d H:i:s', time() + 3600));
    Teste::igual(0, count(Lembrete::vencidosParaAvisar($beto)), 'não aparece para outra pessoa');
    $v = Lembrete::vencidosParaAvisar($ana);
    Teste::igual(['Ligar'], array_column($v, 'titulo'), 'só o vencido');
    Teste::igual([], Lembrete::vencidosParaAvisar($ana), 'avisado uma vez');
});

Teste::caso('bate-papo: acesso, não lidas, menções e reações', function (): void {
    $ana = Fx::usuario('ana', []);
    $beto = Fx::usuario('beto', []);
    $carla = Fx::usuario('carla', []);
    $d = Chat::direta($ana, $beto);
    Teste::igual($d, Chat::direta($beto, $ana), 'mesma conversa direta nos dois sentidos');
    Teste::verdade(!Chat::podeAcessar(Chat::conversa($d), $carla), 'terceiro não acessa conversa direta');
    Teste::verdade(Chat::podeAcessar(Chat::conversa(Chat::geralId()), $carla), 'todos acessam o Geral');

    $m = Chat::enviar($d, $ana, 'Oi @{u:' . $beto . '} e @{u:' . $carla . '}');
    Teste::igual(1, Chat::totalNaoLidas($beto), 'uma não lida para o Beto');
    Teste::igual(1, count(Chat::mencoesParaAvisar($beto)), 'Beto avisado da menção');
    Teste::igual([], Chat::mencoesParaAvisar($carla), 'Carla mencionada numa conversa que não vê: sem aviso');
    Chat::marcarLido($d, $beto, $m);
    Teste::igual(0, Chat::totalNaoLidas($beto), 'lida');
    Teste::igual($m, Chat::lidoPeloOutro($d, $ana), 'recibo de leitura para a Ana');

    Chat::reagir($d, $m, $beto, '👍');
    Chat::reagir($d, $m, $ana, '👍');
    $r = Chat::reacoes($d, $m, $ana);
    Teste::igual(2, $r[$m][0]['n'], 'duas reações');
    Chat::reagir($d, $m, $ana, '👍');
    Teste::igual(1, Chat::reacoes($d, $m, $ana)[$m][0]['n'], 'reagir de novo desfaz');
    Teste::lanca(static fn () => Chat::reagir($d, $m, $ana, '<b>'), '', 'emoji fora da lista recusado');
});

Teste::caso('bate-papo: referências respeitam a permissão de quem lê', function (): void {
    $g = Fx::grupo('Grupo Sul');
    $c = Fx::cliente('900', 'GO', $g, '0');
    $comAcesso = Usuario::find(Fx::usuario('ve', ['comercial.clientes.ver']));
    $semAcesso = Usuario::find(Fx::usuario('nao', []));
    $texto = 'veja #{cliente:' . $c . '} e #{grupo:' . $g . '}';
    $p1 = ChatReferencias::partes([$texto], $comAcesso, '')[0];
    $p2 = ChatReferencias::partes([$texto], $semAcesso, '')[0];
    $ref1 = array_values(array_filter($p1, static fn ($x) => $x['t'] === 'ref'));
    $ref2 = array_values(array_filter($p2, static fn ($x) => $x['t'] === 'ref'));
    Teste::verdade(!isset($ref1[0]['bloqueado']) && str_contains($ref1[0]['titulo'], '900'), 'com permissão vê o cliente');
    Teste::verdade(($ref1[1]['bloqueado'] ?? false) === true, 'sem grupos.ver o grupo fica bloqueado');
    Teste::verdade(($ref2[0]['bloqueado'] ?? false) && !str_contains(json_encode($p2), 'Cliente Teste'), 'sem permissão: nenhum dado do cliente');
    Teste::igual([], ChatReferencias::buscar('900', $semAcesso), 'busca de # não sugere o que não pode ver');
    Teste::verdade(count(ChatReferencias::buscar('900', $comAcesso)) >= 1, 'busca sugere para quem pode');
});

Teste::caso('bate-papo: datas do /lembrar', function (): void {
    $amanha = date('Y-m-d', strtotime('+1 day'));
    Teste::igual([$amanha . ' 09:00:00', 'revisar'], ChatController::quando('amanhã 9h revisar'), 'amanhã 9h');
    Teste::igual([$amanha . ' 14:30:00', 'x'], ChatController::quando('amanha 14:30 x'), 'amanha sem acento');
    $r = ChatController::quando('em 30min enviar');
    Teste::verdade($r !== null && $r[1] === 'enviar' && abs(strtotime($r[0]) - time() - 1800) < 90, 'em 30min');
    Teste::igual(null, ChatController::quando('25h algo'), 'hora inválida');
    Teste::igual(null, ChatController::quando('31/02 10h x'), 'data inválida');
    $ano = (int) date('Y');
    $esperado = date('Y-m-d') <= $ano . '-12-23' ? $ano : $ano + 1;
    Teste::igual([$esperado . '-12-23 17:00:00', 'reunião'], ChatController::quando('23/12 17h reunião'), 'dd/mm hh');
});
