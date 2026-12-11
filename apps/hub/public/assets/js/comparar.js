/*
    KADOSYS Hub - comparativo com concorrentes.

    Botoes com [data-comparar="URL"] abrem um popup que faz POST nessa
    URL (ver AnuncioController::comparar / Hub\Core\ComparadorConcorrentes)
    e mostra: o que melhorar (por prioridade), pontos fortes, tabela lado
    a lado com ate 5 concorrentes, ficha tecnica e palavras do titulo.
    O vendedor escolhe como pesquisar (automatico, titulo, EAN, texto ou
    links) e ve o diagnostico "Como procuramos".

    Todo texto vindo da API entra via textContent (nunca innerHTML).
*/
(function () {
    'use strict';

    var MODOS = [
        ['auto', 'Automático (catálogo, EAN e título)'],
        ['titulo', 'Título (na mesma categoria)'],
        ['ean', 'Código de barras (EAN/GTIN)'],
        ['texto', 'Texto livre (todas as categorias)'],
        ['links', 'Links ou códigos dos anúncios']
    ];
    var DICAS = {
        auto: 'Procura no catálogo do Mercado Livre pelo seu produto, pelo código de barras e pelo título.',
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
        fechar();
        atual = {
            url: botao.getAttribute('data-comparar'),
            csrf: botao.getAttribute('data-csrf'),
            titulo: botao.getAttribute('data-comparar-titulo') || ''
        };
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

        buscar('auto', '');
    }

    function buscar(modo, termo) {
        corpo.replaceChildren(el('div', { classe: 'hub-cmp-carregando' }, [
            icone('bi-arrow-repeat hub-girando'),
            el('strong', { texto: modo === 'links' ? 'Comparando com os anúncios informados...' : 'Buscando concorrentes no Mercado Livre...' }),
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

    function cabecalhoAnuncio(f, rotulo, meu) {
        var url = linkSeguro(f.permalink);
        var thumb = linkSeguro(f.thumbnail);
        var titulo = url
            ? el('a', { href: url, target: '_blank', rel: 'noopener', texto: f.titulo, title: f.titulo })
            : el('span', { texto: f.titulo, title: f.titulo });

        return el('th', { classe: meu ? 'hub-cmp-meu' : '' }, [
            el('span', { classe: 'hub-cmp-rotulo', texto: rotulo }),
            thumb ? el('img', { src: thumb, alt: '', loading: 'lazy', referrerpolicy: 'no-referrer' }) : el('span', { classe: 'hub-cmp-semfoto' }, [icone('bi-image')]),
            el('span', { classe: 'hub-cmp-titulo' }, [titulo]),
            f.vendedor ? el('small', { texto: f.vendedor + (f.reputacao ? ' · ' + f.reputacao : '') }) : null,
            f.parcial && !meu ? el('small', { classe: 'hub-cmp-parcial', texto: 'dados parciais', title: 'O Mercado Livre não liberou todos os dados deste anúncio' }) : null
        ]);
    }

    function tabelaComparativo(r) {
        var cab = el('tr', {}, [el('th', { classe: 'hub-cmp-criterio', texto: 'Critério' }), cabecalhoAnuncio(r.meu, 'Você', true)]
            .concat(r.concorrentes.map(function (c, i) { return cabecalhoAnuncio(c, 'Concorrente ' + (i + 1), false); })));

        var linhas = r.linhas.map(function (l) {
            return el('tr', {}, [el('th', { classe: 'hub-cmp-criterio', texto: l.criterio })].concat(l.celulas.map(function (c, i) {
                var marca = c.estado === 'sim' ? icone('bi-check-circle-fill') : (c.estado === 'nao' ? icone('bi-x-circle-fill') : (c.estado === 'alerta' ? icone('bi-arrow-down-circle-fill') : null));
                return el('td', { classe: 'estado-' + c.estado + (i === 0 ? ' hub-cmp-meu' : ''), title: c.estado === 'alerta' ? 'Mais barato que você' : '' }, [marca, el('span', { texto: c.texto })]);
            })));
        });

        return el('div', { classe: 'hub-cmp-tabela-wrap' }, [el('table', { classe: 'hub-cmp-tabela' }, [el('thead', {}, [cab]), el('tbody', {}, linhas)])]);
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
})();
