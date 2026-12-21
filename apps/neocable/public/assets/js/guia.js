/* Guia de aplicacao dos cabos: player das cenas, busca e desafio. */
(function () {
    'use strict';

    var CHAVE = 'neoGuia';
    var progresso = function () { try { return JSON.parse(localStorage.getItem(CHAVE) || '{}') || {}; } catch (e) { return {}; } };
    var guardar = function (id, estrelas) {
        var p = progresso();
        if (!p[id] || (p[id].estrelas || 0) < estrelas) { p[id] = { estrelas: estrelas, em: Date.now() }; }
        try { localStorage.setItem(CHAVE, JSON.stringify(p)); } catch (e) { /* sem espaco */ }
    };
    var estrelasHtml = function (n, total) {
        var s = ''; for (var i = 0; i < (total || 3); i++) { s += '<span class="' + (i < n ? 'cheia' : '') + '">★</span>'; } return s;
    };
    var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };

    /* ---------- som ---------- */
    var somLigado = localStorage.getItem('neoGuiaSom') !== '0';
    var ctx = null;
    var tocar = function (tipo) {
        if (!somLigado) { return; }
        try {
            ctx = ctx || new (window.AudioContext || window.webkitAudioContext)();
            var notas = tipo === 'ok' ? [660, 880] : tipo === 'fim' ? [523, 659, 784, 1046] : tipo === 'passo' ? [520] : [220, 180];
            notas.forEach(function (f, i) {
                var o = ctx.createOscillator(); var g = ctx.createGain();
                o.type = tipo === 'erro' ? 'square' : 'sine'; o.frequency.value = f;
                var t0 = ctx.currentTime + i * 0.11;
                g.gain.setValueAtTime(0.0001, t0); g.gain.exponentialRampToValueAtTime(tipo === 'erro' ? 0.04 : 0.09, t0 + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t0 + 0.22);
                o.connect(g); g.connect(ctx.destination); o.start(t0); o.stop(t0 + 0.25);
            });
        } catch (e) { /* sem audio */ }
    };
    document.querySelectorAll('[data-som]').forEach(function (b) {
        var pintar = function () { b.textContent = somLigado ? '🔊' : '🔇'; b.setAttribute('aria-pressed', somLigado ? 'true' : 'false'); };
        pintar();
        b.addEventListener('click', function () { somLigado = !somLigado; localStorage.setItem('neoGuiaSom', somLigado ? '1' : '0'); pintar(); });
    });

    var confete = function (alvo) {
        if (!alvo) { return; }
        alvo.innerHTML = '';
        var cores = ['#F59E0B', '#14B8A6', '#3B82F6', '#EF4444', '#A855F7', '#22C55E'];
        for (var i = 0; i < 70; i++) {
            var s = document.createElement('i');
            s.style.left = (Math.random() * 100) + '%';
            s.style.background = cores[i % cores.length];
            s.style.animationDelay = (Math.random() * 0.6) + 's';
            s.style.animationDuration = (1.8 + Math.random() * 1.4) + 's';
            s.style.transform = 'rotate(' + (Math.random() * 360) + 'deg)';
            alvo.appendChild(s);
        }
    };

    /* ---------- player da cena ---------- */
    var raiz = document.querySelector('[data-guia]');
    if (raiz) {
        var G = JSON.parse(raiz.getAttribute('data-guia'));
        var svg = raiz.querySelector('[data-guia-svg]');
        var q = function (s) { return raiz.querySelector(s); };
        var hud = { tipo: q('[data-hud-tipo]'), titulo: q('[data-hud-titulo]'), texto: q('[data-hud-texto]'), opcoes: q('[data-hud-opcoes]'), feedback: q('[data-hud-feedback]'),
            voltar: q('[data-voltar]'), proximo: q('[data-proximo]'), dica: q('[data-dica]'), caixa: q('[data-hud]') };
        var passos = G.passos;
        var i = 0; var erros = 0; var extras = {}; var resolvido = {}; var vistos = {};
        var modo = 'passos'; var qi = 0; var respondida = false;
        var vb = [0, 0, 1200, 600]; var anim = null; var timerDica = null; var classesAtuais = [];
        var reduzido = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        var camera = function (alvo) {
            alvo = alvo || [0, 0, 1200, 600];
            if (anim) { cancelAnimationFrame(anim); }
            var de = vb.slice(); var t0 = null; var dur = reduzido ? 1 : 900;
            var passo = function (t) {
                if (t0 === null) { t0 = t; }
                var k = Math.min(1, (t - t0) / dur); var e = k < 0.5 ? 4 * k * k * k : 1 - Math.pow(-2 * k + 2, 3) / 2;
                vb = de.map(function (v, n) { return v + (alvo[n] - v) * e; });
                svg.setAttribute('viewBox', vb.map(function (v) { return v.toFixed(1); }).join(' '));
                if (k < 1) { anim = requestAnimationFrame(passo); }
            };
            anim = requestAnimationFrame(passo);
        };

        var estadoAte = function (n) {
            var grupos = {};
            for (var k = 0; k <= n && k < passos.length; k++) {
                // "grupo:valor" continua valendo nos passos seguintes; estado simples vale so no proprio passo
                (passos[k].estado || []).forEach(function (e) { if (k === n || e.indexOf(':') > 0) { grupos[e.split(':')[0]] = e.replace(':', '-'); } });
                if (extras[k]) { grupos[extras[k].split(':')[0]] = extras[k].replace(':', '-'); }
            }
            return Object.keys(grupos).map(function (g) { return grupos[g]; });
        };
        var aplicarEstado = function (lista) {
            classesAtuais.forEach(function (c) { svg.classList.remove(c); });
            lista.forEach(function (c) { svg.classList.add(c); });
            classesAtuais = lista.slice();
        };
        var focar = function (ids) {
            svg.querySelectorAll('.g-foco').forEach(function (el) { el.classList.remove('g-foco'); });
            (ids || []).forEach(function (id) { var el = svg.querySelector('#' + id); if (el) { el.classList.add('g-foco'); } });
        };
        var feedback = function (texto, tipo) {
            hud.feedback.hidden = !texto;
            hud.feedback.className = 'guia-feedback' + (tipo ? ' ' + tipo : '');
            hud.feedback.textContent = texto || '';
        };
        var pintarPontos = function () { var p = q('[data-pontos]'); if (p) { p.textContent = '✦ ' + erros + (erros === 1 ? ' erro' : ' erros'); } };
        var pintarProgresso = function () {
            var ol = q('[data-progresso]'); if (!ol) { return; }
            var total = passos.length + 1; var html = '';
            for (var k = 0; k < total; k++) {
                var cls = modo !== 'passos' ? (k < passos.length ? 'feito' : 'atual') : (k < i ? 'feito' : (k === i ? 'atual' : ''));
                html += '<li class="' + cls + '" title="' + (k < passos.length ? esc(passos[k].titulo) : 'Quiz') + '"></li>';
            }
            ol.innerHTML = html;
        };
        var marcaClique = function (ev, ok) {
            try {
                var pt = svg.createSVGPoint(); pt.x = ev.clientX; pt.y = ev.clientY;
                var p = pt.matrixTransform(svg.getScreenCTM().inverse());
                var c = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                c.setAttribute('cx', p.x); c.setAttribute('cy', p.y); c.setAttribute('r', 6);
                c.setAttribute('class', 'g-onda-clique ' + (ok ? 'ok' : 'erro'));
                svg.appendChild(c); setTimeout(function () { c.remove(); }, 900);
            } catch (e) { /* ignora */ }
        };

        var podeAvancar = function () { var p = passos[i]; return p.tipo === 'info' || !!resolvido[i]; };
        var renderPasso = function () {
            modo = 'passos';
            var p = passos[i];
            clearTimeout(timerDica);
            camera(p.camera);
            aplicarEstado(estadoAte(i));
            focar(p.foco);
            svg.classList.toggle('modo-alvo', (p.tipo === 'clique' || p.tipo === 'explorar') && !resolvido[i]);
            var rotulo = { info: 'Passo', clique: '🎯 Missão', escolha: '🤔 Desafio', explorar: '🔍 Explore' }[p.tipo] || 'Passo';
            hud.tipo.textContent = rotulo + ' · ' + (i + 1) + ' de ' + passos.length;
            hud.titulo.textContent = p.titulo;
            hud.texto.textContent = p.texto;
            hud.opcoes.innerHTML = '';
            feedback('', '');
            hud.caixa.className = 'guia-hud tipo-' + p.tipo;
            hud.dica.hidden = true;

            if (p.tipo === 'clique') {
                if (resolvido[i]) { feedback(p.acerto, 'ok'); } else if (p.dica) { timerDica = setTimeout(function () { hud.dica.hidden = false; }, 7000); }
            }
            if (p.tipo === 'explorar') {
                vistos[i] = vistos[i] || {};
                svg.querySelectorAll('.g-tile').forEach(function (t) { t.classList.toggle('visto', !!vistos[i][t.getAttribute('data-alvo')]); });
                var lista = document.createElement('ul'); lista.className = 'guia-explorar';
                p.alvos.forEach(function (a) {
                    var li = document.createElement('li'); li.setAttribute('data-explorado', a);
                    li.className = vistos[i][a] ? 'visto' : '';
                    li.textContent = vistos[i][a] ? p.textos[a] : '…';
                    lista.appendChild(li);
                });
                hud.opcoes.appendChild(lista);
            }
            if (p.tipo === 'escolha') {
                p.opcoes.forEach(function (o, n) {
                    var b = document.createElement('button'); b.type = 'button'; b.className = 'guia-opcao';
                    b.innerHTML = '<strong>' + esc(o.texto) + '</strong>' + (o.detalhe ? '<small>' + esc(o.detalhe) + '</small>' : '');
                    if (resolvido[i]) { b.disabled = true; if (o.certo) { b.classList.add('certo'); } }
                    b.addEventListener('click', function () {
                        if (resolvido[i]) { return; }
                        if (o.certo) {
                            resolvido[i] = true; b.classList.add('certo'); tocar('ok'); feedback(o.explica, 'ok');
                            if (o.estado) { extras[i] = o.estado; aplicarEstado(estadoAte(i)); }
                            hud.opcoes.querySelectorAll('button').forEach(function (x) { x.disabled = true; });
                            atualizarBotoes();
                        } else {
                            erros++; pintarPontos(); b.classList.add('errado'); b.disabled = true; tocar('erro'); feedback(o.explica, 'erro');
                            hud.caixa.classList.remove('tremer'); void hud.caixa.offsetWidth; hud.caixa.classList.add('tremer');
                        }
                    });
                    hud.opcoes.appendChild(b);
                    if (n === 0 && !resolvido[i]) { setTimeout(function () { b.focus({ preventScroll: true }); }, 50); }
                });
                if (resolvido[i]) { var certa = p.opcoes.filter(function (o) { return o.certo; })[0]; feedback(certa ? certa.explica : '', 'ok'); }
            }
            pintarProgresso();
            atualizarBotoes();
        };
        var atualizarBotoes = function () {
            hud.voltar.disabled = modo === 'passos' ? i === 0 : false;
            if (modo === 'passos') {
                hud.proximo.disabled = !podeAvancar();
                hud.proximo.textContent = i === passos.length - 1 ? 'Ir para o quiz →' : 'Próximo →';
            }
        };

        svg.addEventListener('click', function (ev) {
            if (modo !== 'passos') { return; }
            var p = passos[i]; var el = ev.target.closest('[data-alvo]');
            if (!el || resolvido[i]) { return; }
            var alvo = el.getAttribute('data-alvo');
            if (p.tipo === 'clique') {
                if (alvo === p.alvo) {
                    resolvido[i] = true; marcaClique(ev, true); tocar('ok'); feedback(p.acerto, 'ok');
                    svg.classList.remove('modo-alvo'); clearTimeout(timerDica); hud.dica.hidden = true;
                    svg.querySelectorAll('[data-alvo="' + p.alvo + '"]').forEach(function (x) { x.classList.add('g-foco'); });
                    atualizarBotoes();
                } else {
                    erros++; pintarPontos(); marcaClique(ev, false); tocar('erro');
                    feedback((p.erros && p.erros[alvo]) || 'Ainda não. Tente outra parte da cena.', 'erro');
                }
            } else if (p.tipo === 'explorar' && p.alvos.indexOf(alvo) >= 0) {
                vistos[i] = vistos[i] || {};
                if (!vistos[i][alvo]) { tocar('passo'); }
                vistos[i][alvo] = true; el.classList.add('visto'); marcaClique(ev, true);
                var li = hud.opcoes.querySelector('[data-explorado="' + alvo + '"]'); if (li) { li.className = 'visto atual'; li.textContent = p.textos[alvo]; }
                hud.opcoes.querySelectorAll('[data-explorado]').forEach(function (x) { if (x !== li) { x.classList.remove('atual'); } });
                if (p.alvos.every(function (a) { return vistos[i][a]; })) { resolvido[i] = true; svg.classList.remove('modo-alvo'); feedback('Você viu todos. Pode seguir!', 'ok'); tocar('ok'); }
                atualizarBotoes();
            }
        });

        /* quiz final da cena */
        var renderQuiz = function () {
            modo = 'quiz'; respondida = false;
            var item = G.quiz[qi];
            svg.classList.remove('modo-alvo'); focar([]);
            camera([0, 0, 1200, 600]);
            hud.caixa.className = 'guia-hud tipo-quiz';
            hud.tipo.textContent = '🏁 Quiz rápido · ' + (qi + 1) + ' de ' + G.quiz.length;
            hud.titulo.textContent = item.p; hud.texto.textContent = '';
            hud.opcoes.innerHTML = ''; feedback('', ''); hud.dica.hidden = true;
            item.o.forEach(function (txt, n) {
                var b = document.createElement('button'); b.type = 'button'; b.className = 'guia-opcao'; b.innerHTML = '<strong>' + esc(txt) + '</strong>';
                b.addEventListener('click', function () {
                    if (respondida) { return; }
                    respondida = true;
                    hud.opcoes.querySelectorAll('button').forEach(function (x, m) { x.disabled = true; if (m === item.c) { x.classList.add('certo'); } });
                    if (n === item.c) { tocar('ok'); feedback('Certo! ' + item.e, 'ok'); } else { erros++; pintarPontos(); b.classList.add('errado'); tocar('erro'); feedback('Não foi dessa vez. ' + item.e, 'erro'); }
                    hud.proximo.disabled = false;
                });
                hud.opcoes.appendChild(b);
            });
            hud.proximo.disabled = true;
            hud.proximo.textContent = qi === G.quiz.length - 1 ? 'Ver resultado ★' : 'Próxima pergunta →';
            pintarProgresso();
            hud.voltar.disabled = false;
        };
        var finalizar = function () {
            modo = 'final';
            var estrelas = erros === 0 ? 3 : (erros <= 2 ? 2 : 1);
            guardar(G.id, estrelas);
            aplicarEstado(estadoAte(passos.length - 1).filter(function (c) { return c !== 'mostra-corte'; }));
            camera([0, 0, 1200, 600]);
            var fim = q('[data-final]'); fim.hidden = false;
            q('[data-estrelas]').innerHTML = estrelasHtml(estrelas);
            q('[data-final-titulo]').textContent = estrelas === 3 ? 'Perfeito! Você domina esta aplicação.' : (estrelas === 2 ? 'Muito bem!' : 'Concluído! Jogue de novo para ganhar mais estrelas.');
            q('[data-final-texto]').textContent = erros === 0 ? 'Nenhum erro em toda a partida.' : (erros + (erros === 1 ? ' erro' : ' erros') + ' nesta partida.');
            hud.caixa.hidden = true;
            tocar('fim'); if (!reduzido) { confete(q('[data-confete]')); }
        };

        hud.proximo.addEventListener('click', function () {
            if (modo === 'passos') {
                if (!podeAvancar()) { return; }
                if (i < passos.length - 1) { i++; tocar('passo'); renderPasso(); } else { qi = 0; renderQuiz(); }
            } else if (modo === 'quiz') {
                if (!respondida) { return; }
                if (qi < G.quiz.length - 1) { qi++; renderQuiz(); } else { finalizar(); }
            }
        });
        hud.voltar.addEventListener('click', function () {
            if (modo === 'quiz') { if (qi > 0) { qi--; renderQuiz(); } else { i = passos.length - 1; renderPasso(); } return; }
            if (i > 0) { i--; renderPasso(); }
        });
        hud.dica.addEventListener('click', function () { feedback('💡 ' + (passos[i].dica || ''), 'dica'); hud.dica.hidden = true; });
        q('[data-jogar-de-novo]').addEventListener('click', function () {
            i = 0; erros = 0; extras = {}; resolvido = {}; vistos = {};
            q('[data-final]').hidden = true; hud.caixa.hidden = false; pintarPontos();
            svg.querySelectorAll('.g-tile.visto').forEach(function (t) { t.classList.remove('visto'); });
            renderPasso();
        });
        document.addEventListener('keydown', function (ev) {
            if (ev.target.closest && ev.target.closest('input, textarea, select')) { return; }
            if (ev.key === 'ArrowRight' && !hud.proximo.disabled && !hud.caixa.hidden) { hud.proximo.click(); }
            if (ev.key === 'ArrowLeft' && !hud.voltar.disabled && !hud.caixa.hidden) { hud.voltar.click(); }
        });
        var cheia = q('[data-tela-cheia]');
        if (cheia) {
            cheia.addEventListener('click', function () {
                if (document.fullscreenElement) { document.exitFullscreen(); } else if (raiz.requestFullscreen) { raiz.requestFullscreen(); }
            });
        }
        pintarPontos();
        renderPasso();
    }

    /* ---------- busca do indice ---------- */
    var busca = document.querySelector('[data-guia-busca]');
    if (busca) {
        var saida = document.querySelector('[data-guia-resultado]');
        var urlBusca = busca.getAttribute('data-url');
        var base = busca.getAttribute('data-base');
        var cats = JSON.parse(busca.getAttribute('data-categorias'));
        var podeEditar = busca.getAttribute('data-editar') === '1';
        var tId = null; var ultimo = '';
        var pilulaCategoria = function (cat, familiaId) {
            if (!cat || !cats[cat]) {
                return '<span class="guia-sem-cena">Categoria de aplicação não definida' + (podeEditar ? ' · <a href="' + base + '/familias">definir</a>' : '') + '</span>';
            }
            var c = cats[cat];
            return '<a class="guia-pilula" style="--cena:' + c.cor + '" href="' + base + '/' + cat + (familiaId ? '?familia=' + familiaId : '') + '"><span aria-hidden="true">' + c.icone + '</span> ' + esc(c.titulo) + '</a>';
        };
        var linhaProduto = function (p) {
            var attrs = Object.keys(p.atributos || {}).slice(0, 4).map(function (k) { return '<span><b>' + esc(k) + ':</b> ' + esc(p.atributos[k]) + '</span>'; }).join('');
            return '<li class="guia-res"><a class="guia-res-link" href="' + base + '/produto/' + p.id + '">'
                + '<span class="guia-codigo">' + esc(p.codigo) + '</span><strong>' + esc(p.descricao) + '</strong>'
                + '<small>' + esc(p.familia || 'Sem família') + (p.unidade ? ' · ' + esc(p.unidade) : '') + '</small>'
                + (p.linha_nome ? '<span class="guia-res-linha">' + esc(p.linha_nome) + (p.tensao ? ' · ' + esc(p.tensao) : '') + '</span>' : '<span class="guia-res-linha sem">Linha do catálogo não identificada pela descrição</span>')
                + (attrs ? '<span class="guia-attrs">' + attrs + '</span>' : '')
                + '</a><div class="guia-res-acoes">' + pilulaCategoria(p.categoria, p.familia_id) + '<a class="btn btn-primario" href="' + base + '/produto/' + p.id + '">Ficha técnica →</a></div>'
                + (p.observacao ? '<p class="guia-obs">' + esc(p.observacao) + '</p>' : '') + '</li>';
        };
        var pintar = function (r, termo) {
            if (termo.length < 2) { saida.innerHTML = ''; saida.hidden = true; return; }
            var html = '';
            if (r.produtos.length) {
                html += '<h3>Produtos</h3><ul class="guia-lista">' + r.produtos.map(linhaProduto).join('') + '</ul>';
            }
            if (r.familias.length) {
                html += '<h3>Famílias</h3><ul class="guia-lista">';
                r.familias.forEach(function (f) {
                    html += '<li class="guia-res"><div class="guia-res-link"><strong>' + esc(f.nome) + '</strong><small>' + f.produtos + ' produto(s)</small></div><div class="guia-res-acoes">' + pilulaCategoria(f.categoria, f.id) + '</div>' + (f.observacao ? '<p class="guia-obs">' + esc(f.observacao) + '</p>' : '') + '</li>';
                });
                html += '</ul>';
            }
            saida.innerHTML = html || '<p class="guia-vazio">Nada encontrado para “' + esc(termo) + '”. Tente o código UNO, parte da descrição ou o nome da família.</p>';
            saida.hidden = false;
        };
        var buscar = function () {
            var termo = busca.value.trim();
            if (termo === ultimo) { return; }
            ultimo = termo;
            if (termo.length < 2) { pintar({ produtos: [], familias: [] }, termo); return; }
            fetch(urlBusca + '?q=' + encodeURIComponent(termo), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (r) { if (r && busca.value.trim() === termo) { pintar(r, termo); } })
                .catch(function () { /* mantem o resultado anterior */ });
        };
        busca.addEventListener('input', function () { clearTimeout(tId); tId = setTimeout(buscar, 220); });
        busca.form && busca.form.addEventListener('submit', function (e) { e.preventDefault(); clearTimeout(tId); ultimo = ''; buscar(); });
        if (busca.value.trim().length >= 2) { ultimo = busca.value.trim(); }
    }

    /* estrelas nos cartoes do indice */
    var prog = progresso();
    document.querySelectorAll('[data-guia-estrelas]').forEach(function (el) {
        var p = prog[el.getAttribute('data-guia-estrelas')];
        el.innerHTML = p ? estrelasHtml(p.estrelas) : '<em>Novo</em>';
        if (p) { el.closest('.guia-card') && el.closest('.guia-card').classList.add('jogado'); }
    });
    var recorde = document.querySelector('[data-guia-recorde]');
    if (recorde) { var rec = parseInt(localStorage.getItem('neoGuiaRecorde') || '0', 10); recorde.textContent = rec > 0 ? 'Seu recorde: ' + rec + ' pts' : 'Ainda sem recorde'; }

    /* sugestoes na tela de vinculos (so preenche; quem salva e a pessoa) */
    document.querySelectorAll('[data-preencher-sugestoes]').forEach(function (b) {
        b.addEventListener('click', function () {
            var n = 0;
            document.querySelectorAll('[data-guia-vinculos] select[data-sugestao]').forEach(function (s) {
                if (s.value === '' && s.getAttribute('data-sugestao')) { s.value = s.getAttribute('data-sugestao'); s.classList.add('guia-preenchido'); n++; }
            });
            b.textContent = '✓ ' + n + ' preenchida(s): confira e salve';
            b.disabled = true;
        });
    });

    /* ---------- desafio ---------- */
    var desafio = document.querySelector('[data-desafio]');
    if (desafio) {
        var D = JSON.parse(desafio.getAttribute('data-desafio'));
        var d = function (s) { return desafio.querySelector(s); };
        var TEMPO = 15; var TOTAL = Math.min(10, D.perguntas.length);
        var lista = []; var n = 0; var pontos = 0; var seq = 0; var errosCena = {}; var relogio = null; var resta = TEMPO; var travado = false;
        var embaralhar = function (a) { a = a.slice(); for (var k = a.length - 1; k > 0; k--) { var j = Math.floor(Math.random() * (k + 1)); var t = a[k]; a[k] = a[j]; a[j] = t; } return a; };
        var tela = function (nome) { desafio.querySelectorAll('[data-tela]').forEach(function (t) { t.hidden = t.getAttribute('data-tela') !== nome; }); };
        var pintarPlacar = function () { d('[data-placar]').textContent = pontos + ' pts'; d('[data-seq]').textContent = seq > 1 ? '🔥 ' + seq + ' seguidas' : ''; };
        var responder = function (escolha) {
            if (travado) { return; }
            travado = true; clearInterval(relogio);
            var barraT = d('[data-d-tempo]'); barraT.style.width = getComputedStyle(barraT).width; barraT.style.transition = 'none';
            var item = lista[n];
            var botoes = d('[data-d-opcoes]').querySelectorAll('button');
            botoes.forEach(function (b, m) { b.disabled = true; if (m === item.c) { b.classList.add('certo'); } });
            var fb = d('[data-d-feedback]'); fb.hidden = false;
            if (escolha === item.c) {
                seq++; var ganho = 100 + resta * 10 + (seq > 1 ? 20 * (seq - 1) : 0); pontos += ganho;
                fb.className = 'guia-feedback ok'; fb.textContent = '+' + ganho + ' pts · ' + item.e; tocar('ok');
            } else {
                seq = 0; errosCena[item.cena] = (errosCena[item.cena] || 0) + 1;
                if (escolha >= 0) { botoes[escolha].classList.add('errado'); }
                fb.className = 'guia-feedback erro'; fb.textContent = (escolha < 0 ? 'Tempo esgotado! ' : 'Não foi dessa vez. ') + item.e; tocar('erro');
            }
            pintarPlacar();
            d('[data-d-proxima]').hidden = false; d('[data-d-proxima]').focus();
        };
        var pergunta = function () {
            travado = false; resta = TEMPO;
            var item = lista[n]; var c = D.cenas[item.cena];
            d('[data-d-num]').textContent = 'Pergunta ' + (n + 1) + ' de ' + TOTAL;
            d('[data-d-cena]').innerHTML = '<span style="--cena:' + c.cor + '">' + c.icone + ' ' + esc(c.titulo) + '</span>';
            d('[data-d-pergunta]').textContent = item.p;
            var op = d('[data-d-opcoes]'); op.innerHTML = '';
            item.o.forEach(function (t, m) {
                var b = document.createElement('button'); b.type = 'button'; b.className = 'guia-opcao'; b.innerHTML = '<span class="guia-tecla">' + (m + 1) + '</span><strong>' + esc(t) + '</strong>';
                b.addEventListener('click', function () { responder(m); }); op.appendChild(b);
            });
            d('[data-d-feedback]').hidden = true; d('[data-d-proxima]').hidden = true;
            var barra = d('[data-d-tempo]');
            barra.style.transition = 'none'; barra.style.width = '100%'; void barra.offsetWidth;
            barra.style.transition = 'width ' + TEMPO + 's linear'; barra.style.width = '0%';
            relogio = setInterval(function () { resta--; if (resta <= 0) { resta = 0; responder(-1); } }, 1000);
        };
        var terminar = function () {
            tela('fim');
            var rec = parseInt(localStorage.getItem('neoGuiaRecorde') || '0', 10);
            var novo = pontos > rec; if (novo) { localStorage.setItem('neoGuiaRecorde', String(pontos)); }
            d('[data-d-total]').textContent = pontos + ' pts';
            d('[data-d-recorde]').textContent = novo ? '🏆 Novo recorde!' : 'Recorde: ' + rec + ' pts';
            var rever = Object.keys(errosCena);
            d('[data-d-rever]').innerHTML = rever.length ? '<p>Vale rever:</p>' + rever.map(function (id) { var c = D.cenas[id]; return '<a class="guia-ir" style="--cena:' + c.cor + '" href="' + D.base + '/' + id + '">' + c.icone + ' ' + esc(c.titulo) + ' <b>▶</b></a>'; }).join('') : '<p>Você acertou tudo. 👏</p>';
            tocar('fim'); confete(d('[data-confete]'));
        };
        var comecar = function () {
            lista = embaralhar(D.perguntas).slice(0, TOTAL).map(function (item) {
                var ordem = embaralhar(item.o.map(function (_, k) { return k; }));
                return { p: item.p, o: ordem.map(function (k) { return item.o[k]; }), c: ordem.indexOf(item.c), e: item.e, cena: item.cena };
            });
            n = 0; pontos = 0; seq = 0; errosCena = {}; pintarPlacar(); tela('jogo'); pergunta();
        };
        d('[data-d-comecar]').addEventListener('click', comecar);
        d('[data-d-de-novo]').addEventListener('click', comecar);
        d('[data-d-proxima]').addEventListener('click', function () { n++; if (n < TOTAL) { pergunta(); } else { terminar(); } });
        document.addEventListener('keydown', function (ev) {
            if (d('[data-tela="jogo"]').hidden) { return; }
            var k = parseInt(ev.key, 10);
            if (k >= 1 && k <= 4 && !travado) { var b = d('[data-d-opcoes]').querySelectorAll('button')[k - 1]; if (b) { b.click(); } }
            if (ev.key === 'Enter' && travado && !d('[data-d-proxima]').hidden) { ev.preventDefault(); d('[data-d-proxima]').click(); }
        });
    }

    /* ---------- filtro de texto (glossario, produtos e tabelas da linha) ---------- */
    var semAcento = function (t) { return String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
    document.querySelectorAll('[data-filtro]').forEach(function (campo) {
        var alvo = document.querySelectorAll(campo.getAttribute('data-filtro'));
        var contador = campo.parentNode.querySelector('[data-filtro-total]');
        var aplicar = function () {
            var q = semAcento(campo.value.trim()); var n = 0;
            alvo.forEach(function (el) { var ok = q === '' || semAcento(el.textContent).indexOf(q) >= 0; el.hidden = !ok; if (ok) { n++; } });
            if (contador) { contador.textContent = q === '' ? '' : n + ' encontrado(s)'; }
        };
        campo.addEventListener('input', aplicar);
    });
})();
