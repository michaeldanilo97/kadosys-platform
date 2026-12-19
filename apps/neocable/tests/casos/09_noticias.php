<?php

declare(strict_types=1);

use Neo\Core\Noticias;

// Faixa de noticias: leitura do RSS do Google Noticias.

Teste::caso('notícias: RSS vira manchete, fonte, link e data; link que não é http é ignorado', function (): void {
    $xml = '<?xml version="1.0"?><!DOCTYPE rss [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss><channel>'
        . '<item><title>Alumínio sobe na LME &amp; cobre recua - Jornal Teste</title><link>https://news.google.com/rss/articles/abc</link>'
        . '<pubDate>Fri, 18 Dec 2026 10:00:00 GMT</pubDate><source url="https://jornal.invalid">Jornal Teste</source></item>'
        . '<item><title>Sem link válido - Outro</title><link>javascript:alert(1)</link><pubDate>Fri, 18 Dec 2026 09:00:00 GMT</pubDate><source>Outro</source></item>'
        . '<item><title>&x;</title><link>https://news.google.com/rss/articles/def</link></item>'
        . '</channel></rss>';
    $itens = Noticias::lerRss($xml);

    Teste::igual(1, count($itens), 'só a notícia válida');
    Teste::igual(['Alumínio sobe na LME & cobre recua', 'Jornal Teste', 'https://news.google.com/rss/articles/abc', 1797588000],
        [$itens[0]['titulo'], $itens[0]['fonte'], $itens[0]['link'], $itens[0]['data']], 'campos lidos, fonte fora do título');
    Teste::igual([], Noticias::lerRss('isto não é xml'), 'XML inválido não quebra');
});
