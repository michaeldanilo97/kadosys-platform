<?php

declare(strict_types=1);

use Neo\Core\Database;
use Neo\Core\Setores;
use Neo\Models\Aviso;
use Neo\Models\Meta;
use Neo\Models\Tv;
use Neo\Models\Usuario;

// TVs da empresa: agenda dos slides, telas, conexao por codigo e indicador de metas.

function tvSlide(array $mudar = [], array $telas = [], ?int $autor = null): int
{
    return Tv::criarSlide(array_merge(['tipo' => 'texto', 'titulo' => 'Bem-vindos', 'texto' => 'Olá', 'rodape' => null, 'estilo' => 'energia', 'cor' => '#0D9488',
        'duracao' => 10, 'todas_telas' => 1, 'inicio' => null, 'fim' => null, 'dias' => null, 'hora_ini' => null, 'hora_fim' => null, 'ativo' => 1,
        'link' => null, 'config' => null, 'material_id' => null, 'arquivo' => null, 'nome_original' => null, 'mime' => null, 'tamanho' => null], $mudar), $telas, $autor ?? Fx::$gestor);
}

function tvTela(string $nome): int
{
    return Tv::criarTela(['nome' => $nome, 'local' => null, 'orientacao' => 'horizontal', 'letreiro' => null, 'mostrar_relogio' => true, 'ativo' => true], Fx::$gestor);
}

Teste::caso('tv: agenda do slide (período, dias, horário e TVs)', function (): void {
    $recepcao = tvTela('Recepção');
    $fabrica = tvTela('Fábrica');
    $quarta10 = new DateTimeImmutable('2026-03-11 10:00:00'); // quarta-feira
    tvSlide(['titulo' => 'Sempre']);
    tvSlide(['titulo' => 'Só fábrica', 'todas_telas' => 0], [$fabrica]);
    tvSlide(['titulo' => 'Seg a sex', 'dias' => '1,2,3,4,5']);
    tvSlide(['titulo' => 'Fim de semana', 'dias' => '6,7']);
    tvSlide(['titulo' => 'Manhã', 'hora_ini' => '08:00:00', 'hora_fim' => '12:00:00']);
    tvSlide(['titulo' => 'Tarde', 'hora_ini' => '12:00:00', 'hora_fim' => '18:00:00']);
    tvSlide(['titulo' => 'Madrugada', 'hora_ini' => '22:00:00', 'hora_fim' => '06:00:00']);
    tvSlide(['titulo' => 'Campanha de março', 'inicio' => '2026-03-01 00:00:00', 'fim' => '2026-04-01 00:00:00']);
    tvSlide(['titulo' => 'Já acabou', 'fim' => '2026-03-11 10:00:00']);
    tvSlide(['titulo' => 'Pausado', 'ativo' => 0]);

    Teste::igual(['Sempre', 'Seg a sex', 'Manhã', 'Campanha de março'], array_column(Tv::playlist($recepcao, $quarta10), 'titulo'), 'recepção, quarta 10h');
    Teste::igual(['Sempre', 'Só fábrica', 'Seg a sex', 'Manhã', 'Campanha de março'], array_column(Tv::playlist($fabrica, $quarta10), 'titulo'), 'fábrica recebe o slide dela');
    Teste::igual(['Sempre', 'Fim de semana', 'Madrugada'], array_column(Tv::playlist($recepcao, new DateTimeImmutable('2026-04-05 23:30:00')), 'titulo'), 'domingo 23h30: fim de semana e madrugada (atravessa a meia-noite)');
    Teste::igual(['Sempre', 'Seg a sex', 'Madrugada'], array_column(Tv::playlist($recepcao, new DateTimeImmutable('2026-04-06 05:59:59')), 'titulo'), 'segunda 05h59: a madrugada ainda vale');
    Teste::igual(['Sempre', 'Seg a sex', 'Tarde'], array_column(Tv::playlist($recepcao, new DateTimeImmutable('2026-04-06 12:00:00')), 'titulo'), 'meio-dia: a manhã acaba e a tarde começa');

    $ids = array_column(Tv::slides(), 'id');
    Tv::ordenar(array_reverse($ids));
    Teste::igual('Pausado', Tv::slides()[0]['titulo'], 'nova ordem gravada');
    Tv::alternar($ids[9]);
    Teste::verdade(Tv::slide($ids[9])['ativo'], 'pausado volta');
    Tv::excluirTela($fabrica);
    Teste::igual([], Tv::slide($ids[1])['telas'], 'TV removida sai dos slides');
});

Teste::caso('tv: link secreto e conexão por código', function (): void {
    $t = tvTela('Recepção');
    $tela = Tv::tela($t);
    Teste::verdade(preg_match('/^[a-f0-9]{32}$/', $tela['token']) === 1, 'link com 128 bits');
    Teste::igual($t, (int) Tv::telaPorToken($tela['token'])['id'], 'abre pelo link');
    Teste::igual(null, Tv::telaPorToken('../' . $tela['token']), 'token inválido não consulta');
    Tv::novoToken($t);
    Teste::igual(null, Tv::telaPorToken($tela['token']), 'link trocado: o antigo para');
    Tv::atualizarTela($t, ['nome' => 'Recepção', 'local' => null, 'orientacao' => 'vertical', 'letreiro' => 'Olá', 'mostrar_relogio' => false, 'ativo' => false]);
    Teste::igual(null, Tv::telaPorToken(Tv::tela($t)['token']), 'TV desativada não abre');

    $p = Tv::iniciarPareamento();
    Teste::verdade(preg_match('/^\d{6}$/', $p['codigo']) === 1 && preg_match('/^[a-f0-9]{64}$/', $p['segredo']) === 1, 'código de 6 números e segredo da TV');
    Teste::igual(['situacao' => 'aguardando'], Tv::situacaoPareamento($p['segredo']), 'aguardando');
    $nova = tvTela('Fábrica');
    Teste::verdade(!Tv::conectar('12345', $nova), 'código incompleto recusado');
    Teste::verdade(Tv::conectar($p['codigo'], $nova), 'marketing digita o código');
    Teste::verdade(!Tv::conectar($p['codigo'], $t), 'o mesmo código não conecta outra TV');
    $s = Tv::situacaoPareamento($p['segredo']);
    Teste::igual(['situacao' => 'conectada', 'token' => Tv::tela($nova)['token']], $s, 'a TV recebe o link dela');
    Teste::igual(['situacao' => 'expirado'], Tv::situacaoPareamento($p['segredo']), 'segredo usado uma vez');
    Teste::igual(['situacao' => 'expirado'], Tv::situacaoPareamento('abc'), 'segredo inválido');

    $v = Tv::iniciarPareamento();
    Database::connection()->prepare('UPDATE tv_pareamentos SET expira_em = NOW() - INTERVAL 1 SECOND WHERE segredo = ?')->execute([$v['segredo']]);
    Teste::verdade(!Tv::conectar($v['codigo'], $nova), 'código vencido recusado');
    Teste::igual(['situacao' => 'expirado'], Tv::situacaoPareamento($v['segredo']), 'TV vê que venceu e pede outro');
});

Teste::caso('tv: indicador de metas exato e só de quem pode ver', function (): void {
    [$fa, $fb] = metaCenario();
    Meta::salvar('vendas', 'familia', '2026-03', [$fa => '10.000,00', $fb => '3.000,01'], Fx::$gestor);
    $cfg = json_encode(['base' => 'vendas', 'tipo' => 'familia', 'periodo' => 'mes', 'limite' => 1]);
    $id = tvSlide(['tipo' => 'indicador', 'titulo' => 'Meta do mês', 'config' => $cfg]);
    $ind = Tv::indicador(Tv::slide($id), '2026-03');
    Teste::igual('R$ 13.000,01', $ind['meta'], 'meta total');
    Teste::igual('R$ 11.500,00', $ind['realizado'], 'realizado total');
    Teste::igual('88,46%', $ind['pct'], '11.500 / 13.000,01 = 88,46%');
    Teste::igual('R$ 1.500,01', $ind['falta'], 'falta exata');
    Teste::igual(1, count($ind['linhas']), 'ranking limitado');
    Teste::igual('90,00%', $ind['linhas'][0]['pct'], 'maior % primeiro');
    Teste::verdade(str_contains($ind['rotulo'], 'março de 2026'), 'rótulo do mês');

    // quem criou perdeu o acesso: o slide para de mostrar números
    Setores::salvar(Setores::padrao());
    $mkt = comSetor('mkt', 'Marketing', ['comercial.metas', 'comercial.vendas', 'marketing.tv']);
    $com = comSetor('com', null, ['comercial.metas', 'comercial.vendas', 'marketing.tv']);
    Teste::verdade(!Tv::podeIndicador(Usuario::find($mkt), 'vendas'), 'marketing (setor) não vê metas: não cria indicador');
    Teste::verdade(Tv::podeIndicador(Usuario::find($com), 'vendas') && !Tv::podeIndicador(Usuario::find($com), 'faturamento'), 'precisa da base escolhida');
    $deCom = tvSlide(['tipo' => 'indicador', 'titulo' => 'Do comercial', 'config' => $cfg], [], $com);
    Teste::verdade(Tv::indicador(Tv::slide($deCom), '2026-03') !== null, 'com acesso: mostra');
    Database::connection()->prepare("DELETE FROM usuario_permissoes WHERE usuario_id = ? AND permissao = 'comercial.metas'")->execute([$com]);
    Teste::igual(null, Tv::indicador(Tv::slide($deCom), '2026-03'), 'perdeu o acesso: some da TV');
    Teste::igual(null, Tv::indicador(Tv::slide(tvSlide(['tipo' => 'indicador', 'config' => '{"base":"x"}'])), '2026-03'), 'configuração inválida não mostra');
});

Teste::caso('tv: avisos marcados para a TV passam enquanto estão no ar', function (): void {
    aviso(['titulo' => 'Na TV', 'na_tv' => true, 'para_todos' => true]);
    aviso(['titulo' => 'Só na tela', 'para_todos' => true]);
    $c = aviso(['titulo' => 'Cancelado', 'na_tv' => true, 'para_todos' => true]);
    Aviso::cancelar($c);
    aviso(['titulo' => 'Depois', 'na_tv' => true, 'para_todos' => true, 'inicio' => date('Y-m-d H:i:s', time() + 600)]);
    Teste::igual(['Na TV'], array_column(Aviso::naTv(), 'titulo'), 'só o que está no ar e marcado');
});

Teste::caso('tv: visual do slide só com valores conhecidos', function (): void {
    Teste::igual(Tv::VISUAL_PADRAO, Tv::visual(null), 'sem visual = padrão');
    Teste::igual(Tv::VISUAL_PADRAO, Tv::visual('{lixo'), 'JSON inválido = padrão');

    $v = Tv::visual(['fundo' => 'gradiente', 'cor2' => '#abcdef', 'escurecer' => 500, 'texto_cor' => 'cor', 'texto_hex' => 'red', 'alinhar' => 'centro',
        'letra' => 'g', 'logo' => 'empresa', 'logo_pos' => 'id', 'logo_tam' => 'xx', 'transicao' => 'deslizar', 'transicao_seg' => 9, 'video_fim' => 'repetir',
        'bordas' => 'cor', 'bordas_cor' => '#000000; background:url(x)', 'ajuste' => 'preencher', 'inventado' => 1]);
    Teste::igual('gradiente', $v['fundo'], 'fundo');
    Teste::igual('#ABCDEF', $v['cor2'], 'cor em maiúsculas');
    Teste::igual(80, $v['escurecer'], 'escurecer até 80%');
    Teste::igual('#FFFFFF', $v['texto_hex'], 'cor inválida volta ao padrão');
    Teste::igual('m', $v['logo_tam'], 'tamanho desconhecido volta ao padrão');
    Teste::igual(3.0, $v['transicao_seg'], 'transição até 3 s');
    Teste::igual('repetir', $v['video_fim'], 'vídeo em repetição');
    Teste::igual('#000000', $v['bordas_cor'], 'CSS injetado na cor não passa');
    Teste::verdade(!isset($v['inventado']), 'chave desconhecida some');

    $semArquivo = Tv::visual(['fundo' => 'imagem', 'logo' => 'proprio', 'logo_img' => '../../etc/passwd', 'logo_mime' => 'image/png']);
    Teste::igual(['estilo', null, 'nenhum', null], [$semArquivo['fundo'], $semArquivo['fundo_img'], $semArquivo['logo'], $semArquivo['logo_img']], 'imagem sem arquivo válido não vale');
    $comArquivo = Tv::visual(['fundo' => 'imagem', 'fundo_img' => str_repeat('a', 32), 'logo' => 'proprio', 'logo_img' => str_repeat('b', 32), 'logo_mime' => 'image/svg+xml']);
    Teste::igual([str_repeat('a', 32), 'nenhum'], [$comArquivo['fundo_img'], $comArquivo['logo']], 'logo SVG recusado (só PNG, JPG, WEBP)');
    Teste::igual([str_repeat('a', 32)], Tv::arquivosVisual($comArquivo), 'arquivos do visual');

    $outro = Tv::visual(['fundo' => 'cor', 'fundo_img' => str_repeat('a', 32)]);
    Teste::igual(null, $outro['fundo_img'], 'trocar o tipo de fundo larga a imagem');

    $pub = Tv::visualPublico(Tv::visual(['logo' => 'empresa']), '/f', '/l', '/logo-empresa');
    Teste::igual('/logo-empresa', $pub['logo_url'], 'logo da empresa');
    Teste::verdade(!array_key_exists('logo_img', $pub) && !array_key_exists('fundo_img', $pub), 'nome do arquivo não vai para a TV');
    Teste::igual(null, Tv::visualPublico(Tv::visual([]), '/f', '/l', '/e')['logo_url'], 'sem logo');

    $id = tvSlide(['titulo' => 'Com visual', 'visual' => json_encode(['fundo' => 'cor', 'transicao' => 'zoom'])]);
    Teste::igual('zoom', Tv::slide($id)['visual_dados']['transicao'], 'visual gravado no slide');
});

Teste::caso('tv: identidade (logo da empresa e avisos)', function (): void {
    $i = Tv::identidade();
    Teste::igual(null, $i['logo'], 'sem logo enviado');
    Teste::igual(Tv::AVISO_PADRAO, $i['aviso'], 'aviso no padrão (mostra o autor)');

    $antigo = Tv::salvarIdentidade(['logo' => 'empresa', 'logo_pos' => 'id', 'transicao' => 'subir', 'duracao' => 999, 'autor' => false],
        ['arquivo' => str_repeat('c', 32), 'mime' => 'image/png'], Fx::$gestor);
    Teste::igual(null, $antigo, 'primeiro logo não substitui nada');
    $i = Tv::identidade();
    Teste::igual(str_repeat('c', 32), $i['logo'], 'logo gravado');
    Teste::igual(false, $i['aviso']['autor'], 'sem "Aviso de"');
    Teste::igual(120, $i['aviso']['duracao'], 'tempo do aviso até 120 s');
    Teste::igual('subir', $i['aviso']['transicao'], 'transição do aviso');
    Teste::igual('nenhum', Tv::avisoVisual(['logo' => 'proprio'])['logo'], 'aviso só usa o logo da empresa');

    Teste::igual(str_repeat('c', 32), Tv::salvarIdentidade(['autor' => true], ['arquivo' => str_repeat('d', 32), 'mime' => 'image/webp'], Fx::$gestor), 'troca devolve o logo antigo');
    Teste::igual(null, Tv::salvarIdentidade([], null, Fx::$gestor), 'sem mexer no logo');
    Teste::igual(str_repeat('d', 32), Tv::identidade()['logo'], 'logo mantido');
    Teste::igual(str_repeat('d', 32), Tv::salvarIdentidade([], false, Fx::$gestor), 'remover devolve o logo para apagar');
    Teste::igual(null, Tv::identidade()['logo'], 'volta ao símbolo NeoCable');
});
