<?php

declare(strict_types=1);

use Neo\Core\Agendador;
use Neo\Core\Database;
use Neo\Core\Mailer;
use Neo\Core\Setores;
use Neo\Models\Aviso;
use Neo\Models\Lembrete;
use Neo\Models\MktMaterial;
use Neo\Models\Tarefa;
use Neo\Models\Usuario;

// Setores limitam acessos; avisos por setor/pessoa; e-mails e alertas de tarefas.

function comSetor(string $login, ?string $setor, array $perms): int
{
    $id = Fx::usuario($login, $perms);
    Database::connection()->prepare('UPDATE usuarios SET setor = ? WHERE id = ?')->execute([$setor, $id]);

    return $id;
}

function aviso(array $mudar = [], array $setores = [], array $usuarios = [], ?int $autor = null): int
{
    return Aviso::criar(array_merge(['titulo' => 'Aviso', 'mensagem' => 'Texto', 'nivel' => 'importante', 'link' => null, 'para_todos' => false,
        'enviar_email' => false, 'na_tv' => false, 'inicio' => date('Y-m-d H:i:s', time() - 60), 'fim' => null], $mudar), $setores, $usuarios, $autor ?? Fx::$gestor);
}

Teste::caso('setores: o setor limita o que vale, mesmo marcado no usuário', function (): void {
    Setores::salvar(Setores::padrao());
    $mkt = Usuario::find(comSetor('mkt', 'Marketing', ['marketing.gerenciar', 'comercial.vendas', 'comercial.clientes.ver']));
    $log = Usuario::find(comSetor('log', 'Logística', ['comercial.vendas', 'equipe.avisos']));
    $com = Usuario::find(comSetor('com', 'Comercial', ['comercial.vendas', 'marketing.gerenciar']));
    $semSetor = Usuario::find(comSetor('livre', null, ['comercial.vendas', 'marketing.gerenciar']));
    $dir = Usuario::find(comSetor('dir', 'Diretoria', ['comercial.vendas', 'marketing.gerenciar', 'marketing.tv']));

    Teste::verdade($mkt->pode('marketing.gerenciar') && !$mkt->pode('comercial.vendas') && !$mkt->pode('comercial.clientes.ver'), 'marketing não vê o comercial');
    Teste::verdade(!$log->pode('comercial.vendas') && $log->pode('equipe.avisos'), 'logística não vê o comercial');
    Teste::verdade($com->pode('comercial.vendas') && !$com->pode('marketing.gerenciar'), 'comercial não gerencia o marketing');
    Teste::verdade($semSetor->pode('comercial.vendas') && $semSetor->pode('marketing.gerenciar'), 'sem setor: sem limite (não trava quem já usa)');
    Teste::verdade($dir->pode('comercial.vendas') && $dir->pode('marketing.gerenciar') && $dir->pode('marketing.tv'), 'diretoria pode tudo que estiver marcado');
    Teste::igual(['comercial.clientes.ver', 'comercial.vendas', 'marketing.gerenciar'], $mkt->permissoesMarcadas(), 'o marcado continua guardado');
    Teste::igual(['comercial.vendas'], Setores::filtrar('Comercial', ['comercial.vendas', 'usuarios.inventado']), 'filtrar mantém só o permitido');
    Teste::igual(['x'], Setores::filtrar('Setor inventado', ['x']), 'setor desconhecido não limita');

    // o gestor ajusta a matriz: libera vendas para o marketing
    $c = Setores::config();
    $c['Marketing']['permitidas'][] = 'comercial.vendas';
    Setores::salvar($c);
    Teste::verdade(Usuario::find($mkt->id)->pode('comercial.vendas'), 'liberado na matriz passa a valer');
    Teste::verdade(!Usuario::find($mkt->id)->pode('comercial.clientes.ver'), 'o resto continua travado');
    Setores::salvar(['Marketing' => ['permitidas' => ['marketing.vitrine', 'permissao.inexistente'], 'pacote' => ['marketing.vitrine']]]);
    Teste::igual(['marketing.vitrine'], Setores::permitidas('Marketing'), 'permissão inexistente não é gravada');
    Teste::igual([], Setores::permitidas('Comercial'), 'setor fora do envio fica sem nada');
    Setores::salvar(Setores::padrao());
    Teste::verdade(in_array('comercial.propostas', Setores::pacote('Comercial'), true), 'padrão de fábrica: pacote do comercial');
    Teste::igual(count(\Neo\Core\Permissoes::chaves()), count(Setores::permitidas('Diretoria')), 'diretoria: todas as permissões');
});

Teste::caso('setores: o filtro também vale nas consultas (quem recebe da vitrine)', function (): void {
    Setores::salvar(Setores::padrao());
    $com = comSetor('com', 'Comercial', ['marketing.vitrine']);
    $log = comSetor('log', 'Logística', ['marketing.vitrine']);
    $livre = comSetor('livre', null, ['marketing.vitrine']);
    $ids = array_map('intval', array_column(Fx::todos('SELECT u.id FROM usuarios u WHERE ' . Setores::sqlTem('u', 'marketing.vitrine') . ' ORDER BY u.id'), 'id'));
    Teste::igual([Fx::$gestor, $com, $livre], $ids, 'gestor, comercial e sem setor; logística fica fora');
    Teste::verdade(!in_array($log, $ids, true), 'logística marcada mas bloqueada pelo setor');
});

Teste::caso('avisos: chegam para o setor e para as pessoas escolhidas, nunca para o autor', function (): void {
    Setores::salvar(Setores::padrao());
    $mkt = comSetor('mkt', 'Marketing', ['equipe.avisos']);
    $c1 = comSetor('c1', 'Comercial', []);
    $c2 = comSetor('c2', 'Comercial', []);
    $log = comSetor('log', 'Logística', []);
    $fin = comSetor('fin', 'Financeiro', []);
    $inativo = comSetor('ina', 'Comercial', []);
    Database::connection()->exec('UPDATE usuarios SET ativo = 0 WHERE id = ' . $inativo);

    $a = aviso(['titulo' => 'Tabela nova'], ['Comercial', 'Marketing'], [$log], $mkt);
    $dest = array_map('intval', array_column(Aviso::destinatarios($a), 'id'));
    sort($dest);
    Teste::igual([$c1, $c2, $log], $dest, 'comercial + pessoa escolhida; autor e inativo fora');
    Teste::verdade(!Aviso::ehDestinatario($a, $fin), 'financeiro não recebe');
    Teste::verdade(!Aviso::ehDestinatario($a, $mkt), 'o autor não recebe o próprio aviso');

    $todos = aviso(['titulo' => 'Para todos', 'para_todos' => true, 'nivel' => 'urgente']);
    Teste::igual(5, count(Aviso::destinatarios($todos)), 'toda a empresa: ativos menos o autor');

    $p = Aviso::pendentes($c1);
    Teste::igual(['Para todos', 'Tabela nova'], array_column($p, 'titulo'), 'urgente primeiro');
    Teste::igual(2, Aviso::contarPendentes($c1), 'dois pendentes');
    Teste::igual(1, (int) Fx::um('SELECT COUNT(*) FROM aviso_leituras WHERE aviso_id = ? AND exibido_em IS NOT NULL AND confirmado_em IS NULL', [$a]), 'exibição registrada');
    Teste::verdade(count(Aviso::pendentes($c1)) === 2, 'continua aparecendo até confirmar');
    Teste::verdade(Aviso::confirmar($a, $c1), 'Entendi');
    Teste::igual(['Para todos'], array_column(Aviso::pendentes($c1), 'titulo'), 'confirmado sai da tela');
    Teste::verdade(!Aviso::confirmar($a, $fin), 'quem não recebeu não confirma');
    Teste::igual(0, (int) Fx::um('SELECT COUNT(*) FROM aviso_leituras WHERE usuario_id = ?', [$fin]), 'nada gravado para quem não recebeu');

    $enviados = array_column(Aviso::enviados($mkt), null, 'id');
    Teste::igual(3, (int) $enviados[$a]['total'], 'acompanhamento: 3 destinatários');
    Teste::igual(1, (int) $enviados[$a]['confirmados'], '1 confirmou');
    Teste::igual(1, (int) $enviados[$a]['viram'], '1 viu');
    Teste::igual([$a], array_map('intval', array_column(Aviso::enviados($mkt), 'id')), 'cada um vê só os seus enviados');
    Teste::igual(2, count(Aviso::enviados(null)), 'gestor vê todos');

    Aviso::cancelar($todos);
    Teste::igual([], Aviso::pendentes($c1), 'cancelado sai da tela');
    $futuro = aviso(['titulo' => 'Amanhã', 'inicio' => date('Y-m-d H:i:s', time() + 86400)], ['Comercial']);
    $vencido = aviso(['titulo' => 'Passou', 'fim' => date('Y-m-d H:i:s', time() - 1)], ['Comercial']);
    Teste::igual(['Tabela nova'], array_column(Aviso::pendentes($c2), 'titulo'), 'agendado, encerrado e cancelado não aparecem');
    Teste::verdade(!in_array('Amanhã', array_column(Aviso::recebidos($c2), 'titulo'), true), 'agendado não aparece no histórico antes da hora');
    Teste::verdade($futuro > 0 && $vencido > 0, 'criados');

    $u = Usuario::find($c2);
    Teste::verdade(Aviso::podeVer(Aviso::buscar($a), $u) && !Aviso::podeAcompanhar(Aviso::buscar($a), $u), 'quem recebe vê, mas não acompanha');
    Teste::verdade(!Aviso::podeVer(Aviso::buscar($a), Usuario::find($fin)), 'quem não recebeu não abre');
});

Teste::caso('e-mails: aviso, tarefa, prazo e lembrete saem uma vez só e respeitam o perfil', function (): void {
    Mailer::$capturados = [];

    try {
        $ana = comSetor('ana', 'Comercial', []);
        $bia = comSetor('bia', 'Comercial', []);
        Database::connection()->exec('UPDATE usuarios SET email_lembretes = 0 WHERE id = ' . $bia);

        aviso(['titulo' => 'Com e-mail', 'enviar_email' => true], ['Comercial']);
        aviso(['titulo' => 'Sem e-mail'], ['Comercial']);
        aviso(['titulo' => 'Futuro', 'enviar_email' => true, 'inicio' => date('Y-m-d H:i:s', time() + 3600)], ['Comercial']);

        $t1 = Tarefa::criar(['titulo' => 'Ligar para o cliente', 'descricao' => 'Retorno', 'responsavel_id' => $ana, 'prazo' => date('Y-m-d H:i:s', time() + 3600), 'prioridade' => 'alta'], Fx::$gestor);
        $t2 = Tarefa::criar(['titulo' => 'Tarefa da Bia', 'descricao' => null, 'responsavel_id' => $bia, 'prazo' => null, 'prioridade' => 'normal'], Fx::$gestor);
        $t3 = Tarefa::criar(['titulo' => 'Minha', 'descricao' => null, 'responsavel_id' => Fx::$gestor, 'prazo' => date('Y-m-d H:i:s', time() + 7 * 86400), 'prioridade' => 'normal'], Fx::$gestor);
        Lembrete::criar($ana, 'Reunião', date('Y-m-d H:i:s', time() - 60));
        Lembrete::criar($ana, 'Mais tarde', date('Y-m-d H:i:s', time() + 3600));
        Lembrete::criar($ana, 'Antigo', date('Y-m-d H:i:s', time() - 3 * 86400));

        $r = Agendador::rodar('https://neo.teste', true);
        Teste::igual(['avisos' => 2, 'tarefas' => 1, 'prazos' => 1, 'lembretes' => 1], $r, 'e-mails enviados: aviso para Ana e Bia (avisos sempre chegam); tarefas só para a Ana (a Bia desligou)');
        $assuntos = array_column(Mailer::$capturados, 'assunto');
        sort($assuntos);
        Teste::igual(['Aviso: Com e-mail', 'Aviso: Com e-mail', 'Nova tarefa: Ligar para o cliente', 'Prazo vencendo: Ligar para o cliente', '⏰ Lembrete: Reunião'], $assuntos, 'assuntos');
        $paraAna = array_filter(Mailer::$capturados, static fn ($m) => $m['para'] === 'ana@teste.invalid' && str_starts_with($m['assunto'], 'Nova tarefa'));
        Teste::verdade(str_contains((string) reset($paraAna)['html'], 'https://neo.teste/equipe/tarefas/' . $t1), 'botão leva à tarefa');
        Teste::verdade(!str_contains(implode('', array_column(Mailer::$capturados, 'html')), '<script'), 'html escapado');

        Mailer::$capturados = [];
        Teste::igual(['avisos' => 0, 'tarefas' => 0, 'prazos' => 0, 'lembretes' => 0], Agendador::rodar('https://neo.teste', true), 'segunda rodada: nada repete');
        Teste::igual(null, Agendador::rodar('https://neo.teste'), 'sem forçar: no máximo 1x por minuto');
        Teste::igual(1, (int) Fx::um('SELECT COUNT(*) FROM tarefas WHERE id = ? AND email_em IS NOT NULL', [$t2]), 'tarefa da Bia marcada (não manda depois)');
        Teste::igual(1, (int) Fx::um('SELECT COUNT(*) FROM tarefas WHERE id = ? AND email_em IS NOT NULL AND prazo_email_em IS NULL', [$t3]), 'tarefa própria não manda e-mail; prazo longe ainda não');

        // novo prazo e novo responsável: avisa de novo
        Tarefa::atualizar($t1, ['titulo' => 'Ligar para o cliente', 'descricao' => 'Retorno', 'responsavel_id' => $ana, 'prazo' => date('Y-m-d H:i:s', time() + 7200), 'prioridade' => 'alta']);
        Tarefa::atualizar($t2, ['titulo' => 'Tarefa da Bia', 'descricao' => null, 'responsavel_id' => $ana, 'prazo' => null, 'prioridade' => 'normal']);
        Agendador::rodar('https://neo.teste', true);
        $assuntos = array_column(Mailer::$capturados, 'assunto');
        sort($assuntos);
        Teste::igual(['Nova tarefa: Tarefa da Bia', 'Prazo vencendo: Ligar para o cliente'], $assuntos, 'prazo mudou e responsável mudou');
    } finally {
        Mailer::$capturados = null;
    }
});

Teste::caso('tarefas: alerta de prazo na tela uma vez', function (): void {
    $ana = comSetor('ana', 'Marketing', []);
    $t = Tarefa::criar(['titulo' => 'Arte do banner', 'descricao' => null, 'responsavel_id' => $ana, 'prazo' => date('Y-m-d H:i:s', time() - 60), 'prioridade' => 'normal'], Fx::$gestor);
    Tarefa::criar(['titulo' => 'Longe', 'descricao' => null, 'responsavel_id' => $ana, 'prazo' => date('Y-m-d H:i:s', time() + 5 * 86400), 'prioridade' => 'normal'], Fx::$gestor);
    $p = Tarefa::prazosParaAvisar($ana);
    Teste::igual(1, count($p), 'só a que venceu ou vence em 24 h');
    Teste::verdade($p[0]['id'] === $t && $p[0]['atrasada'] === true, 'marcada como atrasada');
    Teste::igual([], Tarefa::prazosParaAvisar($ana), 'não repete');
    Teste::igual([], Tarefa::prazosParaAvisar(Fx::$gestor), 'só para o responsável');
    Tarefa::mudarSituacao($t, 'concluida');
    Database::connection()->exec('UPDATE tarefas SET prazo_avisado = 0');
    Teste::igual([], Tarefa::prazosParaAvisar($ana), 'concluída não avisa');
});

Teste::caso('arquivos: marketing libera para setores; vitrine só se marcado para o comercial', function (): void {
    Setores::salvar(Setores::padrao());
    $ana = Usuario::find(comSetor('ana', 'Comercial', ['marketing.vitrine']));
    $log = Usuario::find(comSetor('log', 'Logística', []));
    $rh = Usuario::find(comSetor('rh', 'Administrativo / RH', []));
    $mkt = Usuario::find(comSetor('mkt', 'Marketing', ['marketing.gerenciar']));
    $sem = Usuario::find(comSetor('sem', null, []));
    $base = ['tipo' => 'outro', 'descricao' => null, 'mensagem' => null, 'campanha_id' => null, 'link_externo' => null, 'validade' => null,
        'compartilhavel' => false, 'destaque' => false, 'situacao' => 'publicado', 'familias' => []];
    $arq = ['arquivo' => 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6', 'nome_original' => 'manual.pdf', 'mime' => 'application/pdf', 'tamanho' => 10, 'previa' => null];

    $manual = MktMaterial::criar($base + ['titulo' => 'Manual de expedição', 'para_comercial' => false, 'setores' => ['Logística', 'Setor inventado']], $arq, Fx::$gestor);
    $ambos = MktMaterial::criar($base + ['titulo' => 'Catálogo geral', 'para_comercial' => true, 'setores' => ['Comercial', 'Logística']], $arq, Fx::$gestor);
    $vitrine = MktMaterial::criar($base + ['titulo' => 'Só vitrine'], $arq, Fx::$gestor);
    $rasc = MktMaterial::criar(array_merge($base, ['titulo' => 'Rascunho', 'situacao' => 'rascunho', 'para_comercial' => false, 'setores' => ['Logística']]), $arq, Fx::$gestor);

    Teste::igual(['Logística'], MktMaterial::setoresDe($manual), 'setor inexistente é ignorado');
    $ordem = static function (array $x): array { sort($x); return $x; };
    Teste::igual(['Catálogo geral', 'Só vitrine'], $ordem(array_column(MktMaterial::lista([], true, $ana->id), 'titulo')), 'vitrine sem o arquivo só de setor');
    Teste::verdade(!MktMaterial::podeVer(MktMaterial::buscar($manual), $ana), 'vendedor não abre pela vitrine o que não é do comercial');
    Teste::verdade(MktMaterial::podeVer(MktMaterial::buscar($ambos), $ana), 'vendedor abre o que também é da vitrine');

    $titulos = static fn (Usuario $u) => array_column(MktMaterial::paraSetor($u), 'titulo');
    Teste::igual(['Catálogo geral', 'Manual de expedição'], $ordem($titulos($log)), 'logística vê os dois liberados para ela (não o rascunho)');
    Teste::igual(['Catálogo geral'], $titulos($ana), 'comercial vê só o liberado para o comercial');
    Teste::igual([], $titulos($rh), 'RH não vê nada');
    Teste::igual([], $titulos($sem), 'sem setor não vê nada');
    Teste::igual(2, count($titulos($mkt)), 'marketing vê tudo o que foi liberado a algum setor');
    Teste::igual(2, count(MktMaterial::paraSetor(Usuario::find(Fx::$gestor))), 'gestor também');
    Teste::igual(['Manual de expedição'], array_column(MktMaterial::paraSetor($log, 'expedi'), 'titulo'), 'busca');

    Teste::verdade(MktMaterial::liberadoPara(MktMaterial::buscar($manual), $log), 'logística baixa o manual');
    Teste::verdade(!MktMaterial::liberadoPara(MktMaterial::buscar($manual), $ana), 'comercial não baixa o manual');
    Teste::verdade(!MktMaterial::liberadoPara(MktMaterial::buscar($vitrine), $log), 'logística não baixa material só da vitrine');
    Teste::verdade(!MktMaterial::liberadoPara(MktMaterial::buscar($rasc), $log), 'rascunho não sai');
    Teste::verdade(!MktMaterial::liberadoPara(MktMaterial::buscar($manual), $sem), 'sem setor não baixa');

    $d = MktMaterial::buscar($ambos);
    MktMaterial::atualizar($ambos, array_merge($base, ['titulo' => 'Catálogo geral', 'para_comercial' => true, 'setores' => []]));
    Teste::igual([], MktMaterial::setoresDe($ambos), 'tirar todos os setores remove da tela Arquivos');
    Teste::verdade(!MktMaterial::liberadoPara(MktMaterial::buscar($ambos), $log), 'e a logística perde o acesso');
    Teste::verdade($d['para_comercial'] && !MktMaterial::buscar($manual)['para_comercial'], 'flag gravada');
});
