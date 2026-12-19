<?php

declare(strict_types=1);

use Neo\Core\Database;
use Neo\Models\ResumoSemanal;

// Resumo semanal por e-mail: semana fechada, numeros do painel, destinatarios e envio unico por semana.

Teste::caso('resumo semanal: semana fechada (seg-dom) e a anterior', function (): void {
    $s = ResumoSemanal::semana('2026-03-18');
    Teste::igual([['2026-03-09', '2026-03-15'], ['2026-03-02', '2026-03-08'], '2026-W11'], [$s['atual'], $s['anterior'], $s['chave']], 'quarta: semana anterior fechada');
    Teste::igual(['2026-03-02', '2026-03-08'], ResumoSemanal::semana('2026-03-15')['atual'], 'no domingo a semana ainda não fechou');
    Teste::igual(['2026-03-09', '2026-03-15'], ResumoSemanal::semana('2026-03-16')['atual'], 'segunda: semana que acabou ontem');
});

Teste::caso('resumo semanal: vendas, variação, quedas por família e propostas', function (): void {
    $fino = Fx::familia('MULTIPLEXADO', 'FINO');
    Fx::produto('P1', 'MT', $fino);
    Fx::produto('P2', 'KG', Fx::familia('NU', 'CA'));
    Fx::cliente('900', 'GO');
    Fx::importarVendas([
        Fx::venda(['pedido' => '4', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '1000', 'preco' => '20', 'total' => '20000', 'icms' => '1400', 'abertura' => '03/03/2026 09:00']),
        Fx::venda(['pedido' => '2', 'cliente' => '900', 'produto' => 'P1', 'qtd' => '600', 'preco' => '22', 'total' => '13200', 'icms' => '924', 'abertura' => '10/03/2026 09:00']),
        Fx::venda(['pedido' => '2', 'cliente' => '900', 'produto' => 'P2', 'qtd' => '100', 'preco' => '50', 'total' => '5000', 'icms' => '350', 'abertura' => '10/03/2026 09:00']),
    ]);
    Fx::contarTudo();
    $pdo = Database::connection();
    $nova = $pdo->prepare("INSERT INTO propostas (cliente_nome, tabela_competencia, coluna_icms, validade, total, created_at) VALUES ('C', '2026-03', '18', ?, ?, ?)");
    $nova->execute([date('Y-m-d', strtotime('+5 days')), '1500.50', '2026-03-10 10:00:00']);
    $nova->execute([date('Y-m-d', strtotime('-1 day')), '999.00', '2026-03-01 10:00:00']);

    $d = ResumoSemanal::dados('2026-03-18', false);

    Teste::igual(['18200.00', '20000.00', '-9.00'], [$d['vendas']['atual']['valor'], $d['vendas']['anterior']['valor'], $d['vendas']['variacao']], 'semana x semana anterior');
    Teste::igual(1, count($d['quedas']), 'só a família que caiu');
    Teste::igual(['FINO AL', 'MT', '-400.000', '-40.00'], [$d['quedas'][0]['nome'], $d['quedas'][0]['unidade'], $d['quedas'][0]['dif'], $d['quedas'][0]['pct']], 'queda exata, mesma unidade');
    Teste::igual([1, '1500.50', 1, '1500.50'], [$d['propostas']['criadas']['qtd'], $d['propostas']['criadas']['total'], $d['propostas']['vigentes']['qtd'], $d['propostas']['vigentes']['total']], 'propostas criadas na semana e com validade em vigor');

    $html = ResumoSemanal::html($d, 'https://neo.exemplo.invalid');
    Teste::verdade(str_contains($html, 'R$ 18.200,00') && str_contains($html, '-9,00%') && str_contains($html, '-400,000 MT'), 'e-mail com os números exatos');
    Teste::verdade(!str_contains($html, 'DÓLAR') && !str_contains($html, 'Notícias do segmento'), 'sem dólar e notícias quando a fonte não responde');
    Teste::verdade(str_contains($html, 'https://neo.exemplo.invalid/comercial/dashboard'), 'link para o dashboard');
});

Teste::caso('resumo semanal: destinatários, desligado e não repete a semana', function (): void {
    Teste::igual(['a@x.com', 'b@y.com'], ResumoSemanal::listaEmails("A@x.com; b@y.com,\n invalido, a@x.com"), 'e-mails válidos, sem repetir');
    Teste::igual(['gestor@teste.invalid'], array_column(ResumoSemanal::destinatarios(), 'email'), 'padrão: gestores ativos');

    ResumoSemanal::salvarConfig(true, ['c@z.com'], Fx::$gestor);
    Teste::igual(['c@z.com'], array_column(ResumoSemanal::destinatarios(), 'email'), 'lista configurada');

    ResumoSemanal::salvarConfig(false, [], Fx::$gestor);
    Teste::igual('Resumo semanal desligado.', ResumoSemanal::enviar('', null, true)['motivo'], 'cron não envia desligado');

    ResumoSemanal::salvarConfig(true, [], Fx::$gestor);
    Database::connection()->prepare("INSERT INTO configuracoes (chave, valor) VALUES (?, ?)")->execute([ResumoSemanal::CHAVE_ULTIMA, ResumoSemanal::semana()['chave']]);
    Teste::igual('Resumo desta semana já enviado.', ResumoSemanal::enviar('', null, true)['motivo'], 'cron não repete a semana');
});
