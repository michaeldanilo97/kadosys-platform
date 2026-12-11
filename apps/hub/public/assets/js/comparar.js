/*
    KADOSYS Hub - comparativo com concorrentes.

    Botoes com [data-comparar="URL"] abrem um popup que faz POST nessa
    URL (ver AnuncioController::comparar / Hub\Core\ComparadorConcorrentes)
    e mostra: o que melhorar (por prioridade), pontos fortes, tabela lado
    a lado com ate 5 concorrentes, ficha tecnica e palavras do titulo.
    O vendedor pode colar links de outros anuncios e comparar de novo.

    Todo texto vindo da API entra via textContent (nunca innerHTML).
*/
(function () {
    'use strict';

    var ORIGENS = {
        'catalogo': 'Concorrentes do mesmo produto no catálogo do Mercado Livre.',
        'busca': 'Concorrentes encontrados pela busca do Mercado Livre (título e categoria parecidos).',
        'catalogo+busca': 'Concorrentes do mesmo produto no catálogo e da busca do Mercado Livre.',
        'manual': 'Anúncios que você informou.'
    };
    var NIVEIS = { alta: 'Alta', media: 'Média', baixa: 'Baixa' };

    var overlay = null;
    var corpo = null;
    var atual = null;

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

        buscar('');
    }

    function buscar(concorrentes) {
        corpo.replaceChildren(el('div', { classe: 'hub-cmp-carregando' }, [
            icone('bi-arrow-repeat hub-girando'),
            el('strong', { texto: concorrentes ? 'Comparando com os anúncios informados...' : 'Buscando concorrentes no Mercado Livre...' }),
            el('span', { texto: 'Isso pode levar alguns segundos.' })
        ]));

        var dados = new FormData();
        dados.append('_csrf_token', atual.csrf);
        dados.append('concorrentes', concorrentes);

        fetch(atual.url, { method: 'POST', body: dados, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json().catch(function () { return { ok: false, erro: 'Resposta inválida do servidor (HTTP ' + r.status + ').' }; }); })
            .then(function (r) { if (overlay) { r.ok ? mostrar(r, concorrentes) : mostrarErro(r.erro || 'Erro ao comparar.', concorrentes); } })
            .catch(function () { if (overlay) { mostrarErro('Falha de conexão. Verifique sua internet e tente de novo.', concorrentes); } });
    }

    function mostrarErro(mensagem, concorrentes) {
        corpo.replaceChildren(
            el('div', { classe: 'hub-cmp-erro' }, [icone('bi-exclamation-triangle'), el('span', { texto: mensagem })]),
            formularioManual(concorrentes, true)
        );
    }

    function secao(titulo, iconeNome, filhos) {
        return el('section', { classe: 'hub-cmp-secao' }, [el('h3', {}, [icone(iconeNome), ' ' + titulo])].concat(filhos));
    }

    function mostrar(r, concorrentes) {
        var partes = [];

        partes.push(el('p', { classe: 'hub-cmp-origem' }, [icone('bi-info-circle'), ' ' + (ORIGENS[r.origem] || ORIGENS.busca)]));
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

        partes.push(formularioManual(concorrentes, false));
        corpo.replaceChildren.apply(corpo, partes);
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
            f.vendedor ? el('small', { texto: f.vendedor + (f.reputacao ? ' · ' + f.reputacao : '') }) : null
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
                return el('td', { classe: v === null ? 'estado-vazio' : '' }, [el('span', { texto: v === null ? '-' : v })]);
            })));
        });

        return el('div', { classe: 'hub-cmp-tabela-wrap' }, [el('table', { classe: 'hub-cmp-tabela hub-cmp-atributos' }, [el('thead', {}, [cab]), el('tbody', {}, linhas)])]);
    }

    function formularioManual(valor, destaque) {
        var campo = el('textarea', { rows: '3', placeholder: 'Cole até 5 links ou códigos (MLB...) de anúncios concorrentes, um por linha', 'aria-label': 'Links dos concorrentes' });
        campo.value = valor || '';
        var botao = el('button', { type: 'submit', classe: 'btn-k btn-k-grad' }, [icone('bi-arrow-repeat'), ' Comparar']);
        var form = el('form', { classe: 'hub-cmp-manual' + (destaque ? ' destaque' : '') }, [
            el('h3', {}, [icone('bi-link-45deg'), ' Comparar com outros anúncios']),
            el('p', { classe: 'hub-cmp-dica', texto: 'Quer escolher os concorrentes? Copie o link dos anúncios no Mercado Livre e cole aqui. Deixe vazio para a busca automática.' }),
            campo,
            botao
        ]);

        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            buscar(campo.value.trim());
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
