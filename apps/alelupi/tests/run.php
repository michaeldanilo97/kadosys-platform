<?php

declare(strict_types=1);

/*
| Testes do site Alelupi: php tests/run.php
| Usa uma pasta temporaria (nao toca no banco nem no cache do site).
*/

spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'Alelupi\\')) {
        require dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($c, 8)) . '.php';
    }
});

use Alelupi\Admin;
use Alelupi\App;
use Alelupi\Contato;
use Alelupi\Db;
use Alelupi\Perfil;
use Alelupi\Youtube;

$tmp = sys_get_temp_dir() . '/alelupi-teste-' . bin2hex(random_bytes(4));
mkdir($tmp, 0777, true);
App::usarStorage($tmp);
Db::usarArquivo($tmp . '/t.sqlite');
date_default_timezone_set('America/Sao_Paulo');

$falhas = 0;
$total = 0;
function ok(bool $cond, string $nome): void
{
    global $falhas, $total;
    $total++;

    if (!$cond) {
        $falhas++;
        echo "FALHOU: $nome\n";
    }
}

// ---- Conteudo ----
$c = App::conteudo();
ok(count($c['turma']) === 5, 'turma tem 5 amigos');
foreach ($c['turma'] as $k => $t) {
    ok(is_file(App::raiz("public/assets/img/turma/{$t['img']}-alegre.webp")) && is_file(App::raiz("public/assets/img/turma/{$t['img']}-acenando.webp")), "imagens de $k");
}
foreach ($c['videos'] as $n => $v) {
    ok(is_file(App::raiz('public/assets/img/videos/' . $v['imagem'])), "capa do video $n");
}
foreach ($c['quizzes'] as $n => $q) {
    ok(isset($c['videos'][$n]), "quiz $n tem video");
    ok(count($q['perguntas']) >= 3, "quiz $n tem perguntas");
    foreach ($q['perguntas'] as $i => $p) {
        ok(count($p['opcoes']) >= 2 && isset($p['opcoes'][$p['certa']]) && $p['ref'] !== '', "quiz $n pergunta $i valida");
        ok(count(array_unique(array_column($p['opcoes'], 0))) === count($p['opcoes']), "quiz $n pergunta $i sem opcoes repetidas");
    }
}
ok(str_contains(App::arcoiris('Oi'), '<span class="sr">Oi</span>'), 'titulo arco-iris tem texto para leitor de tela');
ok(!str_contains(App::arcoiris('<b>'), '<b>'), 'titulo arco-iris escapa HTML');

// ---- Perfis ----
$senha = ['estrela', 'peixe', 'maca', 'nota'];
$id = Perfil::criar('  Leaozinho  ', 'ari', $senha);
ok(is_int($id), 'cria perfil');
ok(Perfil::criar('leaozinho', 'lele', $senha) === 'Esse apelido já tem dono. Que tal outro?', 'apelido repetido (sem diferenciar maiusculas)');
ok(is_string(Perfil::criar('ab', 'ari', $senha)), 'apelido curto recusado');
ok(is_string(Perfil::criar('Ok <script>', 'ari', $senha)), 'apelido com simbolos recusado');
ok(is_string(Perfil::criar('Outro', 'dragao', $senha)), 'personagem desconhecido recusado');
ok(is_string(Perfil::criar('Outro', 'ari', ['estrela', 'peixe', 'maca'])), 'senha com 3 figuras recusada');
ok(is_string(Perfil::criar('Outro', 'ari', ['estrela', 'peixe', 'maca', 'bomba'])), 'figura desconhecida recusada');
$row = Db::pdo()->query('SELECT apelido, senha_hash FROM perfis')->fetch();
ok($row['apelido'] === 'Leaozinho' && !str_contains($row['senha_hash'], 'estrela'), 'apelido limpo e senha cifrada');
ok(Perfil::entrar('LEAOZINHO', $senha, '1.1.1.1') === $id, 'entra com apelido e figuras certas');
ok(is_string(Perfil::entrar('Leaozinho', array_reverse($senha), '1.1.1.1')), 'ordem errada nao entra');

for ($i = 0; $i < Perfil::MAX_FALHAS_APELIDO; $i++) {
    Perfil::entrar('Leaozinho', ['estrela', 'estrela', 'estrela', 'estrela'], '2.2.2.' . $i);
}
ok(str_starts_with((string) Perfil::entrar('Leaozinho', $senha, '3.3.3.3'), 'Muitas tentativas'), 'bloqueia apelido depois de erros, mesmo com a senha certa');
Db::pdo()->exec("UPDATE tentativas SET desde = '2000-01-01T00:00:00-03:00'");
ok(Perfil::entrar('Leaozinho', $senha, '3.3.3.3') === $id, 'bloqueio acaba depois do tempo');

ok(Perfil::registrar($id, 'quiz', '1', 2) === 2, 'registra estrelas');
ok(Perfil::registrar($id, 'quiz', '1', 1) === 2, 'mantem o melhor resultado');
ok(Perfil::registrar($id, 'quiz', '1', 9) === 3, 'limita a 3 estrelas');
ok(Perfil::registrar($id, 'memoria', 'facil', 3) === 6, 'soma jogos diferentes');
$cq = Perfil::conquistas($id);
ksort($cq);
ok($cq === ['memoria:facil' => 3, 'quiz:1' => 3], 'lista conquistas');
Perfil::apagar($id);
ok(Perfil::buscar($id) === null && (int) Db::pdo()->query('SELECT COUNT(*) FROM conquistas')->fetchColumn() === 0, 'apagar remove perfil e estrelas');

// ---- Desenhos ----
foreach ($c['desenhos'] as $k => $d) {
    $arq = App::raiz("resources/desenhos/$k.svg");
    ok(is_file($arq), "desenho $k existe");
    $x = @simplexml_load_string((string) file_get_contents($arq));
    ok($x !== false && (string) $x['viewBox'] === '0 0 400 300', "desenho $k e SVG valido");
    ok(substr_count((string) file_get_contents($arq), 'class="p"') >= 6, "desenho $k tem partes para pintar");
    ok($d['video'] === null || isset($c['videos'][$d['video']]), "desenho $k ligado a video existente");
    ok(!preg_match('/<script|on[a-z]+=|href=/i', (string) file_get_contents($arq)), "desenho $k sem script nem link");
}
ok(isset($c['jogos']['pintar']['url'], $c['jogos']['quebra']['url']) && $c['jogos']['pintar']['pronto'] && $c['jogos']['quebra']['pronto'], 'pintar e quebra-cabeca liberados');

// ---- Contato ----
$boa = ['assunto' => 'parceria', 'nome' => "Maria\r\nBcc: x@y.com", 'empresa' => 'Loja Feliz', 'email' => 'Maria@Exemplo.com', 'telefone' => '(11) 99999-0000', 'mensagem' => 'Queremos patrocinar um episódio.', 'aceite' => '1'];
[$v, $e] = Contato::validar($boa);
ok($v !== null && $e === [], 'contato valido');
ok(!str_contains($v['nome'], "\n") && $v['email'] === 'maria@exemplo.com', 'contato: tira quebra de linha (cabecalho) e normaliza e-mail');
[$v2, $e2] = Contato::validar(['assunto' => 'xyz', 'nome' => '', 'email' => 'nao-e-email', 'telefone' => 'abc', 'mensagem' => 'oi']);
ok($v2 === null && array_keys($e2) === ['assunto', 'nome', 'email', 'telefone', 'mensagem', 'aceite'], 'contato: aponta cada campo errado');
$enviados = [];
Contato::$enviarEmail = static function (string $para, string $assunto, string $corpo, string $resp) use (&$enviados): bool {
    $enviados[] = [$para, $assunto, $corpo, $resp];

    return true;
};
Contato::salvar($v, '9.9.9.9');
ok($enviados === [], 'sem e-mail configurado: so guarda');
ok(Contato::naoLidas() === 1 && Contato::listar()[0]['empresa'] === 'Loja Feliz', 'mensagem guardada');
for ($i = 0; $i < Contato::MAX_POR_HORA - 1; $i++) {
    ok(Contato::liberado('9.9.9.9'), "contato liberado $i");
    Contato::salvar($v, '9.9.9.9');
}
ok(!Contato::liberado('9.9.9.9') && Contato::liberado('8.8.8.8'), 'limite de mensagens por hora por IP');
$id1 = (int) Contato::listar()[0]['id'];
Contato::marcarLida($id1, true);
ok(Contato::naoLidas() === Contato::MAX_POR_HORA - 1, 'marca como lida');
Contato::apagar($id1);
ok(count(Contato::listar()) === Contato::MAX_POR_HORA - 1, 'apaga mensagem');
ok((int) Db::pdo()->query("SELECT COUNT(*) FROM mensagens WHERE mensagem LIKE '%9.9.9.9%'")->fetchColumn() === 0, 'IP nao fica na mensagem');

// ---- Painel ----
$_SESSION = [];
ok(!Admin::configurado() && Admin::entrar('qualquer', '7.7.7.7') === 'Senha incorreta.', 'painel sem senha configurada nao abre');

// ---- YouTube ----
$feed = '<?xml version="1.0" encoding="UTF-8"?><feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns:media="http://search.yahoo.com/mrss/" xmlns="http://www.w3.org/2005/Atom">'
    . '<entry><yt:videoId>abcDEF12345</yt:videoId><title>OLHA SÓ O QUE DEUS FEZ 🌍 | A Criação | Alelupi</title><link rel="alternate" href="https://www.youtube.com/watch?v=abcDEF12345"/><published>2026-12-01T10:00:00+00:00</published></entry>'
    . '<entry><yt:videoId>shortXYZ_-1</yt:videoId><title>Turma do Noé #shorts</title><link rel="alternate" href="https://www.youtube.com/shorts/shortXYZ_-1"/><published>2026-12-02T10:00:00+00:00</published></entry>'
    . '<entry><yt:videoId>ruim</yt:videoId><title>x</title><link rel="alternate" href="https://www.youtube.com/watch?v=ruim"/></entry>'
    . '</feed>';
$lidos = Youtube::lerFeed($feed);
ok(count($lidos) === 2, 'feed: ignora id invalido');
ok($lidos[1]['short'] === true && $lidos[0]['short'] === false, 'feed: separa shorts');
$v = Youtube::enriquecer($lidos[0]);
ok($v['numero'] === 1 && $v['biblia'] === 'Gênesis 1' && $v['duracao'] === '3:08', 'liga video a historia pelo nome da musica');
ok(Youtube::enriquecer($lidos[1])['numero'] === 4, 'liga short a historia');
ok(Youtube::enriquecer(['titulo' => 'Outra coisa', 'short' => false])['numero'] === null, 'titulo sem musica nao liga');
ok(Youtube::lerFeed('<html>nada</html>') === [] || Youtube::lerFeed('<html>nada</html>') === null, 'feed invalido');

$pedidos = [];
Youtube::$baixar = static function (string $url) use (&$pedidos, $feed): ?string {
    $pedidos[] = $url;

    return str_contains($url, '/feeds/') ? $feed : '<html><link rel="canonical" href="https://www.youtube.com/channel/UCabcdefghijklmnopqrstuv"></html>';
};
$r = Youtube::videos();
ok($r['origem'] === 'youtube' && count($r['videos']) === 1 && count($r['shorts']) === 1, 'busca videos pelo feed');
ok(str_contains($pedidos[0], '@CANAL-ALELUPI') && str_contains($pedidos[1], 'channel_id=UCabcdefghijklmnopqrstuv'), 'descobre o canal pelo @ e usa o feed oficial');
$n = count($pedidos);
Youtube::videos();
ok(count($pedidos) === $n, 'usa o cache sem consultar de novo');

$cache = $tmp . '/cache/youtube.json';
$d = json_decode(file_get_contents($cache), true);
$d['em'] = 0;
$d['tentou'] = 0;
file_put_contents($cache, json_encode($d));
Youtube::$baixar = static fn (string $u): ?string => null;
ok(Youtube::videos()['origem'] === 'guardado', 'YouTube fora do ar: usa a ultima lista');
unlink($cache);
$loc = Youtube::videos();
ok($loc['origem'] === 'local' && count($loc['videos']) === 7 && $loc['videos'][0]['numero'] === 7, 'sem lista: mostra os 7 videos cadastrados');

// limpeza
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
    $f->isDir() ? rmdir((string) $f) : unlink((string) $f);
}
rmdir($tmp);

echo "$total verificacoes, $falhas falha(s)\n";
exit($falhas > 0 ? 1 : 0);
