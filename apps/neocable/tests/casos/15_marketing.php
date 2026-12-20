<?php

declare(strict_types=1);

use Neo\Models\ChatReferencias;
use Neo\Models\MktCampanha;
use Neo\Models\MktLink;
use Neo\Models\MktMaterial;
use Neo\Models\MktPedido;
use Neo\Models\Usuario;

// Marketing: vitrine x estudio, versoes com o mesmo link, links rastreaveis, pedidos e resultado de campanha.

function mktMaterial(array $mudar = [], ?array $arquivo = ['arquivo' => 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6', 'nome_original' => 'catalogo.pdf', 'mime' => 'application/pdf', 'tamanho' => 1000, 'previa' => null]): int
{
    return MktMaterial::criar(array_merge([
        'titulo' => 'Catálogo', 'tipo' => 'catalogo', 'descricao' => null, 'mensagem' => null, 'campanha_id' => null, 'link_externo' => null,
        'validade' => null, 'compartilhavel' => true, 'destaque' => false, 'situacao' => 'publicado', 'familias' => [],
    ], $mudar), $arquivo, Fx::$gestor);
}

Teste::caso('marketing: o comercial só vê o que está publicado e dentro da validade', function (): void {
    $vendedor = Usuario::find(Fx::usuario('vend', ['marketing.vitrine']));
    $mkt = Usuario::find(Fx::usuario('mkt', ['marketing.gerenciar']));
    $sem = Usuario::find(Fx::usuario('sem', []));
    $pub = mktMaterial(['titulo' => 'Publicado']);
    $rasc = mktMaterial(['titulo' => 'Rascunho', 'situacao' => 'rascunho']);
    $venc = mktMaterial(['titulo' => 'Vencido', 'validade' => date('Y-m-d', strtotime('-1 day'))]);
    $arq = mktMaterial(['titulo' => 'Arquivado', 'situacao' => 'arquivado']);

    Teste::igual(['Publicado'], array_column(MktMaterial::lista([], true, $vendedor->id), 'titulo'), 'vitrine mostra só o publicado e válido');
    Teste::verdade(MktMaterial::podeVer(MktMaterial::buscar($pub), $vendedor), 'vendedor abre o publicado');
    foreach ([$rasc, $venc, $arq] as $id) {
        Teste::verdade(!MktMaterial::podeVer(MktMaterial::buscar($id), $vendedor), 'vendedor não abre: ' . MktMaterial::buscar($id)['titulo']);
        Teste::verdade(MktMaterial::podeVer(MktMaterial::buscar($id), $mkt), 'marketing abre: ' . MktMaterial::buscar($id)['titulo']);
    }
    Teste::verdade(!MktMaterial::podeVer(MktMaterial::buscar($pub), $sem), 'sem permissão não vê nada');
    Teste::igual(3, count(MktMaterial::lista([], false, $mkt->id)), 'estúdio lista ativos (sem arquivados)');
    Teste::igual(4, count(MktMaterial::lista(['situacao' => 'todos'], false, $mkt->id)), 'estúdio com "todos" inclui arquivados');
});

Teste::caso('marketing: nova versão mantém o link já enviado e o interno não sai', function (): void {
    $vend = Fx::usuario('vend', ['marketing.vitrine']);
    $id = mktMaterial();
    $link = MktLink::criar($id, $vend, null, 'Engenharia');
    MktMaterial::novaVersao($id, ['arquivo' => 'ffffffffffffffffffffffffffffffff', 'nome_original' => 'catalogo-v2.pdf', 'mime' => 'application/pdf', 'tamanho' => 2000, 'previa' => null], 'Preços novos', Fx::$gestor);
    $l = MktLink::porToken($link['token']);
    $m = MktMaterial::buscar((int) $l['material_id']);
    Teste::igual('ffffffffffffffffffffffffffffffff', $m['arquivo'], 'o mesmo link entrega a versão nova');
    Teste::igual(2, (int) $m['versao'], 'versão 2');
    Teste::igual(2, count(MktMaterial::versoes($id)), 'histórico com as duas versões');
    Teste::igual(1, (int) Fx::um("SELECT COUNT(*) FROM mkt_eventos WHERE tipo = 'compartilhou' AND material_id = ?", [$id]), 'envio registrado');

    $interno = mktMaterial(['compartilhavel' => false]);
    Teste::verdade(!MktMaterial::compartilhavel(MktMaterial::buscar($interno)), 'material interno não pode ser enviado');
    $semArquivo = mktMaterial([], null);
    Teste::verdade(!MktMaterial::compartilhavel(MktMaterial::buscar($semArquivo)), 'sem arquivo nem link não pode ser enviado');
    Teste::igual(0, count(MktMaterial::versoes($semArquivo)), 'sem arquivo não cria versão');

    MktLink::desativar($link['id'], $vend + 999);
    Teste::verdade(MktLink::porToken($link['token']) !== null, 'só o dono desativa o link');
    MktLink::desativar($link['id'], $vend);
    Teste::igual(null, MktLink::porToken($link['token']), 'link desativado deixa de abrir');
    Teste::igual(null, MktLink::porToken('../../etc'), 'token inválido não consulta');
});

Teste::caso('marketing: abertura do cliente conta sem robôs e avisa o vendedor uma vez', function (): void {
    $vend = Fx::usuario('vend', ['marketing.vitrine']);
    $outro = Fx::usuario('outro', ['marketing.vitrine']);
    $link = MktLink::criar(mktMaterial(['titulo' => 'Ficha']), $vend, null, 'Distribuidora');
    Teste::verdade(MktLink::ehRobo('WhatsApp/2.23.20.0 A'), 'prévia do WhatsApp é robô');
    Teste::verdade(MktLink::ehRobo('facebookexternalhit/1.1'), 'prévia de rede social é robô');
    Teste::verdade(MktLink::ehRobo(''), 'sem identificação não conta');
    Teste::verdade(!MktLink::ehRobo('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1'), 'celular de verdade conta');

    $l = MktLink::porToken($link['token']);
    MktLink::registrarAbertura($l);
    MktLink::registrarAbertura($l);
    MktLink::registrarDownload($l);
    Teste::igual(2, (int) Fx::um('SELECT aberturas FROM mkt_links WHERE id = ?', [$link['id']]), 'duas aberturas');
    Teste::igual(1, (int) Fx::um('SELECT downloads FROM mkt_links WHERE id = ?', [$link['id']]), 'um download');
    Teste::igual([], MktLink::aberturasParaAvisar($outro), 'outro vendedor não é avisado');
    $aviso = MktLink::aberturasParaAvisar($vend);
    Teste::igual([['para' => 'Distribuidora', 'titulo' => 'Ficha', 'vezes' => 2]], $aviso, 'vendedor avisado com o total');
    Teste::igual([], MktLink::aberturasParaAvisar($vend), 'não repete o aviso');
    MktLink::registrarAbertura($l);
    Teste::igual(1, count(MktLink::aberturasParaAvisar($vend)), 'nova abertura gera novo aviso');
    Teste::igual(0, (int) Fx::um("SELECT COUNT(*) FROM mkt_eventos WHERE tipo = 'cliente_abriu' AND usuario_id IS NOT NULL"), 'evento do cliente não guarda usuário');
});

Teste::caso('marketing: pedidos avisam quem pediu a cada mudança, uma vez', function (): void {
    $vend = Fx::usuario('vend', ['marketing.vitrine']);
    $id = MktPedido::criar($vend, ['titulo' => 'Catálogo em espanhol', 'detalhes' => null, 'tipo' => 'catalogo', 'para_quando' => null, 'cliente_rotulo' => null]);
    Teste::igual(1, MktPedido::novos(), 'marketing vê um pedido novo');
    Teste::igual([], MktPedido::paraAvisar($vend), 'pedido recém-criado não gera aviso a quem pediu');
    MktPedido::mover($id, 'producao', null, null, Fx::$gestor);
    $aviso = MktPedido::paraAvisar($vend);
    Teste::igual('Em produção', $aviso[0]['situacao'] ?? null, 'avisado: em produção');
    Teste::igual([], MktPedido::paraAvisar($vend), 'uma vez só');
    MktPedido::mover($id, 'producao', null, null, Fx::$gestor);
    Teste::igual([], MktPedido::paraAvisar($vend), 'sem mudança, sem aviso');
    $mat = mktMaterial(['titulo' => 'Catálogo ES']);
    MktPedido::mover($id, 'entregue', 'Pronto!', $mat, Fx::$gestor);
    $aviso = MktPedido::paraAvisar($vend);
    Teste::igual(['titulo' => 'Catálogo em espanhol', 'situacao' => 'Entregue', 'material_id' => $mat], $aviso[0] ?? null, 'entregue com o material');
    Teste::igual('Pronto!', MktPedido::buscar($id)['resposta'], 'resposta guardada');
    Teste::igual(0, MktPedido::novos(), 'nenhum novo');
});

Teste::caso('marketing: resultado da campanha é exato contra o período anterior', function (): void {
    $fa = Fx::familia('MULTIPLEXADO', 'FINO');
    $fb = Fx::familia('NU', 'CA');
    Fx::produto('P1', 'MT', $fa);
    Fx::produto('P2', 'KG', $fb);
    Fx::cliente('900', 'GO', null, '0');
    $dia = static fn (int $n) => date('d/m/Y 09:00', strtotime($n . ' day'));
    Fx::importarVendas([
        Fx::venda(['pedido' => '1', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '10.001', 'total' => '1000.10', 'icms' => '70', 'abertura' => $dia(-2)]),
        Fx::venda(['pedido' => '2', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '100', 'preco' => '8.0005', 'total' => '800.05', 'icms' => '56', 'abertura' => $dia(-7)]),
        Fx::venda(['pedido' => '3', 'cliente' => '900', 'produto' => 'P2', 'qtd' => '10', 'preco' => '500', 'total' => '5000.00', 'icms' => '350', 'abertura' => $dia(-1)]),
        Fx::venda(['pedido' => '4', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '10', 'preco' => '99.9', 'total' => '999.00', 'icms' => '70', 'abertura' => $dia(-12)]),
    ]);
    Fx::contarTudo();
    $id = MktCampanha::criar(['titulo' => 'Verão', 'slogan' => null, 'briefing' => null, 'argumentos' => null, 'publico' => null,
        'inicio' => date('Y-m-d', strtotime('-4 day')), 'fim' => date('Y-m-d', strtotime('+10 day')), 'cor' => '#0D9488', 'situacao' => 'publicada', 'destaque' => true, 'familias' => [$fa]], null, Fx::$gestor);
    $r = MktCampanha::resultado(MktCampanha::buscar($id));
    Teste::igual(5, $r['dias'], 'cinco dias até hoje');
    Teste::igual('1000.10', $r['valor'], 'só a família da campanha, no período');
    Teste::igual('800.05', $r['anterior'], 'mesmos cinco dias imediatamente antes');
    Teste::igual('25.00', $r['variacao'], '(1000,10 − 800,05) / 800,05 = 25,00%');

    $futura = MktCampanha::criar(['titulo' => 'Futura', 'slogan' => null, 'briefing' => null, 'argumentos' => null, 'publico' => null,
        'inicio' => date('Y-m-d', strtotime('+3 day')), 'fim' => date('Y-m-d', strtotime('+9 day')), 'cor' => '#0D9488', 'situacao' => 'publicada', 'destaque' => false, 'familias' => [$fa]], null, Fx::$gestor);
    Teste::igual(null, MktCampanha::resultado(MktCampanha::buscar($futura)), 'campanha que não começou não tem resultado');
});

Teste::caso('marketing: prontidão do time e campanhas não lidas', function (): void {
    $a = Fx::usuario('ana', ['marketing.vitrine']);
    $b = Fx::usuario('beto', ['marketing.vitrine']);
    Fx::usuario('carla', []);
    $id = MktCampanha::criar(['titulo' => 'Solar', 'slogan' => null, 'briefing' => null, 'argumentos' => null, 'publico' => null,
        'inicio' => date('Y-m-d'), 'fim' => date('Y-m-d', strtotime('+5 day')), 'cor' => '#0D9488', 'situacao' => 'publicada', 'destaque' => true, 'familias' => []], null, Fx::$gestor);
    MktCampanha::criar(['titulo' => 'Rascunho', 'slogan' => null, 'briefing' => null, 'argumentos' => null, 'publico' => null,
        'inicio' => date('Y-m-d'), 'fim' => date('Y-m-d', strtotime('+5 day')), 'cor' => '#0D9488', 'situacao' => 'rascunho', 'destaque' => true, 'familias' => []], null, Fx::$gestor);
    Teste::igual(1, MktCampanha::naoLidas($a), 'rascunho não aparece para o comercial');
    MktCampanha::marcarLida($id, $a);
    MktCampanha::marcarLida($id, $a);
    Teste::igual(0, MktCampanha::naoLidas($a), 'lida');
    $p = MktCampanha::prontidao($id);
    Teste::igual(3, $p['total'], 'gestor + dois com a vitrine (sem a Carla)');
    Teste::igual(1, $p['viram'], 'uma pessoa viu');
    Teste::igual(1, MktCampanha::naoLidas($b), 'Beto ainda não viu');
});

Teste::caso('marketing: #material no bate-papo respeita a permissão de quem lê', function (): void {
    $id = mktMaterial(['titulo' => 'Catálogo Secreto']);
    $com = Usuario::find(Fx::usuario('com', ['marketing.vitrine']));
    $sem = Usuario::find(Fx::usuario('sem', []));
    $texto = 'olha #{material:' . $id . '}';
    $r1 = array_values(array_filter(ChatReferencias::partes([$texto], $com, '')[0], static fn ($x) => $x['t'] === 'ref'));
    $p2 = ChatReferencias::partes([$texto], $sem, '')[0];
    $r2 = array_values(array_filter($p2, static fn ($x) => $x['t'] === 'ref'));
    Teste::verdade(!isset($r1[0]['bloqueado']) && $r1[0]['titulo'] === 'Catálogo Secreto', 'com a vitrine vê o material');
    Teste::verdade(($r2[0]['bloqueado'] ?? false) && !str_contains(json_encode($p2, JSON_UNESCAPED_UNICODE), 'Secreto'), 'sem permissão: bloqueado e sem título');
    Teste::igual([], ChatReferencias::buscar('Secreto', $sem), 'busca não sugere para quem não pode');

    MktMaterial::mudarSituacao($id, 'rascunho');
    $r3 = array_values(array_filter(ChatReferencias::partes([$texto], $com, '')[0], static fn ($x) => $x['t'] === 'ref'));
    Teste::verdade(($r3[0]['bloqueado'] ?? false) === true, 'rascunho fica bloqueado para o comercial');
});

Teste::caso('marketing: vídeo só de YouTube/Vimeo, em modo privado', function (): void {
    Teste::igual('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', MktMaterial::videoEmbutido('https://www.youtube.com/watch?v=dQw4w9WgXcQ'), 'YouTube sem cookies');
    Teste::igual('https://player.vimeo.com/video/123456?dnt=1', MktMaterial::videoEmbutido('https://vimeo.com/123456'), 'Vimeo sem rastreio');
    Teste::igual(null, MktMaterial::videoEmbutido('https://exemplo.com/video.mp4'), 'outro site não é embutido');
    Teste::igual(null, MktMaterial::videoEmbutido('javascript:alert(1)'), 'nada de javascript');
});
