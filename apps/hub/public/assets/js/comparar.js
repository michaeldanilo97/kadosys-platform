/*
    KADOSYS Hub - comparativo com concorrentes.

    Botoes com [data-comparar="URL"] abrem um popup que faz POST nessa
    URL (ver AnuncioController::comparar / Hub\Core\ComparadorConcorrentes)
    e mostra: o que melhorar (por prioridade), pontos fortes, tabela lado
    a lado com ate 5 concorrentes, ficha tecnica e palavras do titulo.
    O vendedor escolhe como pesquisar (automatico, primeira pagina do
    Mercado Livre, titulo, EAN, texto ou links) e ve o diagnostico "Como
    procuramos".

    "Primeira pagina do Mercado Livre": o servidor nao consegue ler o
    site (o Mercado Livre pede verificacao), entao a captura e feita no
    NAVEGADOR do vendedor por um favorito ("Hub: capturar", ver
    capturarNaPagina): na pagina de resultados do Mercado Livre ele le os
    primeiros anuncios e abre o Hub com os dados no "#hubcaptura=...".
    O anuncio comparado fica guardado no localStorage (CHAVE_ALVO).

    Todo texto vindo da API entra via textContent (nunca innerHTML).
*/
(function () {
    'use strict';

    var MODOS = [
        ['auto', 'Automático (catálogo, EAN e título)'],
        ['pagina', 'Primeira página do Mercado Livre (recomendado)'],
        ['titulo', 'Título (na mesma categoria)'],
        ['ean', 'Código de barras (EAN/GTIN)'],
        ['texto', 'Texto livre (todas as categorias)'],
        ['links', 'Links ou códigos dos anúncios']
    ];
    var DICAS = {
        auto: 'Procura no catálogo do Mercado Livre pelo seu produto, pelo código de barras e pelo título.',
        pagina: 'Compara com os primeiros anúncios que aparecem ao pesquisar no Mercado Livre (título, EAN ou o que o comprador digitaria).',
        titulo: 'Edite o título: tire palavras muito específicas (cor, quantidade) para achar mais concorrentes.',
        ean: 'O código de barras do produto (8 a 14 dígitos). Acha exatamente o mesmo item.',
        texto: 'Escreva o que o comprador pesquisaria, ex.: "amortecedor porta carro".',
        links: 'Cole até 5 links de anúncios do Mercado Livre (ou códigos MLB...), um por linha.'
    };
    var NIVEIS = { alta: 'Alta', media: 'Média', baixa: 'Baixa' };
    var CHAVE_ALVO = 'kadosys_hub_cmp_alvo';
    var ALVO_VALIDADE = 6 * 3600 * 1000;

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

    function buscar(modo, termo) {
        corpo.replaceChildren(el('div', { classe: 'hub-cmp-carregando' }, [
            icone('bi-arrow-repeat hub-girando'),
            el('strong', { texto: modo === 'links' || modo === 'pagina' ? 'Comparando com os anúncios do Mercado Livre...' : 'Buscando concorrentes no Mercado Livre...' }),
            el('span', { texto: 'Isso pode levar alguns segundos.' })
        ]));

        var dados = new FormData();
        dados.append('_csrf_token', atual.csrf);
        dados.append('modo', modo);
        dados.append('termo', termo);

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
        // Busca automatica sem resultado: sugere a captura da primeira pagina.
        if (r.modo === 'auto') { r = Object.assign({}, r, { modo: 'pagina', termo: sugestoes.titulo || '' }); }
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

        // O que melhorar
        if (r.melhorias.length) {
            partes.push(secao('O que melhorar no seu anúncio', 'bi-lightbulb', [
                el('ul', { classe: 'hub-cmp-melhorias' }, r.melhorias.map(function (m) {
                    return el('li', { classe: 'nivel-' + m.nivel }, [
                        el('span', { classe: 'hub-cmp-nivel', texto: NIVEIS[m.nivel] || m.nivel }),
                        el('div', {}, [el('strong', { texto: m.titulo }), el('p', { texto: m.detalhe })])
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

    function cabecalhoAnuncio(f, rotulo, meu, placar, melhor) {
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
            f.vendedor ? el('small', { texto: f.vendedor + (f.reputacao ? ' · ' + f.reputacao : '') }) : null,
            url ? el('a', { classe: 'hub-cmp-link', href: url, target: '_blank', rel: 'noopener', texto: (meu ? 'Ver meu anúncio' : (f.produto ? 'Ver produto' : 'Ver anúncio')) + ' ↗' }) : null,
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

        var cab = el('tr', {}, [el('th', { classe: 'hub-cmp-criterio', texto: 'Critério' }), cabecalhoAnuncio(r.meu, 'Você', true, placares[0], melhor === 0)]
            .concat(r.concorrentes.map(function (c, i) { return cabecalhoAnuncio(c, 'Concorrente ' + (i + 1), false, placares[i + 1], melhor === i + 1); })));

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
        var passosPagina = instrucoesPagina();

        function ajustar(trocouModo) {
            var modo = select.value;
            dica.textContent = DICAS[modo];
            campo.hidden = modo === 'auto';
            passosPagina.hidden = modo !== 'pagina';
            botao.replaceChildren(icone(modo === 'pagina' ? 'bi-box-arrow-up-right' : 'bi-search'), modo === 'pagina' ? ' Pesquisar no Mercado Livre' : ' Buscar concorrentes');
            campo.rows = modo === 'links' ? 4 : 2;
            campo.placeholder = modo === 'ean' ? 'Ex.: 7891234567895' : (modo === 'links' ? 'https://produto.mercadolivre.com.br/MLB-...' : 'Ex.: amortecedor porta carro');
            if (trocouModo) {
                campo.value = modo === 'titulo' || modo === 'texto' || modo === 'pagina' ? (sugestoes.titulo || '') : (modo === 'ean' ? (sugestoes.ean || '') : '');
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
            passosPagina,
            botao
        ]);

        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            if (select.value !== 'auto' && !campo.value.trim()) { campo.focus(); return; }
            if (select.value === 'pagina') { pesquisarNoMercadoLivre(campo.value.trim()); return; }
            buscar(select.value, select.value === 'auto' ? '' : campo.value.trim());
        });

        return form;
    }

    // ------------------------------------------------------------------
    // Captura da primeira pagina do Mercado Livre (no navegador)
    // ------------------------------------------------------------------

    function instrucoesPagina() {
        var favorito = el('a', {
            classe: 'hub-cmp-favorito',
            href: linkDoFavorito(),
            title: 'Arraste este botão para a barra de favoritos do navegador'
        }, [icone('bi-bookmark-star-fill'), ' Hub: capturar']);
        favorito.addEventListener('click', function (ev) {
            ev.preventDefault();
            window.alert('Arraste o botão "Hub: capturar" para a barra de favoritos do navegador (Ctrl+Shift+B mostra a barra). Depois use-o na página de resultados do Mercado Livre.');
        });

        return el('ol', { classe: 'hub-cmp-instrucoes' }, [
            el('li', {}, [el('span', { texto: 'Só na primeira vez: arraste ' }), favorito, el('span', { texto: ' para a barra de favoritos do navegador.' })]),
            el('li', { texto: 'Clique em "Pesquisar no Mercado Livre": a busca abre em outra aba.' }),
            el('li', { texto: 'Na página de resultados, clique no favorito "Hub: capturar". A comparação abre aqui no Hub.' })
        ]);
    }

    function pesquisarNoMercadoLivre(termo) {
        try {
            localStorage.setItem(CHAVE_ALVO, JSON.stringify({ url: atual.url, csrf: atual.csrf, titulo: atual.titulo, ts: Date.now() }));
        } catch (e) { /* sem localStorage: a captura pede pra abrir o comparador de novo */ }

        var slug = termo.toLowerCase().replace(/[\s\/]+/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '');
        window.open('https://lista.mercadolivre.com.br/' + encodeURIComponent(slug).replace(/%2D/gi, '-'), '_blank', 'noopener');
    }

    function linkDoFavorito() {
        // Endereco do Hub (com a subpasta, se houver) tirado da URL do comparador.
        var base = location.origin + String((atual && atual.url) || '').replace(/\/dashboard\/anuncios\/.*$/, '');
        return 'javascript:' + encodeURIComponent('(' + capturarNaPagina.toString() + ')(' + JSON.stringify(base) + ');void 0;');
    }

    /*
        Roda na pagina do MERCADO LIVRE (favorito), nao no Hub: nada de
        variaveis de fora, nada de comentario de linha (o favorito vira
        uma linha so). Le os primeiros resultados da busca e abre o Hub.
    */
    function capturarNaPagina(H) {
        if (!/mercadoli(vre|bre)\./i.test(location.hostname)) { alert('Abra a pesquisa no Mercado Livre e clique de novo no favorito "Hub: capturar".'); return; }
        function tx(e) { return e ? (e.textContent || '').replace(/\s+/g, ' ').trim() : ''; }
        function valor(c) {
            if (!c) { return null; }
            var f = c.querySelector('.andes-money-amount__fraction'), ct = c.querySelector('.andes-money-amount__cents');
            if (!f) { return null; }
            var n = parseFloat(tx(f).replace(/\./g, '') + '.' + (ct ? tx(ct).replace(/\D/g, '') : '0'));
            return isNaN(n) ? null : n;
        }
        var lista = document.querySelectorAll('li.ui-search-layout__item');
        if (!lista.length) { lista = document.querySelectorAll('.poly-card, .ui-search-result__wrapper'); }
        var itens = [], vistos = {};
        for (var k = 0; k < lista.length && itens.length < 10; k++) {
            var c = lista[k], id = null, prod = null, link = '';
            var as = c.querySelectorAll('a[href]');
            for (var j = 0; j < as.length && !id; j++) {
                var h = as[j].href;
                try { h = decodeURIComponent(h); } catch (e) { h = as[j].href; }
                var m = h.match(/[?&#]wid=(ML[A-Z])-?(\d{6,})/i) || h.match(/\/(ML[A-Z])-(\d{6,})/i);
                if (m) { id = (m[1] + m[2]).toUpperCase(); link = as[j].href.split('#')[0]; }
                else if (!prod) { var p = h.match(/\/p\/(ML[A-Z]\d{5,})/i); if (p) { prod = p[1].toUpperCase(); link = as[j].href.split('#')[0]; } }
            }
            id = id || prod;
            if (!id || vistos[id]) { continue; }
            vistos[id] = 1;
            var t = tx(c);
            var agora = c.querySelector('.poly-price__current .andes-money-amount, .ui-search-price__second-line .andes-money-amount') || c.querySelector('.andes-money-amount:not(.andes-money-amount--previous)');
            if (agora && agora.closest('s')) { agora = null; }
            var ant = c.querySelector('s.andes-money-amount--previous, .andes-money-amount--previous');
            var img = c.querySelector('img');
            var nota = c.querySelector('.poly-reviews__rating, .ui-search-reviews__rating-number');
            var qtd = c.querySelector('.poly-reviews__total, .ui-search-reviews__amount');
            var loja = c.querySelector('.poly-component__seller, .ui-search-official-store-label');
            var vend = t.match(/\+?\s*([\d.]+)\s*(mil)?\s*vendid/i);
            itens.push({
                id: id,
                link: link,
                titulo: tx(c.querySelector('.poly-component__title, .ui-search-item__title, h2, h3')),
                preco: valor(agora),
                preco_original: valor(ant),
                thumb: img ? (img.getAttribute('data-src') || img.currentSrc || img.src || '') : '',
                frete_gratis: /frete gr[aá]tis|chegar[aá] gr[aá]tis|envio gr[aá]tis/i.test(t),
                full: !!c.querySelector('[aria-label="FULL"], [aria-label="Full"], [class*="full-icon"], [class*="icon-full"]') || /\bFULL\b/.test(t),
                sem_juros: /sem juros/i.test(t),
                nota: nota ? parseFloat(tx(nota).replace(',', '.')) : null,
                avaliacoes: qtd ? (parseInt(tx(qtd).replace(/\D/g, ''), 10) || 0) : null,
                vendidos: vend ? parseInt(vend[1].replace(/\./g, ''), 10) * (vend[2] ? 1000 : 1) : null,
                loja: tx(loja).replace(/^(por|vendido por)\s+/i, ''),
                patrocinado: /patrocinado/i.test(t)
            });
        }
        if (!itens.length) { alert('Não encontramos resultados nesta página. Faça uma pesquisa no Mercado Livre e, na lista de resultados, clique de novo no favorito.'); return; }
        var campo = document.querySelector('input[name="as_word"], input.nav-search-input');
        var dados = { v: 1, q: campo && campo.value ? campo.value : document.title, url: location.href.split('#')[0], itens: itens };
        window.open(H + '/dashboard/anuncios#hubcaptura=' + encodeURIComponent(JSON.stringify(dados)), '_blank');
    }

    /** O Hub foi aberto pelo favorito com os resultados capturados no "#hubcaptura=". */
    function receberCaptura() {
        var h = location.hash || '';
        if (h.indexOf('#hubcaptura=') !== 0) { return; }

        var json = '';
        try { json = decodeURIComponent(h.slice(12)); JSON.parse(json); } catch (e) { return; }
        history.replaceState(null, '', location.pathname + location.search);

        var alvo = null;
        try { alvo = JSON.parse(localStorage.getItem(CHAVE_ALVO) || 'null'); } catch (e) { alvo = null; }

        var csrfPagina = document.querySelector('[data-csrf]');
        if (alvo && csrfPagina) { alvo.csrf = csrfPagina.getAttribute('data-csrf'); }

        if (!alvo || !alvo.url || Date.now() - (alvo.ts || 0) > ALVO_VALIDADE) {
            abrirCom({ url: '', csrf: '', titulo: 'Captura do Mercado Livre' }, null, '');
            mostrarErro({ erro: 'Não sabemos com qual anúncio comparar. Abra o anúncio aqui no Hub, clique em "Comparar com concorrentes", escolha "Primeira página do Mercado Livre" e clique em "Pesquisar no Mercado Livre". Depois use o favorito de novo.', modo: 'pagina', termo: '' });
            return;
        }

        abrirCom(alvo, 'pagina', json);
    }

    document.addEventListener('click', function (ev) {
        var botao = ev.target.closest ? ev.target.closest('[data-comparar]') : null;
        if (botao) {
            ev.preventDefault();
            abrir(botao);
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', receberCaptura);
    } else {
        receberCaptura();
    }
})();
