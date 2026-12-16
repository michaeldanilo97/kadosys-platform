/*
    KADOSYS Hub - concorrentes de um anuncio.

    Botoes com [data-comparar="URL"] abrem um popup que faz POST nessa
    URL (ver AnuncioController::comparar / Hub\Core\ComparadorConcorrentes)
    e mostra: os ate 5 concorrentes (preco, diferenca, condicao, frete,
    correspondencia com o produto e link), o que melhorar, a tabela lado a
    lado, a ficha tecnica e o diagnostico "Como procuramos".

    Elementos com [data-concorrentes-auto="URL"] (pagina do anuncio)
    carregam a lista de concorrentes sozinhos ao abrir a pagina; o
    servidor reaproveita o resultado guardado (cache), sem consultar o
    Mercado Livre de novo a cada visita.

    Todo texto vindo da API entra via textContent (nunca innerHTML).
*/
(function () {
    'use strict';

    var MODOS = [
        ['auto', 'Automático (GTIN/EAN, marca e modelo, título)'],
        ['titulo', 'Título (na mesma categoria)'],
        ['ean', 'Código de barras (EAN/GTIN)'],
        ['texto', 'Texto livre (todas as categorias)'],
        ['links', 'Links ou códigos dos anúncios']
    ];
    var DICAS = {
        auto: 'Busca pelo GTIN/EAN do seu anúncio; sem ele, por marca e modelo e pelo título. Completa com o catálogo e as referências de preços do Mercado Livre.',
        titulo: 'Edite o título: tire palavras muito específicas (cor, quantidade) para achar mais concorrentes.',
        ean: 'O código de barras do produto (8 a 14 dígitos). Acha exatamente o mesmo item.',
        texto: 'Escreva o que o comprador pesquisaria, ex.: "amortecedor porta carro".',
        links: 'Cole até 5 links de anúncios do Mercado Livre (ou códigos MLB...), um por linha.'
    };
    var NIVEIS = { alta: 'Alta', media: 'Média', baixa: 'Baixa' };

    var overlay = null;
    var corpo = null;
    var atual = null;
    var sugestoes = { titulo: '', ean: '' };

    function el(tag, attrs, filhos) {
        var no = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            if (k === 'texto') { no.textContent = attrs[k]; }
            else if (k === 'classe') { no.className = attrs[k]; }
            else { no.setAttribute(k, attrs[k]); }
        });
        (filhos || []).forEach(function (f) {
            if (f !== null && f !== undefined) { no.appendChild(typeof f === 'string' ? document.createTextNode(f) : f); }
        });
        return no;
    }

    function icone(nome) { return el('i', { classe: 'bi ' + nome }); }

    function linkSeguro(url) {
        return /^https?:\/\//i.test(url || '') ? url.replace(/^http:/i, 'https:') : '';
    }

    function fechar() {
        if (!overlay) { return; }
        overlay.remove();
        overlay = null;
        document.body.classList.remove('hub-cmp-aberto');
        document.removeEventListener('keydown', aoTeclar);
    }

    function aoTeclar(ev) { if (ev.key === 'Escape') { fechar(); } }

    function abrir(botao) {
        abrirCom({
            url: botao.getAttribute('data-comparar'),
            csrf: botao.getAttribute('data-csrf'),
            titulo: botao.getAttribute('data-comparar-titulo') || ''
        }, 'auto', '');
    }

    function abrirCom(alvo, modo, termo) {
        fechar();
        atual = alvo;
        sugestoes = { titulo: atual.titulo, ean: '' };

        corpo = el('div', { classe: 'hub-cmp-corpo' });
        var fecharBtn = el('button', { type: 'button', classe: 'hub-cmp-fechar', 'aria-label': 'Fechar' }, [icone('bi-x-lg')]);
        fecharBtn.addEventListener('click', fechar);

        var dialogo = el('div', { classe: 'hub-cmp', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Comparar com concorrentes' }, [
            el('div', { classe: 'hub-cmp-topo' }, [
                el('div', {}, [
                    el('h2', {}, [icone('bi-people'), ' Comparar com concorrentes']),
                    el('p', { texto: atual.titulo })
                ]),
                fecharBtn
            ]),
            corpo
        ]);

        overlay = el('div', { classe: 'hub-cmp-overlay' }, [dialogo]);
        overlay.addEventListener('click', function (ev) { if (ev.target === overlay) { fechar(); } });
        document.addEventListener('keydown', aoTeclar);
        document.body.classList.add('hub-cmp-aberto');
        document.body.appendChild(overlay);

        if (modo) { buscar(modo, termo); }
    }

    function buscar(modo, termo, atualizar) {
        corpo.replaceChildren(el('div', { classe: 'hub-cmp-carregando' }, [
            icone('bi-arrow-repeat hub-girando'),
            el('strong', { texto: modo === 'links' ? 'Comparando com os anúncios informados...' : 'Buscando concorrentes no Mercado Livre...' }),
            el('span', { texto: 'Isso pode levar alguns segundos.' })
        ]));

        var dados = new FormData();
        dados.append('_csrf_token', atual.csrf);
        dados.append('modo', modo);
        dados.append('termo', termo);
        if (atualizar) { dados.append('atualizar', '1'); }

        fetch(atual.url, { method: 'POST', body: dados, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json().catch(function () { return { ok: false, erro: 'Resposta inválida do servidor (HTTP ' + r.status + ').' }; }); })
            .then(function (r) {
                if (!overlay) { return; }
                if (r.sugestoes) { sugestoes = r.sugestoes; }
                r.modo = r.modo || modo;
                r.termo = r.termo !== undefined ? r.termo : termo;
                r.ok ? mostrar(r) : mostrarErro(r);
            })
            .catch(function () { if (overlay) { mostrarErro({ erro: 'Falha de conexão. Verifique sua internet e tente de novo.', modo: modo, termo: termo }); } });
    }

    function mostrarErro(r) {
        // Busca automatica sem resultado: sugere pesquisar pelo titulo.
        if (r.modo === 'auto') { r = Object.assign({}, r, { modo: 'titulo', termo: sugestoes.titulo || '' }); }
        corpo.replaceChildren(
            el('div', { classe: 'hub-cmp-erro' }, [icone('bi-exclamation-triangle'), el('span', { texto: r.erro || 'Erro ao comparar.' })]),
            formularioBusca(r, true),
            diagnostico(r.passos, true)
        );
    }

    function diagnostico(passos, aberto) {
        if (!passos || !passos.length) { return null; }
        var det = el('details', { classe: 'hub-cmp-passos' }, [
            el('summary', {}, [icone('bi-search'), ' Como procuramos']),
            el('ul', {}, passos.map(function (p) {
                return el('li', { classe: p.ok ? 'ok' : 'falhou' }, [icone(p.ok ? 'bi-check-circle-fill' : 'bi-dash-circle'), el('span', { texto: p.texto })]);
            }))
        ]);
        if (aberto) { det.setAttribute('open', ''); }
        return det;
    }

    function secao(titulo, iconeNome, filhos) {
        return el('section', { classe: 'hub-cmp-secao' }, [el('h3', {}, [icone(iconeNome), ' ' + titulo])].concat(filhos));
    }

    function mostrar(r) {
        var partes = [];

        partes.push(formularioBusca(r, false));
        (r.avisos || []).forEach(function (a) { partes.push(el('p', { classe: 'hub-cmp-aviso', texto: a })); });
        partes.push(secao('Seus concorrentes', 'bi-people', [listaConcorrentes(r, function () { buscar(r.modo || 'auto', r.modo === 'auto' ? '' : (r.termo || ''), true); })]));

        // O que melhorar
        if (r.melhorias.length) {
            partes.push(secao('O que melhorar no seu anúncio', 'bi-lightbulb', [
                el('ul', { classe: 'hub-cmp-melhorias' }, r.melhorias.map(function (m) {
                    return el('li', { classe: 'nivel-' + m.nivel }, [
                        el('span', { classe: 'hub-cmp-nivel', texto: NIVEIS[m.nivel] || m.nivel }),
                        el('div', {}, [el('strong', { texto: m.titulo }), el('p', { texto: m.detalhe })].concat(m.itens && m.itens.length ? [el('ul', { classe: 'hub-cmp-itens' }, m.itens.map(function (t) { return el('li', { texto: t }); }))] : []))
                    ]);
                }))
            ]));
        } else {
            partes.push(secao('O que melhorar no seu anúncio', 'bi-lightbulb', [
                el('p', { classe: 'hub-cmp-vazio', texto: 'Nada importante: seu anúncio está tão completo quanto os concorrentes comparados.' })
            ]));
        }

        if (r.fortes.length) {
            partes.push(secao('Onde você está na frente', 'bi-trophy', [
                el('ul', { classe: 'hub-cmp-fortes' }, r.fortes.map(function (f) { return el('li', {}, [icone('bi-check-circle-fill'), el('span', { texto: f })]); }))
            ]));
        }

        partes.push(secao('Lado a lado', 'bi-layout-three-columns', [tabelaComparativo(r)]));

        if (r.atributos.length) {
            partes.push(secao('Ficha técnica', 'bi-card-checklist', [
                el('p', { classe: 'hub-cmp-dica', texto: 'Atributos que os concorrentes informam (e os obrigatórios da categoria). Os que faltam no seu aparecem primeiro.' }),
                tabelaAtributos(r)
            ]));
        }

        if (r.palavras.faltando.length) {
            partes.push(secao('Palavras dos concorrentes no título', 'bi-fonts', [
                el('p', { classe: 'hub-cmp-dica', texto: 'Aparecem nos títulos dos concorrentes e não no seu (entre parênteses, em quantos). Use só as que descrevem o seu produto.' }),
                el('div', { classe: 'hub-cmp-palavras' }, r.palavras.faltando.map(function (p) {
                    return el('span', { classe: 'hub-tag', texto: p.palavra + ' (' + p.qtd + ')' });
                }))
            ]));
        }

        partes.push(diagnostico(r.passos, false));
        corpo.replaceChildren.apply(corpo, partes.filter(function (p) { return p; }));
        corpo.scrollTop = 0;
    }

    function moeda(v) {
        return 'R$ ' + Number(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Destaques de um concorrente (indice em r.concorrentes).
    function selos(destaques, i) {
        var d = destaques || {};
        var lista = [];
        if (d.mais_barato === i) { lista.push(['barato', 'Mais barato']); }
        if (d.mais_caro === i) { lista.push(['caro', 'Maior preço']); }
        if (d.mais_semelhante === i) { lista.push(['semelhante', 'Mais semelhante']); }
        return lista;
    }

    function seloEl(s) { return el('span', { classe: 'hub-cnc-selo selo-' + s[0], texto: s[1] }); }

    function diferencaEl(dif) {
        if (dif === null || dif === undefined) { return null; }
        var texto = Math.abs(dif) < 0.5 ? 'mesmo preço' : (dif > 0 ? '+' : '−') + Math.abs(dif).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '% vs. você';
        return el('span', { classe: 'hub-cnc-dif ' + (dif < -0.5 ? 'mais-barato' : (dif > 0.5 ? 'mais-caro' : '')), texto: texto });
    }

    // Mudanca de preco de um concorrente acompanhado (cron), ex.: "baixou 5% (era R$ 50,00)".
    function variacaoEl(a) {
        if (!a || a.preco_anterior === null || a.preco_anterior === undefined || a.variacao === null || Math.abs(a.variacao) < 0.1) { return null; }
        var texto = (a.variacao < 0 ? '↓ baixou ' : '↑ subiu ') + Math.abs(a.variacao).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '% (era ' + moeda(a.preco_anterior) + (a.preco_mudou_em ? ', ' + dataHora(a.preco_mudou_em) : '') + ')';
        return el('span', { classe: 'hub-cnc-variacao ' + (a.variacao < 0 ? 'baixou' : 'subiu'), texto: texto });
    }

    function acompanhadosPorId(r) {
        var mapa = {};
        (r.acompanhados || []).forEach(function (a) { mapa[a.id] = a; });
        return mapa;
    }

    // Concorrentes ja acompanhados (do banco), quando a busca de agora falha.
    function listaAcompanhados(lista) {
        if (!lista || !lista.length) { return null; }
        return el('div', { classe: 'hub-cnc' }, [
            el('p', { classe: 'hub-cmp-aviso', texto: 'Concorrentes que o Hub já acompanha (preço atualizado automaticamente):' }),
            el('div', { classe: 'hub-cnc-lista' }, lista.map(function (a) {
                var url = linkSeguro(a.permalink);
                var thumb = linkSeguro(a.thumbnail);
                return el('article', { classe: 'hub-cnc-card' }, [
                    thumb ? el('img', { src: thumb, alt: '', loading: 'lazy', referrerpolicy: 'no-referrer' }) : el('span', { classe: 'hub-cmp-semfoto' }, [icone('bi-image')]),
                    el('div', { classe: 'hub-cnc-info' }, [
                        url ? el('a', { classe: 'hub-cnc-titulo', href: url, target: '_blank', rel: 'noopener', texto: a.titulo, title: a.titulo }) : el('span', { classe: 'hub-cnc-titulo', texto: a.titulo }),
                        el('small', { texto: a.vendedor || 'Vendedor não informado' }),
                        a.rotulo ? el('small', { classe: 'hub-cnc-match', texto: a.rotulo + (a.correspondencia !== null ? ' (' + a.correspondencia + '%)' : '') }) : null,
                        a.preco_atualizado_em ? el('small', { classe: 'hub-cnc-fonte', texto: 'Preço de ' + dataHora(a.preco_atualizado_em) }) : null
                    ]),
                    el('div', { classe: 'hub-cnc-preco' }, [
                        el('strong', { texto: a.preco !== null ? moeda(a.preco) : 'Preço n/d' }),
                        variacaoEl(a),
                        url ? el('a', { classe: 'hub-cmp-link', href: url, target: '_blank', rel: 'noopener', texto: 'Ver anúncio ↗' }) : null
                    ])
                ]);
            }))
        ]);
    }

    function freteTexto(c) {
        var partes = [];
        if (c.condicao) { partes.push(c.condicao); }
        partes.push(c.frete_gratis === true ? 'Frete grátis' : (c.frete_gratis === false ? 'Frete pago' : 'Frete n/d'));
        if (c.envio) { partes.push(c.envio); }
        return partes.join(' · ');
    }

    function dataHora(iso) {
        var d = iso ? new Date(iso) : null;
        return d && !isNaN(d) ? d.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : '';
    }

    /*
        Lista dos concorrentes (cartoes): foto, selos, titulo com link,
        vendedor, preco e diferenca, condicao/frete, correspondencia e a
        fonte. Usada no popup e no painel da pagina do anuncio.
    */
    // "Anunciar igual": abre a tela Anunciar produto ja procurando o
    // mesmo produto no catalogo (pelo link ou pelo titulo do concorrente).
    function linkAnunciar(c) {
        var base = document.querySelector('[data-anunciar-base]');
        var termo = c.permalink || c.titulo;
        if (!base || !termo) {
            return null;
        }
        var href = base.getAttribute('data-anunciar-base');
        return el('a', {
            classe: 'hub-cmp-link',
            href: href + (href.indexOf('?') >= 0 ? '&' : '?') + 'q=' + encodeURIComponent(termo) + (c.titulo && c.permalink ? '&nome=' + encodeURIComponent(c.titulo) : ''),
            texto: '+ Anunciar igual'
        });
    }

    function listaConcorrentes(r, aoAtualizar) {
        var d = r.destaques || {};
        var topo = [];

        if (d.posicao) {
            var med = d.posicao.diferenca_mediana;
            topo.push(el('p', { classe: 'hub-cnc-posicao' }, [
                icone('bi-bar-chart'),
                el('strong', { texto: ' ' + d.posicao.texto }),
                med !== null && med !== undefined && Math.abs(med) >= 0.5
                    ? el('span', { texto: ' Você está ' + Math.abs(med).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '% ' + (med > 0 ? 'acima' : 'abaixo') + ' da mediana dos concorrentes.' })
                    : null
            ]));
        }

        var acompanhados = acompanhadosPorId(r);
        var cartoes = r.concorrentes.map(function (c, i) {
            var url = linkSeguro(c.permalink);
            var thumb = linkSeguro(c.thumbnail);
            var m = c.correspondencia || null;
            return el('article', { classe: 'hub-cnc-card' + (d.mais_semelhante === i ? ' semelhante' : '') }, [
                thumb ? el('img', { src: thumb, alt: '', loading: 'lazy', referrerpolicy: 'no-referrer' }) : el('span', { classe: 'hub-cmp-semfoto' }, [icone('bi-image')]),
                el('div', { classe: 'hub-cnc-info' }, [
                    el('div', { classe: 'hub-cnc-selos' }, selos(d, i).map(seloEl)),
                    url ? el('a', { classe: 'hub-cnc-titulo', href: url, target: '_blank', rel: 'noopener', texto: c.titulo, title: c.titulo })
                        : el('span', { classe: 'hub-cnc-titulo', texto: c.titulo }),
                    el('small', { texto: c.vendedor || 'Vendedor não informado' }),
                    el('small', { texto: freteTexto(c) }),
                    m ? el('small', { classe: 'hub-cnc-match' + (m.pontos >= 80 ? ' forte' : ''), title: m.motivo }, [el('strong', { texto: m.rotulo + ' (' + m.pontos + '%)' }), ' · ' + m.motivo]) : null,
                    c.fonte ? el('small', { classe: 'hub-cnc-fonte', texto: 'Fonte: ' + c.fonte }) : null
                ]),
                el('div', { classe: 'hub-cnc-preco' }, [
                    el('strong', { texto: c.preco !== null && c.preco !== undefined ? moeda(c.preco) : 'Preço n/d' }),
                    diferencaEl(c.diferenca),
                    variacaoEl(acompanhados[c.id]),
                    url ? el('a', { classe: 'hub-cmp-link', href: url, target: '_blank', rel: 'noopener', texto: 'Ver anúncio ↗' }) : null,
                    linkAnunciar(c)
                ])
            ]);
        });

        var rodape = null;
        if (r.cache && r.cache.gerado_em) {
            var atualizar = aoAtualizar ? el('button', { type: 'button', classe: 'hub-cnc-atualizar' }, [icone('bi-arrow-clockwise'), ' Atualizar']) : null;
            if (atualizar) { atualizar.addEventListener('click', aoAtualizar); }
            rodape = el('p', { classe: 'hub-cnc-cache' }, [
                el('span', { texto: (r.cache.reaproveitado ? 'Resultado guardado de ' : 'Consultado agora, ') + dataHora(r.cache.gerado_em) + '.' }),
                atualizar
            ]);
        }

        return el('div', { classe: 'hub-cnc' }, topo.concat([el('div', { classe: 'hub-cnc-lista' }, cartoes), rodape]));
    }

    function cabecalhoAnuncio(f, rotulo, meu, placar, melhor, selosLista) {
        var url = linkSeguro(f.permalink);
        var thumb = linkSeguro(f.thumbnail);
        var titulo = url
            ? el('a', { href: url, target: '_blank', rel: 'noopener', texto: f.titulo, title: f.titulo })
            : el('span', { texto: f.titulo, title: f.titulo });

        return el('th', { classe: 'hub-cmp-plano' + (meu ? ' hub-cmp-meu' : '') + (melhor ? ' hub-cmp-melhor' : '') }, [
            meu ? el('span', { classe: 'hub-cmp-selo', texto: 'Seu anúncio' }) : el('span', { classe: 'hub-cmp-rotulo', texto: rotulo }),
            thumb ? el('img', { src: thumb, alt: '', loading: 'lazy', referrerpolicy: 'no-referrer' }) : el('span', { classe: 'hub-cmp-semfoto' }, [icone('bi-image')]),
            el('span', { classe: 'hub-cmp-titulo' }, [titulo]),
            el('strong', { classe: 'hub-cmp-preco', texto: f.preco !== null && f.preco !== undefined ? moeda(f.preco) : 'Preço n/d' }),
            meu ? null : diferencaEl(f.diferenca),
            (selosLista || []).length ? el('span', { classe: 'hub-cnc-selos' }, selosLista.map(seloEl)) : null,
            f.vendedor ? el('small', { texto: f.vendedor + (f.reputacao ? ' · ' + f.reputacao : '') }) : null,
            url ? el('a', { classe: 'hub-cmp-link', href: url, target: '_blank', rel: 'noopener', texto: (meu ? 'Ver meu anúncio' : 'Ver anúncio') + ' ↗' }) : null,
            el('span', { classe: 'hub-cmp-placar' }, [
                el('span', { title: 'Pontos fortes' }, [marca('sim'), ' ' + placar.sim]),
                el('span', { title: 'Atenção' }, [marca('alerta'), ' ' + placar.alerta]),
                el('span', { title: 'Pontos fracos' }, [marca('nao'), ' ' + placar.nao])
            ]),
            melhor ? el('span', { classe: 'hub-cmp-tag-melhor', texto: '★ Mais completo' }) : null,
            f.patrocinado ? el('small', { classe: 'hub-cmp-parcial', texto: 'patrocinado' }) : null,
            f.parcial && !meu ? el('small', { classe: 'hub-cmp-parcial', texto: 'dados parciais', title: 'O Mercado Livre não liberou todos os dados deste anúncio' }) : null
        ]);
    }

    // Simbolo (texto, nao depende da fonte de icones) e explicacao de cada estado.
    var MARCAS = {
        sim: ['✓', 'Ponto forte'],
        nao: ['✕', 'Ponto fraco / falta'],
        alerta: ['!', 'Atenção: mais barato que você'],
        nd: ['–', 'Não disponível'],
        neutro: ['', '']
    };

    function marca(estado) {
        return el('span', { classe: 'hub-cmp-marca marca-' + estado, 'aria-hidden': 'true', texto: (MARCAS[estado] || MARCAS.neutro)[0] });
    }

    function tabelaComparativo(r) {
        var colunas = 1 + r.concorrentes.length;
        var placares = [];
        for (var c = 0; c < colunas; c++) { placares.push({ sim: 0, nao: 0, alerta: 0 }); }
        r.linhas.forEach(function (l) {
            l.celulas.forEach(function (cel, i) { if (placares[i] && placares[i][cel.estado] !== undefined) { placares[i][cel.estado]++; } });
        });
        var notas = placares.map(function (p) { return p.sim - p.nao; });
        var melhor = notas.indexOf(Math.max.apply(null, notas));

        var cab = el('tr', {}, [el('th', { classe: 'hub-cmp-criterio', texto: 'Critério' }), cabecalhoAnuncio(r.meu, 'Você', true, placares[0], melhor === 0, [])]
            .concat(r.concorrentes.map(function (c, i) { return cabecalhoAnuncio(c, 'Concorrente ' + (i + 1), false, placares[i + 1], melhor === i + 1, selos(r.destaques, i)); })));

        var linhas = r.linhas.map(function (l) {
            return el('tr', {}, [el('th', { classe: 'hub-cmp-criterio', texto: l.criterio })].concat(l.celulas.map(function (c, i) {
                return el('td', { classe: 'estado-' + c.estado + (i === 0 ? ' hub-cmp-meu' : ''), title: (MARCAS[c.estado] || MARCAS.neutro)[1] }, [
                    marca(c.estado),
                    el('span', { classe: 'hub-cmp-valor', texto: c.texto })
                ]);
            })));
        });

        var legenda = el('p', { classe: 'hub-cmp-legenda' }, [
            el('span', {}, [marca('sim'), ' ponto forte']),
            el('span', {}, [marca('alerta'), ' atenção (concorrente mais barato)']),
            el('span', {}, [marca('nao'), ' ponto fraco / falta']),
            el('span', {}, [marca('nd'), ' não disponível'])
        ]);

        return el('div', {}, [
            el('div', { classe: 'hub-cmp-tabela-wrap' }, [el('table', { classe: 'hub-cmp-tabela hub-cmp-planos' }, [el('thead', {}, [cab]), el('tbody', {}, linhas)])]),
            legenda
        ]);
    }

    function tabelaAtributos(r) {
        var cab = el('tr', {}, [el('th', { classe: 'hub-cmp-criterio', texto: 'Atributo' }), el('th', { classe: 'hub-cmp-meu', texto: 'Você' })]
            .concat(r.concorrentes.map(function (c, i) { return el('th', { texto: 'Concorrente ' + (i + 1) }); })));

        var linhas = r.atributos.map(function (a) {
            var nome = el('th', { classe: 'hub-cmp-criterio' }, [el('span', { texto: a.nome }), a.obrigatorio ? el('span', { classe: 'hub-tag roxo', texto: 'obrigatório' }) : null]);
            var meu = a.meu === null
                ? el('td', { classe: 'estado-nao hub-cmp-meu' }, [icone('bi-x-circle-fill'), el('span', { texto: 'Falta' })])
                : el('td', { classe: 'estado-sim hub-cmp-meu' }, [el('span', { texto: a.meu })]);

            return el('tr', { classe: a.meu === null ? 'hub-cmp-falta' : '' }, [nome, meu].concat(a.concorrentes.map(function (v) {
                if (v === false) { return el('td', { classe: 'estado-nd', title: 'Ficha não disponível' }, [el('span', { texto: 'n/d' })]); }
                return el('td', { classe: v === null ? 'estado-vazio' : '' }, [el('span', { texto: v === null ? '-' : v })]);
            })));
        });

        return el('div', { classe: 'hub-cmp-tabela-wrap' }, [el('table', { classe: 'hub-cmp-tabela hub-cmp-atributos' }, [el('thead', {}, [cab]), el('tbody', {}, linhas)])]);
    }

    function formularioBusca(r, destaque) {
        var modoAtual = r.modo || 'auto';
        var select = el('select', { 'aria-label': 'Buscar por' }, MODOS.map(function (m) {
            var op = el('option', { value: m[0], texto: m[1] });
            if (m[0] === modoAtual) { op.selected = true; }
            return op;
        }));
        var campo = el('textarea', { rows: '2', 'aria-label': 'O que pesquisar' });
        var dica = el('p', { classe: 'hub-cmp-dica' });
        var botao = el('button', { type: 'submit', classe: 'btn-k btn-k-grad' }, [icone('bi-search'), ' Buscar concorrentes']);

        function ajustar(trocouModo) {
            var modo = select.value;
            dica.textContent = DICAS[modo];
            campo.hidden = modo === 'auto';
            campo.rows = modo === 'links' ? 4 : 2;
            campo.placeholder = modo === 'ean' ? 'Ex.: 7891234567895' : (modo === 'links' ? 'https://produto.mercadolivre.com.br/MLB-...' : 'Ex.: amortecedor porta carro');
            if (trocouModo) {
                campo.value = modo === 'titulo' || modo === 'texto' ? (sugestoes.titulo || '') : (modo === 'ean' ? (sugestoes.ean || '') : '');
                if (!campo.hidden) { campo.focus(); }
            }
        }

        campo.value = modoAtual !== 'auto' ? (r.termo || '') : '';
        select.addEventListener('change', function () { ajustar(true); });
        ajustar(false);

        var form = el('form', { classe: 'hub-cmp-manual' + (destaque ? ' destaque' : '') }, [
            el('h3', {}, [icone('bi-search'), ' Pesquisar concorrentes por']),
            select,
            dica,
            campo,
            botao
        ]);

        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            if (select.value !== 'auto' && !campo.value.trim()) { campo.focus(); return; }
            buscar(select.value, select.value === 'auto' ? '' : campo.value.trim());
        });

        return form;
    }

    document.addEventListener('click', function (ev) {
        var botao = ev.target.closest ? ev.target.closest('[data-comparar]') : null;
        if (botao) {
            ev.preventDefault();
            abrir(botao);
        }
    });

    // ------------------------------------------------------------------
    // Painel da pagina do anuncio: carrega os concorrentes ao abrir.
    // ------------------------------------------------------------------

    function carregarPainel(painel, atualizar) {
        var conteudo = painel.querySelector('.hub-cnc-conteudo') || painel;
        conteudo.replaceChildren(el('p', { classe: 'hub-cnc-carregando' }, [icone('bi-arrow-repeat hub-girando'), ' Buscando concorrentes no Mercado Livre...']));

        var dados = new FormData();
        dados.append('_csrf_token', painel.getAttribute('data-csrf'));
        dados.append('modo', 'auto');
        dados.append('termo', '');
        if (atualizar) { dados.append('atualizar', '1'); }

        fetch(painel.getAttribute('data-concorrentes-auto'), { method: 'POST', body: dados, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json().catch(function () { return { ok: false, erro: 'Resposta inválida do servidor (HTTP ' + r.status + ').' }; }); })
            .then(function (r) {
                if (!r.ok) {
                    conteudo.replaceChildren(
                        el('p', { classe: 'hub-cmp-erro' }, [icone('bi-exclamation-triangle'), el('span', { texto: r.erro || 'Não foi possível buscar os concorrentes.' })]),
                        listaAcompanhados(r.acompanhados) || el('span'),
                        diagnostico(r.passos, false)
                    );
                    return;
                }
                var partes = (r.avisos || []).map(function (a) { return el('p', { classe: 'hub-cmp-aviso', texto: a }); });
                partes.push(listaConcorrentes(r, function () { carregarPainel(painel, true); }));
                conteudo.replaceChildren.apply(conteudo, partes);
            })
            .catch(function () { conteudo.replaceChildren(el('p', { classe: 'hub-cmp-erro', texto: 'Falha de conexão ao buscar os concorrentes.' })); });
    }

    function iniciarPaineis() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-concorrentes-auto]'), function (p) { carregarPainel(p, false); });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciarPaineis);
    } else {
        iniciarPaineis();
    }
})();
