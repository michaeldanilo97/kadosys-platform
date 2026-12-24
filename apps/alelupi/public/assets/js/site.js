/* Alelupi - interacoes do site e dos jogos. */
(function () {
    'use strict';

    var $ = function (s, r) { return (r || document).querySelector(s); };
    var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
    var calmo = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /** Som desligado na caixa magica (escolha guardada no aparelho). */
    function mudo() { try { return localStorage.getItem('alelupi:som') === '0'; } catch (e) { return false; } }

    /* ---------- Voz ----------
       So toca falas gravadas (assets/voz, lista em lista.js). Frase sem gravacao fica em silencio:
       nada de voz robotica do aparelho. Cada fala e achada pelo resumo (hash) do texto. */
    var VOZ = window.AlelupiVoz || { v: '', k: '' }, tocador = null, fila = [], naFila = false;
    function chaveVoz(t) {
        var c = unescape(encodeURIComponent(t.normalize('NFC').toLowerCase().replace(/[^a-z0-9\u00e0-\u00ff]+/g, ' ').trim())), h = 0x811c9dc5;
        for (var i = 0; i < c.length; i++) { h ^= c.charCodeAt(i); h = Math.imul(h, 0x01000193); }
        return ('0000000' + (h >>> 0).toString(16)).slice(-8);
    }
    function temVoz(t) { var c = chaveVoz(t); return VOZ.k.indexOf(c) > -1 ? c : null; }
    function proximaFala() {
        var c = fila.shift();
        if (!c) { naFila = false; return; }
        naFila = true; tocador.src = '/assets/voz/' + c + '.mp3?v=' + VOZ.v;
        var r = tocador.play(); if (r && r.catch) { r.catch(function () { /* o navegador so toca depois de um toque na tela */ }); }
    }
    function calar() { fila = []; naFila = false; if (tocador) { tocador.pause(); } }
    function falar(texto) {
        if (!texto || mudo()) { return; }
        var partes = [];
        [].concat(texto).forEach(function (t) {
            var c = temVoz(t);
            if (c) { partes.push(c); return; }
            (String(t).match(/[^.!?:]+[.!?:]*/g) || []).forEach(function (f) { var q = temVoz(f); if (q) { partes.push(q); } });
        });
        calar();
        if (!partes.length) { if (window.AlelupiSemVoz) { window.AlelupiSemVoz.push(texto); } return; }
        if (!tocador) { tocador = new Audio(); tocador.addEventListener('ended', proximaFala); tocador.addEventListener('error', function () { if (naFila) { proximaFala(); } }); }
        fila = partes; proximaFala();
    }

    /* ---------- Sons curtinhos (sem arquivos) ---------- */
    var audio = null;
    function contexto() {
        audio = audio || new (window.AudioContext || window.webkitAudioContext)();
        if (audio.state === 'suspended') { audio.resume(); }
        return audio;
    }
    function som(tipo) {
        if (mudo()) { return; }
        try {
            contexto();
            var notas = { certo: [523, 659, 784, 1047], errado: [330, 262], clique: [880], vitoria: [523, 587, 659, 784, 880, 1047] }[tipo] || [660];
            notas.forEach(function (f, i) {
                var o = audio.createOscillator(), g = audio.createGain(), t = audio.currentTime + i * 0.1;
                o.type = tipo === 'errado' ? 'triangle' : 'sine'; o.frequency.value = f;
                g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.18, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.18);
                o.connect(g); g.connect(audio.destination); o.start(t); o.stop(t + 0.2);
            });
        } catch (e) { /* sem som, tudo bem */ }
    }

    /* ---------- Confete ---------- */
    function confete(el) {
        if (!el || calmo) { return; }
        var cores = ['#FF3B5C', '#FF8A00', '#FFD400', '#2ECC52', '#1FA8FF', '#A24BFF', '#FF5CC0'];
        el.innerHTML = '';
        for (var i = 0; i < 70; i++) {
            var c = document.createElement('i');
            c.style.left = Math.random() * 100 + '%';
            c.style.background = cores[i % cores.length];
            c.style.animationDuration = (1.8 + Math.random() * 2) + 's';
            c.style.animationDelay = (Math.random() * 0.8) + 's';
            el.appendChild(c);
        }
    }
    $$('[data-confete]').forEach(function (el) { if (!el.closest('[hidden]')) { confete(el); } });

    /* ---------- Menu do celular ---------- */
    var botaoMenu = $('[data-menu]');
    if (botaoMenu) {
        botaoMenu.addEventListener('click', function () {
            var aberto = $('#menu').classList.toggle('aberto');
            botaoMenu.setAttribute('aria-expanded', aberto ? 'true' : 'false');
        });
    }

    /* ---------- Turma: toque para dar oi ---------- */
    $$('[data-amigo]').forEach(function (b) {
        var img = $('img', b), balao = $('.amigo-balao', b), timer = null;
        b.addEventListener('click', function () {
            var fala = b.getAttribute('data-fala');
            balao.textContent = fala;
            b.classList.add('falando');
            var outra = img.getAttribute('data-acenando');
            if (outra) { img.setAttribute('data-acenando', img.getAttribute('src')); img.setAttribute('src', outra); }
            falar(fala);
            clearTimeout(timer);
            timer = setTimeout(function () { b.classList.remove('falando'); }, 2600);
        });
    });

    /* ---------- Player de video (youtube-nocookie so ao tocar) ---------- */
    var player = $('#player');
    function fecharPlayer() {
        $('[data-player-tela]', player).innerHTML = '';
        if (player.open) { player.close(); }
    }
    if (player) {
        document.addEventListener('click', function (ev) {
            var b = ev.target.closest('[data-video]');
            if (!b) { return; }
            var id = b.getAttribute('data-video');
            if (!/^[A-Za-z0-9_-]{11}$/.test(id)) { return; }
            var f = document.createElement('iframe');
            f.src = 'https://www.youtube-nocookie.com/embed/' + id + '?autoplay=1&rel=0&modestbranding=1&playsinline=1';
            f.title = b.getAttribute('data-titulo') || 'Vídeo';
            f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
            f.allowFullscreen = true;
            var tela = $('[data-player-tela]', player);
            tela.innerHTML = ''; tela.appendChild(f);
            $('[data-player-titulo]', player).textContent = b.getAttribute('data-titulo') || '';
            player.classList.toggle('vertical', b.getAttribute('data-short') === '1');
            player.showModal();
        });
        $('[data-fechar-player]', player).addEventListener('click', fecharPlayer);
        player.addEventListener('click', function (ev) { if (ev.target === player) { fecharPlayer(); } });
        player.addEventListener('close', function () { $('[data-player-tela]', player).innerHTML = ''; });
    }

    /* ---------- Senha de figurinhas ---------- */
    $$('[data-senha]').forEach(function (box) {
        var tam = parseInt(box.getAttribute('data-tamanho'), 10) || 4;
        var valor = $('[data-senha-valor]', box), casas = $$('[data-casa]', box), escolha = [];
        var form = box.closest('form'), enviar = form ? $('[data-enviar]', form) : null;
        var emojis = {};
        $$('[data-figura]', box).forEach(function (f) { emojis[f.getAttribute('data-figura')] = f.textContent; });
        function mostrar() {
            casas.forEach(function (c, i) {
                c.textContent = escolha[i] ? emojis[escolha[i]] : '';
                c.classList.toggle('cheia', !!escolha[i]);
            });
            valor.value = escolha.join('-');
            if (enviar) { enviar.disabled = escolha.length !== tam; }
        }
        $$('[data-figura]', box).forEach(function (f) {
            f.addEventListener('click', function () {
                if (escolha.length >= tam) { return; }
                escolha.push(f.getAttribute('data-figura'));
                f.classList.add('apertou'); setTimeout(function () { f.classList.remove('apertou'); }, 150);
                som('clique'); mostrar();
                if (escolha.length === tam && enviar) { enviar.focus(); }
            });
        });
        $('[data-senha-apagar]', box).addEventListener('click', function () { escolha.pop(); mostrar(); });
        mostrar();
    });

    /* ---------- Guardar resultado ---------- */
    function guardar(jogo, chave, estrelas) {
        if (document.body.getAttribute('data-logado') !== '1') { return Promise.resolve(); }
        var csrf = $('#csrf');
        var corpo = new URLSearchParams({ jogo: jogo, chave: chave, estrelas: String(estrelas), _csrf: csrf ? csrf.value : '' });
        return fetch('/cantinho/resultado', { method: 'POST', body: corpo, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (d && d.ok) {
                    $$('[data-total-estrelas]').forEach(function (el) { el.textContent = d.estrelas; el.parentNode.classList.add('ganhou'); });
                }
            }).catch(function () { /* sem internet: so nao guarda */ });
    }
    function estrelasHtml(n) {
        var h = '';
        for (var i = 0; i < 3; i++) { h += '<span class="' + (i < n ? '' : 'apagada') + '">⭐</span>'; }
        return h;
    }
    function embaralhar(a) {
        for (var i = a.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)); var t = a[i]; a[i] = a[j]; a[j] = t; }
        return a;
    }

    /* ---------- Quiz ---------- */
    var quiz = $('[data-quiz]');
    if (quiz) {
        var dados = JSON.parse($('[data-quiz-dados]', quiz).textContent);
        var atual = 0, acertos = 0, bolinhas = [];
        var jogo = $('[data-quiz-jogo]', quiz), fim = $('[data-quiz-fim]', quiz), capa = $('[data-quiz-capa]', quiz);
        var texto = $('[data-quiz-texto]', quiz), opcoes = $('[data-quiz-opcoes]', quiz), ref = $('[data-quiz-ref]', quiz), proxima = $('[data-quiz-proxima]', quiz);

        function comecar() {
            atual = 0; acertos = 0;
            dados.perguntas = embaralhar(dados.perguntas.slice());
            var b = $('[data-quiz-bolinhas]', quiz); b.innerHTML = ''; bolinhas = [];
            dados.perguntas.forEach(function () { var s = document.createElement('span'); b.appendChild(s); bolinhas.push(s); });
            capa.hidden = true; fim.hidden = true; jogo.hidden = false;
            pergunta();
        }
        var ordem = [];
        function pergunta() {
            var p = dados.perguntas[atual];
            bolinhas.forEach(function (s, i) { s.classList.toggle('agora', i === atual); });
            texto.textContent = p.p; ref.textContent = ''; proxima.hidden = true;
            opcoes.innerHTML = '';
            ordem = embaralhar(p.opcoes.map(function (o, i) { return i; }));
            ordem.forEach(function (i) {
                var o = p.opcoes[i], b = document.createElement('button');
                b.type = 'button'; b.className = 'opcao';
                b.innerHTML = '<span class="emoji" aria-hidden="true"></span><span></span>';
                b.firstChild.textContent = o[1]; b.lastChild.textContent = o[0];
                b.addEventListener('click', function () { responder(b, i === p.certa, p); });
                opcoes.appendChild(b);
            });
            var pq = $('.quiz-pergunta', quiz); pq.style.animation = 'none'; void pq.offsetWidth; pq.style.animation = '';
            falar([p.p].concat(ordem.map(function (i) { return p.opcoes[i][0]; })));
        }
        function responder(botao, certo, p) {
            $$('.opcao', opcoes).forEach(function (b) { b.disabled = true; });
            botao.classList.add(certo ? 'certa' : 'errada');
            bolinhas[atual].classList.add(certo ? 'certa' : 'errada');
            if (certo) {
                acertos++; som('certo'); falar('Muito bem!');
            } else {
                som('errado');
                var certa = p.opcoes[p.certa][0];
                $$('.opcao', opcoes).forEach(function (b) { if (b.lastChild.textContent === certa) { b.classList.add('certa'); } });
                falar(['Quase! A resposta é:', certa]);
            }
            ref.textContent = '📖 ' + p.ref;
            proxima.hidden = false; proxima.focus();
        }
        function terminar() {
            jogo.hidden = true; fim.hidden = false;
            var total = dados.perguntas.length;
            var est = acertos === total ? 3 : (acertos >= Math.ceil(total * 0.6) ? 2 : (acertos > 0 ? 1 : 0));
            $('[data-quiz-estrelas]', quiz).innerHTML = estrelasHtml(est);
            var frase = est === 3 ? 'Perfeito!' : (est === 2 ? 'Muito bem!' : 'Boa tentativa!');
            $('[data-quiz-parabens]', quiz).textContent = frase;
            $('[data-quiz-placar]', quiz).textContent = 'Você acertou ' + acertos + ' de ' + total + ' perguntas.';
            som('vitoria'); falar(frase + ' Você acertou ' + acertos + ' de ' + total + '!');
            confete($('[data-confete]', fim));
            guardar('quiz', String(dados.n), est);
        }
        $('[data-quiz-comecar]', quiz).addEventListener('click', comecar);
        $('[data-quiz-denovo]', quiz).addEventListener('click', comecar);
        $('[data-quiz-ouvir]', quiz).addEventListener('click', function () {
            var p = dados.perguntas[atual];
            falar([p.p].concat(ordem.map(function (i) { return p.opcoes[i][0]; })));
        });
        proxima.addEventListener('click', function () {
            atual++;
            if (atual >= dados.perguntas.length) { terminar(); } else { pergunta(); }
        });
    }

    /* ---------- Jogo da memoria ---------- */
    var mem = $('[data-memoria]');
    if (mem) {
        var todas = JSON.parse($('[data-memoria-cartas]', mem).textContent);
        var mesa = $('[data-memoria-mesa]', mem), placar = $('[data-memoria-placar]', mem), niveis = $('[data-memoria-niveis]', mem), fimM = $('[data-memoria-fim]', mem);
        var nivel = 'facil', pares = 4, abertas = [], achados = 0, jogadas = 0, travado = false;

        function iniciar() {
            achados = 0; jogadas = 0; abertas = []; travado = false;
            var turma = todas.filter(function (c) { return c.img.indexOf('/turma/') > -1; });
            var base = nivel === 'facil' ? embaralhar(turma.slice()).slice(0, pares) : embaralhar(todas.slice()).slice(0, pares);
            var baralho = embaralhar(base.concat(base).map(function (c, i) { return { c: c, k: base.indexOf(c) }; }));
            mesa.innerHTML = '';
            mesa.className = 'memoria-mesa n' + pares;
            baralho.forEach(function (item, i) {
                var b = document.createElement('button');
                b.type = 'button'; b.className = 'carta'; b.setAttribute('data-k', item.k);
                b.setAttribute('aria-label', 'Carta ' + (i + 1));
                b.style.animationDelay = (i * 0.04) + 's';
                b.innerHTML = '<span class="carta-costas" aria-hidden="true">📖</span><span class="carta-frente"><img alt=""></span>';
                var img = $('img', b); img.src = item.c.img; img.alt = item.c.nome;
                if (item.c.img.indexOf('/videos/') > -1) { img.className = 'foto'; }
                b.addEventListener('click', function () { virar(b, item.c.nome); });
                mesa.appendChild(b);
            });
            niveis.hidden = true; fimM.hidden = true; placar.hidden = false; atualizar();
        }
        function atualizar() { placar.textContent = 'Pares: ' + achados + ' de ' + pares + ' · Jogadas: ' + jogadas; }
        function virar(b, nome) {
            if (travado || b.classList.contains('virada') || b.classList.contains('par')) { return; }
            b.classList.add('virada'); som('clique'); abertas.push(b);
            if (abertas.length < 2) { return; }
            jogadas++;
            var a = abertas[0], c = abertas[1];
            if (a.getAttribute('data-k') === c.getAttribute('data-k')) {
                a.classList.add('par'); c.classList.add('par'); abertas = []; achados++;
                som('certo'); falar(nome + '!'); atualizar();
                if (achados === pares) { setTimeout(terminarM, 700); }
            } else {
                travado = true; atualizar();
                setTimeout(function () { a.classList.remove('virada'); c.classList.remove('virada'); abertas = []; travado = false; }, 950);
            }
        }
        function terminarM() {
            var extra = jogadas - pares;
            var est = extra <= Math.ceil(pares * 0.75) ? 3 : (extra <= pares * 2 ? 2 : 1);
            placar.hidden = true; fimM.hidden = false;
            $('[data-memoria-estrelas]', mem).innerHTML = estrelasHtml(est);
            $('[data-memoria-texto]', mem).textContent = 'Você achou todos os pares em ' + jogadas + ' jogadas!';
            som('vitoria'); falar('Muito bem! Você achou todos os pares!');
            confete($('[data-confete]', fimM));
            guardar('memoria', nivel, est);
            fimM.scrollIntoView({ behavior: calmo ? 'auto' : 'smooth', block: 'center' });
        }
        $$('[data-nivel]', niveis).forEach(function (b) {
            b.addEventListener('click', function () { nivel = b.getAttribute('data-nivel'); pares = parseInt(b.getAttribute('data-pares'), 10); iniciar(); });
        });
        $('[data-memoria-denovo]', mem).addEventListener('click', function () { mesa.innerHTML = ''; fimM.hidden = true; niveis.hidden = false; });
    }

    /* ---------- Pintar desenhos ---------- */
    var pint = $('[data-pintura]');
    if (pint) {
        var chaveP = pint.getAttribute('data-chave');
        var svgP = $('[data-pintura-tela] svg', pint);
        var areas = $$('.p', svgP);
        var corAtual = $('.cor.escolhida', pint).getAttribute('data-cor');
        var desfazer = [], terminou = false, guardaLocal = 'alelupi:pintura:' + chaveP;
        var progresso = $('[data-pintura-progresso]', pint), fimP = $('[data-pintura-fim]', pint);
        var branco = function (c) { return !c || c.toUpperCase() === '#FFFFFF'; };

        function contar() {
            var pintadas = areas.filter(function (a) { return !branco(a.getAttribute('fill')); }).length;
            progresso.textContent = 'Você pintou ' + pintadas + ' de ' + areas.length + ' partes';
            try { localStorage.setItem(guardaLocal, JSON.stringify(areas.map(function (a) { return a.getAttribute('fill'); }))); } catch (e) { /* sem espaco */ }
            if (pintadas === areas.length && !terminou) {
                terminou = true; fimP.hidden = false; som('vitoria'); falar('Que lindo! Você pintou o desenho todo!');
                confete($('[data-confete]', fimP)); guardar('pintar', chaveP, 3);
                fimP.scrollIntoView({ behavior: calmo ? 'auto' : 'smooth', block: 'center' });
            }
        }
        try {
            var salvo = JSON.parse(localStorage.getItem(guardaLocal) || 'null');
            if (salvo && salvo.length === areas.length) {
                areas.forEach(function (a, i) { if (/^#[0-9A-Fa-f]{6}$/.test(salvo[i] || '')) { a.setAttribute('fill', salvo[i]); } });
                terminou = areas.every(function (a) { return !branco(a.getAttribute('fill')); });
            }
        } catch (e) { /* ignora */ }

        areas.forEach(function (a) {
            a.setAttribute('tabindex', '0'); a.setAttribute('role', 'button'); a.setAttribute('aria-label', 'Parte do desenho');
            function pintar() {
                if (a.getAttribute('fill') === corAtual) { return; }
                desfazer.push([[a, a.getAttribute('fill')]]);
                a.setAttribute('fill', corAtual);
                a.classList.remove('pingo'); void a.getBBox(); a.classList.add('pingo');
                som('clique'); contar();
            }
            a.addEventListener('click', pintar);
            a.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); pintar(); } });
        });
        $$('.cor', pint).forEach(function (b) {
            b.addEventListener('click', function () {
                $$('.cor', pint).forEach(function (o) { o.classList.remove('escolhida'); o.setAttribute('aria-checked', 'false'); });
                b.classList.add('escolhida'); b.setAttribute('aria-checked', 'true');
                corAtual = b.getAttribute('data-cor'); som('clique');
            });
        });
        $('[data-pintura-desfazer]', pint).addEventListener('click', function () {
            var u = desfazer.pop();
            if (u) { u.forEach(function (x) { x[0].setAttribute('fill', x[1]); }); contar(); }
        });
        $('[data-pintura-limpar]', pint).addEventListener('click', function () {
            var lote = areas.filter(function (a) { return !branco(a.getAttribute('fill')); }).map(function (a) { return [a, a.getAttribute('fill')]; });
            if (!lote.length) { return; }
            desfazer.push(lote); areas.forEach(function (a) { a.setAttribute('fill', '#FFFFFF'); }); contar();
        });
        $$('[data-pintura-salvar]', pint).forEach(function (b) {
            b.addEventListener('click', function () {
                var copia = svgP.cloneNode(true);
                copia.setAttribute('width', '1200'); copia.setAttribute('height', '900');
                var txt = new XMLSerializer().serializeToString(copia);
                var img = new Image();
                img.onload = function () {
                    var cv = document.createElement('canvas'); cv.width = 1200; cv.height = 900;
                    var cx = cv.getContext('2d'); cx.fillStyle = '#FFFFFF'; cx.fillRect(0, 0, 1200, 900); cx.drawImage(img, 0, 0, 1200, 900);
                    var a = document.createElement('a'); a.download = 'alelupi-' + chaveP + '.png';
                    try { a.href = cv.toDataURL('image/png'); } catch (e) { a.href = img.src; a.download = 'alelupi-' + chaveP + '.svg'; }
                    document.body.appendChild(a); a.click(); a.remove();
                };
                img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(txt);
            });
        });
        contar();
    }

    /* ---------- Quebra-cabeca ---------- */
    var qb = $('[data-quebra]');
    if (qb) {
        var figuras = JSON.parse($('[data-quebra-imagens]', qb).textContent);
        var escolhaQ = $('[data-quebra-escolha]', qb), jogoQ = $('[data-quebra-jogo]', qb), fimQ = $('[data-quebra-fim]', qb);
        var mesaQ = $('[data-quebra-mesa]', qb), placarQ = $('[data-quebra-placar]', qb);
        var nivelQ = 'facil', col = 3, lin = 2, ordem = [], selecionada = null, movimentos = 0;

        function desenharQ() {
            mesaQ.innerHTML = '';
            var fig = figuras[parseInt(($('input[name=figura]:checked', qb) || { value: 0 }).value, 10)] || figuras[0];
            mesaQ.style.gridTemplateColumns = 'repeat(' + col + ', 1fr)';
            ordem.forEach(function (peca, pos) {
                var b = document.createElement('button');
                b.type = 'button'; b.className = 'peca' + (peca === pos ? ' no-lugar' : '') + (selecionada === pos ? ' escolhida' : '');
                b.setAttribute('aria-label', 'Peça ' + (pos + 1));
                var c = peca % col, l = Math.floor(peca / col);
                b.style.backgroundImage = 'url("' + fig.img + '")';
                b.style.backgroundSize = (col * 100) + '% ' + (lin * 100) + '%';
                b.style.backgroundPosition = (col > 1 ? c / (col - 1) * 100 : 0) + '% ' + (lin > 1 ? l / (lin - 1) * 100 : 0) + '%';
                b.addEventListener('click', function () { tocar(pos); });
                mesaQ.appendChild(b);
            });
            placarQ.textContent = 'Trocas: ' + movimentos + ' · No lugar: ' + ordem.filter(function (p, i) { return p === i; }).length + ' de ' + ordem.length;
        }
        function tocar(pos) {
            if (selecionada === null) { selecionada = pos; som('clique'); desenharQ(); return; }
            if (selecionada !== pos) {
                var t = ordem[pos]; ordem[pos] = ordem[selecionada]; ordem[selecionada] = t; movimentos++;
                som(ordem[pos] === pos || ordem[selecionada] === selecionada ? 'certo' : 'clique');
            }
            selecionada = null; desenharQ();
            if (ordem.every(function (p, i) { return p === i; })) { setTimeout(terminarQ, 500); }
        }
        function terminarQ() {
            var n = ordem.length, est = movimentos <= n ? 3 : (movimentos <= n * 2 ? 2 : 1);
            jogoQ.hidden = true; fimQ.hidden = false;
            $('[data-quebra-estrelas]', qb).innerHTML = estrelasHtml(est);
            $('[data-quebra-texto]', qb).textContent = 'Você montou a figura com ' + movimentos + ' trocas!';
            som('vitoria'); falar('Muito bem! Você montou o quebra-cabeça!');
            confete($('[data-confete]', fimQ)); guardar('quebra', nivelQ, est);
        }
        $$('[data-quebra-nivel]', qb).forEach(function (b) {
            b.addEventListener('click', function () {
                nivelQ = b.getAttribute('data-quebra-nivel'); col = parseInt(b.getAttribute('data-col'), 10); lin = parseInt(b.getAttribute('data-lin'), 10);
                var n = col * lin; ordem = [];
                for (var i = 0; i < n; i++) { ordem.push(i); }
                do { embaralhar(ordem); } while (ordem.filter(function (p, i) { return p === i; }).length > 1);
                movimentos = 0; selecionada = null;
                var fig = figuras[parseInt(($('input[name=figura]:checked', qb) || { value: 0 }).value, 10)] || figuras[0];
                $('[data-quebra-modelo]', qb).src = fig.img;
                escolhaQ.hidden = true; fimQ.hidden = true; jogoQ.hidden = false; desenharQ();
            });
        });
        $('[data-quebra-denovo]', qb).addEventListener('click', function () { fimQ.hidden = true; escolhaQ.hidden = false; });
    }

    /* ---------- Usado pela caixa magica (magia.js) e pelas brincadeiras (brincar.js) ---------- */
    window.Alelupi = { falar: falar, calar: calar, som: som, confete: confete, guardar: guardar, estrelasHtml: estrelasHtml, embaralhar: embaralhar, contexto: contexto, mudo: mudo, calmo: calmo };

    /* ---------- Confirmacao (painel) ---------- */
    $$('form[data-confirmar]').forEach(function (f) {
        f.addEventListener('submit', function (ev) { if (!window.confirm(f.getAttribute('data-confirmar'))) { ev.preventDefault(); } });
    });

    /* ---------- Criar: falar o nome do amigo escolhido ---------- */
    $$('.amigo-opcao input').forEach(function (r) {
        r.addEventListener('change', function () { falar(r.getAttribute('data-nome') + '!'); });
    });
})();
