/* Alelupi - brincadeiras maiores: corrida, estudio de adesivos e cartoes. Carregado antes do brincar.js, que passa o kit K. */
(function () {
    'use strict';

    var E = window.AlelupiExtras = {};
    var RB = ['#FF3B5C', '#FF8A00', '#FFD400', '#2ECC52', '#1FA8FF', '#A24BFF', '#FF5CC0'], ROXO = '#5A1FA0';
    var FONTE = '"Baloo 2", "Trebuchet MS", sans-serif';

    function imagem(src) { var i = new Image(); i.src = src; return i; }
    function pronta(i) { return i.complete && i.naturalWidth > 0; }
    /** Desenha a imagem com altura h, centro em x e pe em y. */
    function figura(c, im, x, y, h, giro) {
        if (!pronta(im)) { return; }
        var w = h * im.naturalWidth / im.naturalHeight;
        c.save(); c.translate(x, y - h / 2); if (giro) { c.rotate(giro); } c.drawImage(im, -w / 2, -h / 2, w, h); c.restore();
    }
    function arcoiris(c, texto, x, y, tam, largura) {
        c.font = '800 ' + tam + 'px ' + FONTE; c.textAlign = 'left'; c.textBaseline = 'middle'; c.lineJoin = 'round';
        var L = texto.split(''), W = L.map(function (l) { return c.measureText(l).width + tam * 0.03; }), total = W.reduce(function (a, b) { return a + b; }, 0), k = Math.min(1, largura / total);
        c.save(); c.translate(x - total * k / 2, y); c.scale(k, k);
        [0, 1, 2].forEach(function (camada) {
            var px = 0, n = 0;
            L.forEach(function (l, i) {
                var dy = i % 2 ? -tam * 0.04 : tam * 0.02;
                if (camada === 0) { c.strokeStyle = ROXO; c.lineWidth = tam * 0.3; c.strokeText(l, px, dy + tam * 0.07); }
                if (camada === 1) { c.strokeStyle = '#fff'; c.lineWidth = tam * 0.2; c.strokeText(l, px, dy); }
                if (camada === 2) { c.fillStyle = RB[n % 7]; c.fillText(l, px, dy); }
                if (l !== ' ') { n++; } px += W[i];
            });
        });
        c.restore();
    }
    function linhas(c, texto, larg) {
        var r = [], atual = '';
        texto.split(' ').forEach(function (p) { var t = atual ? atual + ' ' + p : p; if (c.measureText(t).width > larg && atual) { r.push(atual); atual = p; } else { atual = t; } });
        r.push(atual); return r;
    }
    function raios(c, L, A, cx, cy, a, b) {
        c.fillStyle = a; c.fillRect(0, 0, L, A); c.fillStyle = b;
        for (var i = 0; i < 16; i++) { var t = i * Math.PI / 8; c.beginPath(); c.moveTo(cx, cy); c.lineTo(cx + 2600 * Math.cos(t), cy + 2600 * Math.sin(t)); c.lineTo(cx + 2600 * Math.cos(t + Math.PI / 16), cy + 2600 * Math.sin(t + Math.PI / 16)); c.closePath(); c.fill(); }
    }
    /** Salvar e mandar a imagem do canvas. Nada passa pelo servidor. */
    function botoesImagem(K, tela, nome, depois) {
        var caixa = K.cria('div', 'botoes centro'), salvar = K.cria('button', 'botao botao-grande botao-verde', '💾 Salvar imagem'), mandar = K.cria('button', 'botao botao-grande botao-rosa', '💜 Mandar');
        function comArquivo(f) { tela.toBlob(function (b) { if (b) { f(b); } }, 'image/png'); }
        function baixar(b) { var a = document.createElement('a'), u = URL.createObjectURL(b); a.href = u; a.download = nome + '.png'; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(u); }, 4000); }
        salvar.addEventListener('click', function () { depois(); comArquivo(function (b) { baixar(b); K.A.som('vitoria'); }); });
        mandar.addEventListener('click', function () {
            depois();
            comArquivo(function (b) {
                var arq = new File([b], nome + '.png', { type: 'image/png' });
                navigator.share({ files: [arq] }).catch(function (e) { if (e && e.name !== 'AbortError') { baixar(b); } });
            });
        });
        caixa.appendChild(salvar);
        try { if (navigator.canShare && navigator.canShare({ files: [new File([''], 'a.png', { type: 'image/png' })] })) { caixa.appendChild(mandar); } } catch (e) { /* sem compartilhar: so salva */ }
        return caixa;
    }

    /* ================= Corre, turma! ================= */
    E.corrida = function (K) {
        var cria = K.cria, por = K.por, A = K.A, palco = K.palco;
        var escolha = cria('div', 'repete-grade corre-escolha'), rec = 0;
        try { rec = parseInt(localStorage.getItem('alelupi:corrida') || '0', 10) || 0; } catch (e) { /* sem recorde */ }
        por(palco, cria('p', 'br-recado', rec ? 'Quem vai correr? Seu recorde: ' + rec + ' estrelas' : 'Quem vai correr?'), escolha);
        K.amigos.slice(1).forEach(function (a, i) {
            var b = K.semMexer(cria('button', 'repete-amigo'), 'Correr com ' + a.nome), im = cria('img'); im.src = a.alegre; im.alt = ''; b.style.setProperty('--c', RB[[0, 1, 3, 4][i]]); por(b, im, cria('b', '', a.nome));
            b.addEventListener('click', function () { palco.innerHTML = ''; jogar(a); }); escolha.appendChild(b);
        });

        function jogar(amigo) {
            var L = window.innerWidth < 700 ? 620 : 960, H = 480, CHAO = 400, PALAVRA = 'ALELUPI';
            var tela = cria('canvas', 'corre-tela'), c = tela.getContext('2d'), dpr = Math.min(2, window.devicePixelRatio || 1);
            tela.width = L * dpr; tela.height = H * dpr; tela.tabIndex = 0; tela.setAttribute('role', 'button'); tela.setAttribute('aria-label', 'Pular'); tela.style.aspectRatio = L + '/' + H;
            var dica = cria('p', 'br-recado', 'Toque para pular! Dois toques pulam mais alto.'); dica.setAttribute('role', 'status');
            por(palco, dica, tela); tela.focus({ preventScroll: true }); tela.scrollIntoView({ behavior: A.calmo ? 'auto' : 'smooth', block: 'center' });
            var corre = imagem(amigo.alegre), pula = imagem(amigo.acenando), livro = imagem(K.amigos[0].acenando);
            var y = 0, vy = 0, pulos = 0, vel = 270, x = 0, coisas = [], proxima = 500, vidas = 3, letras = 0, estrelas = 0, doi = 0, t = 0, vivo = true, chegou = 0, antes = 0, brilhos = [], ultimaLetra = 0;

            function saltar(ev) {
                if (ev) { ev.preventDefault(); }
                if (!vivo || chegou) { return; }
                if (pulos < 2) { vy = pulos ? 560 : 690; pulos++; K.nota(pulos === 1 ? 392 : 523, 0, 0.16, 'flauta', 0.12); }
            }
            tela.addEventListener('pointerdown', saltar);
            document.onkeydown = function (ev) { if (!vivo || ev.repeat) { return; } if (ev.key === ' ' || ev.key === 'ArrowUp') { saltar(ev); } };

            function nova() {
                var r = Math.random();
                if (letras < 7 && x - ultimaLetra > 1500) { ultimaLetra = x; coisas.push({ t: 'letra', x: x + L + 60, y: 130 + Math.random() * 60, l: PALAVRA.charAt(letras), n: letras }); }
                else if (r < 0.42) { for (var i = 0; i < 3; i++) { coisas.push({ t: 'estrela', x: x + L + 60 + i * 62, y: 60 + 70 * Math.sin((i + 1) * Math.PI / 4) + (r < 0.2 ? 70 : 0) }); } }
                else { coisas.push({ t: 'pedra', x: x + L + 60, y: 0, e: ['🪨', '🌵', '🪵', '🍄'][Math.floor(Math.random() * 4)] }); }
                proxima = x + 330 + Math.random() * 260 + vel * 0.35;
            }
            function brilho(px, py, cor) { for (var i = 0; i < 9; i++) { var a = Math.random() * 6.28; brilhos.push({ x: px, y: py, vx: Math.cos(a) * 170, vy: Math.sin(a) * 170, v: 0.5, c: cor }); } }
            function morro(desl, base, alt, passo, cor) { c.fillStyle = cor; c.beginPath(); c.moveTo(0, H); for (var i = 0; i <= L; i += 16) { c.lineTo(i, base - alt * Math.sin((i + desl) / passo) - alt * 0.5 * Math.sin((i + desl) / passo * 2.3)); } c.lineTo(L, H); c.closePath(); c.fill(); }

            function quadro(agora) {
                if (!tela.isConnected) { vivo = false; return; }
                requestAnimationFrame(quadro);
                var dt = Math.min(0.04, (agora - antes) / 1000 || 0.016); antes = agora;
                if (document.hidden) { return; }
                t += dt;
                if (vivo) {
                    if (!chegou) { x += vel * dt; vel = Math.min(480, 270 + x * 0.011); if (x > proxima && letras < 7) { nova(); } }
                    y += vy * dt; vy -= 1750 * dt; if (y <= 0) { y = 0; vy = 0; pulos = 0; }
                    doi = Math.max(0, doi - dt);
                    coisas = coisas.filter(function (o) {
                        var sx = o.x - x, dx = Math.abs(sx - 130);
                        if (o.fora || sx < -80) { return false; }
                        if (o.t === 'pedra') { if (dx < 40 && y < 42 && !doi) { doi = 1.4; vidas--; A.som('errado'); if (vidas <= 0) { acaba(false); } } return true; }
                        if (dx < 50 && Math.abs(y + 62 - o.y) < 74) {
                            if (o.t === 'estrela') { estrelas++; K.nota(660 + (estrelas % 6) * 70, 0, 0.14, 'xilofone', 0.16); brilho(130, CHAO - o.y, '#FFD400'); }
                            else { letras++; ultimaLetra = x; K.nota([262, 294, 330, 349, 392, 440, 523][o.n], 0, 0.5, 'xilofone', 0.3); A.falar(o.l === 'P' ? 'pê' : o.l); brilho(130, CHAO - o.y, RB[o.n]); dica.textContent = letras < 7 ? 'Letras: ' + PALAVRA.slice(0, letras) : 'ALELUPI! Você completou!'; if (letras === 7) { chegou = 0.01; A.som('vitoria'); } }
                            return false;
                        }
                        return true;
                    });
                    if (chegou) { chegou += dt; if (pulos === 0 && y === 0) { vy = 480; } if (chegou > 3) { acaba(true); } }
                }
                desenha(dt);
            }
            function desenha(dt) {
                c.setTransform(dpr, 0, 0, dpr, 0, 0);
                var fase = Math.min(3, Math.floor(letras / 2)), CEU = [['#4FC3FF', '#D8F6FF'], ['#FF9A5A', '#FFE9A0'], ['#8A5AE8', '#FFB0D8'], ['#1FA8FF', '#FFF2A6']][fase];
                var g = c.createLinearGradient(0, 0, 0, CHAO); g.addColorStop(0, CEU[0]); g.addColorStop(1, CEU[1]); c.fillStyle = g; c.fillRect(0, 0, L, H);
                c.fillStyle = 'rgba(255,255,255,.85)';
                for (var i = 0; i < 5; i++) { var nx = ((i * 300 - x * 0.12) % (L + 300) + L + 300) % (L + 300) - 120, ny = 60 + (i * 53) % 110; [[0, 0, 30], [32, -14, 36], [68, 0, 28]].forEach(function (b) { c.beginPath(); c.arc(nx + b[0], ny + b[1], b[2], 0, 6.3); c.fill(); }); }
                morro(x * 0.25, 320, 38, 190, ['#8FD97A', '#F0A860', '#B07AE0', '#8FD97A'][fase]); morro(x * 0.5 + 200, 362, 24, 130, ['#6CC65A', '#E08A4A', '#945AD0', '#6CC65A'][fase]);
                c.fillStyle = ROXO; c.fillRect(0, CHAO - 5, L, H); c.fillStyle = ['#58B84A', '#D8743A', '#7A44B8', '#58B84A'][fase]; c.fillRect(0, CHAO, L, H);
                c.fillStyle = 'rgba(255,255,255,.28)'; for (i = 0; i < 16; i++) { var gx = ((i * 80 - x) % (L + 80) + L + 80) % (L + 80) - 40; c.fillRect(gx, CHAO + 22 + (i % 3) * 16, 34, 6); }
                c.textAlign = 'center'; c.textBaseline = 'middle';
                coisas.forEach(function (o) {
                    var sx = o.x - x;
                    if (o.t === 'pedra') { c.font = '62px sans-serif'; c.fillStyle = '#000'; c.fillText(o.e, sx, CHAO - 24); }
                    else if (o.t === 'estrela') { c.font = '40px sans-serif'; c.fillStyle = '#000'; c.fillText('⭐', sx, CHAO - o.y + 5 * Math.sin(t * 5 + o.x)); }
                    else { var by = CHAO - o.y + 8 * Math.sin(t * 4); c.beginPath(); c.arc(sx, by, 40 + 3 * Math.sin(t * 8), 0, 6.3); c.fillStyle = '#fff'; c.fill(); c.lineWidth = 6; c.strokeStyle = ROXO; c.stroke(); c.font = '800 54px ' + FONTE; c.fillStyle = RB[o.n]; c.fillText(o.l, sx, by + 5); }
                });
                if (chegou) { figura(c, livro, L - 170, CHAO + 8 - Math.abs(Math.sin(t * 6)) * 34, 190, 0.08 * Math.sin(t * 6)); }
                c.fillStyle = 'rgba(40,10,80,.22)'; c.beginPath(); c.ellipse(130, CHAO + 6, Math.max(14, 44 - y * 0.12), 9, 0, 0, 6.3); c.fill();
                if (!doi || Math.floor(t * 12) % 2) { figura(c, y > 4 ? pula : corre, 130, CHAO + 6 - y - (y > 0 ? 0 : Math.abs(Math.sin(t * 13)) * 9), 128, y > 4 ? -0.12 : 0.1 * Math.sin(t * 13)); }
                brilhos = brilhos.filter(function (b) { b.v -= dt; b.x += b.vx * dt; b.y += b.vy * dt; if (b.v <= 0) { return false; } c.globalAlpha = b.v * 2; c.fillStyle = b.c; c.beginPath(); c.arc(b.x, b.y, 7, 0, 6.3); c.fill(); c.globalAlpha = 1; return true; });
                c.font = '30px sans-serif'; c.textAlign = 'left'; c.fillStyle = '#000'; for (i = 0; i < 3; i++) { c.fillText(i < vidas ? '❤️' : '🤍', 16 + i * 40, 32); }
                c.textAlign = 'right'; c.font = '800 34px ' + FONTE; c.lineWidth = 8; c.strokeStyle = ROXO; c.lineJoin = 'round'; c.strokeText('⭐ ' + estrelas, L - 18, 34); c.fillStyle = '#fff'; c.fillText('⭐ ' + estrelas, L - 18, 34);
                c.textAlign = 'center'; for (i = 0; i < 7; i++) { var lx = L / 2 + (i - 3) * 36 + 8; c.font = '800 36px ' + FONTE; c.strokeStyle = i < letras ? ROXO : 'rgba(90,31,160,.25)'; c.strokeText(PALAVRA.charAt(i), lx, 34); c.fillStyle = i < letras ? RB[i] : 'rgba(255,255,255,.55)'; c.fillText(PALAVRA.charAt(i), lx, 34); }
            }
            function acaba(ganhou) {
                vivo = false; document.onkeydown = null;
                var novo = estrelas > rec; if (novo) { try { localStorage.setItem('alelupi:corrida', String(estrelas)); } catch (e) { /* sem espaco */ } }
                K.terminar(ganhou ? (vidas === 3 ? 3 : 2) : (letras >= 3 ? 1 : 0), ganhou ? 'Você chegou!' : 'Quase lá!', (ganhou ? 'Juntou todas as letras de Alelupi e pegou ' : 'Você pegou ' + letras + ' de 7 letras e ') + estrelas + ' estrelas.' + (novo ? ' Novo recorde!' : ''));
            }
            requestAnimationFrame(function (a) { antes = a; quadro(a); });
        }
    };

    /* ================= Estudio de adesivos ================= */
    E.estudio = function (K) {
        var cria = K.cria, por = K.por, A = K.A, L = 1200, H = 900;
        var tela = cria('canvas', 'estudio-tela'), c = tela.getContext('2d'); tela.width = L; tela.height = H; tela.setAttribute('role', 'img'); tela.setAttribute('aria-label', 'Sua cena com adesivos');
        var FUNDOS = [['☀️ Jardim', '#5CC8FF', '#E6FAFF', '#7ED957'], ['🌙 Noite', '#1A1F6B', '#6A4BD8', '#3A3A9A'], ['🌊 Mar', '#22B8F0', '#0B5CB0', '#F4D58A'], ['🌅 Deserto', '#FF8A5A', '#FFE0A0', '#E8B060'], ['🍭 Doces', '#FFB0DC', '#FFF0F8', '#FF8AC0'], ['🌈 Arco-íris', '#8FDCFF', '#FFF6D0', '#8FD97A']];
        var ADES = '👑 🎩 🕶️ 🎀 🎈 🎂 🎁 ⭐ 🌈 ❤️ 🎸 🥁 🎺 ☁️ 🌳 🌻 🍎 🐟 🐳 🐑 🦋 🚢 ⛺ 🏰 🔥 🕊️ ☂️ 🎄'.split(' ');
        var cena = { f: 0, o: [] }, sel = -1, IM = {}, arrasta = null, GUARDA = 'alelupi:estudio';
        function img(src) { if (!IM[src]) { IM[src] = imagem(src); IM[src].onload = desenha; } return IM[src]; }
        var BONS = {}; K.amigos.forEach(function (a) { BONS[a.k + '-1'] = a.alegre; BONS[a.k + '-2'] = a.acenando; });
        try {
            var s = JSON.parse(localStorage.getItem(GUARDA) || 'null');
            if (s && Array.isArray(s.o) && FUNDOS[s.f]) { cena = { f: s.f, o: s.o.filter(function (o) { return o && (BONS[o.i] || ADES.indexOf(o.e) > -1) && [o.x, o.y, o.s, o.g].every(isFinite); }).slice(0, 40) }; }
        } catch (e) { /* comeca vazio */ }

        function fundo() {
            var f = FUNDOS[cena.f], g = c.createLinearGradient(0, 0, 0, 680), i; g.addColorStop(0, f[1]); g.addColorStop(1, f[2]); c.fillStyle = g; c.fillRect(0, 0, L, H);
            if (cena.f === 1) { c.fillStyle = '#FFF6C0'; for (i = 0; i < 50; i++) { c.beginPath(); c.arc((i * 271) % L, (i * 137) % 600, 2 + i % 4, 0, 6.3); c.fill(); } c.beginPath(); c.arc(1010, 150, 74, 0, 6.3); c.fill(); }
            else if (cena.f === 2) { c.strokeStyle = 'rgba(255,255,255,.5)'; c.lineWidth = 5; for (i = 0; i < 22; i++) { c.beginPath(); c.arc((i * 331) % L, (i * 197) % 700, 8 + (i * 7) % 24, 0, 6.3); c.stroke(); } }
            else { c.fillStyle = '#FFE14A'; c.beginPath(); c.arc(160, 150, 78, 0, 6.3); c.fill(); }
            if (cena.f === 5) { RB.forEach(function (co, k) { c.strokeStyle = co; c.lineWidth = 32; c.beginPath(); c.arc(L / 2, 760, 560 - k * 32, Math.PI, 2 * Math.PI); c.stroke(); }); }
            c.fillStyle = f[3]; c.beginPath(); c.moveTo(0, H); for (i = 0; i <= L; i += 30) { c.lineTo(i, 690 + 26 * Math.sin(i / 170)); } c.lineTo(L, H); c.closePath(); c.fill();
        }
        function tam(o) { if (o.i) { var im = img(BONS[o.i]); return pronta(im) ? [330 * im.naturalWidth / im.naturalHeight * o.s, 330 * o.s] : [300 * o.s, 330 * o.s]; } return [150 * o.s, 150 * o.s]; }
        function desenha(limpo) {
            fundo();
            cena.o.forEach(function (o, n) {
                var t = tam(o); c.save(); c.translate(o.x, o.y); c.rotate(o.g);
                if (o.i) { var im = img(BONS[o.i]); if (pronta(im)) { c.drawImage(im, -t[0] / 2, -t[1] / 2, t[0], t[1]); } }
                else { c.font = 128 * o.s + 'px sans-serif'; c.textAlign = 'center'; c.textBaseline = 'middle'; c.fillStyle = '#000'; c.fillText(o.e, 0, 6); }
                if (n === sel && limpo !== true) { c.strokeStyle = '#fff'; c.lineWidth = 10; c.strokeRect(-t[0] / 2 - 8, -t[1] / 2 - 8, t[0] + 16, t[1] + 16); c.strokeStyle = ROXO; c.lineWidth = 5; c.setLineDash([18, 12]); c.strokeRect(-t[0] / 2 - 8, -t[1] / 2 - 8, t[0] + 16, t[1] + 16); }
                c.restore();
            });
            if (limpo === true) { c.font = '800 40px ' + FONTE; c.textAlign = 'right'; c.textBaseline = 'alphabetic'; c.lineWidth = 10; c.strokeStyle = ROXO; c.lineJoin = 'round'; c.strokeText('alelupi.com.br', L - 26, H - 26); c.fillStyle = '#fff'; c.fillText('alelupi.com.br', L - 26, H - 26); }
        }
        function guarda() { try { localStorage.setItem(GUARDA, JSON.stringify(cena)); } catch (e) { /* sem espaco */ } }
        function muda() { [].forEach.call(ferr.children, function (b, i) { b.disabled = i < 6 ? sel < 0 : !cena.o.length; }); desenha(); guarda(); }
        function bota(o) { if (cena.o.length >= 40) { recado.textContent = 'A cena está cheia! Apague alguma coisa.'; return; } o.x = L / 2 + (Math.random() - 0.5) * 420; o.y = o.i ? 590 : 330 + (Math.random() - 0.5) * 260; o.s = 1; o.g = 0; cena.o.push(o); sel = cena.o.length - 1; A.som('clique'); muda(); if (cena.o.length === 5) { A.guardar('brincar', 'estudio', 3); } }
        function ponto(ev) { var r = tela.getBoundingClientRect(); return [(ev.clientX - r.left) / r.width * L, (ev.clientY - r.top) / r.height * H]; }
        function acha(p) { for (var n = cena.o.length - 1; n >= 0; n--) { var o = cena.o[n], t = tam(o), dx = p[0] - o.x, dy = p[1] - o.y, a = -o.g, x = dx * Math.cos(a) - dy * Math.sin(a), y = dx * Math.sin(a) + dy * Math.cos(a); if (Math.abs(x) < Math.max(55, t[0] / 2) && Math.abs(y) < Math.max(55, t[1] / 2)) { return n; } } return -1; }
        tela.addEventListener('pointerdown', function (ev) { var p = ponto(ev); sel = acha(p); if (sel > -1) { ev.preventDefault(); arrasta = [p[0] - cena.o[sel].x, p[1] - cena.o[sel].y]; tela.setPointerCapture(ev.pointerId); } muda(); });
        tela.addEventListener('pointermove', function (ev) { if (!arrasta || sel < 0) { return; } var p = ponto(ev); cena.o[sel].x = Math.max(0, Math.min(L, p[0] - arrasta[0])); cena.o[sel].y = Math.max(0, Math.min(H, p[1] - arrasta[1])); desenha(); });
        ['pointerup', 'pointercancel'].forEach(function (n) { tela.addEventListener(n, function () { if (arrasta) { arrasta = null; guarda(); } }); });

        var recado = cria('p', 'br-recado', 'Toque num amigo ou adesivo e arraste!'); recado.setAttribute('role', 'status');
        var ferr = cria('div', 'estudio-ferramentas');
        [['➕', 'Maior', function (o) { o.s = Math.min(3, o.s * 1.18); }], ['➖', 'Menor', function (o) { o.s = Math.max(0.35, o.s / 1.18); }], ['↪️', 'Girar', function (o) { o.g = (o.g + 0.26) % 6.2832; }], ['⬆️', 'Para a frente', function (o) { cena.o.splice(sel, 1); cena.o.push(o); sel = cena.o.length - 1; }], ['👯', 'Copiar', function (o) { if (cena.o.length < 40) { cena.o.push({ i: o.i, e: o.e, x: Math.min(L, o.x + 90), y: o.y, s: o.s, g: o.g }); sel = cena.o.length - 1; } }], ['🗑️', 'Apagar', function () { cena.o.splice(sel, 1); sel = -1; }], ['🧹', 'Limpar tudo', function () { cena.o = []; sel = -1; }]].forEach(function (x, i) {
            var b = K.semMexer(cria('button', 'ferramenta'), x[1]); por(b, cria('span', '', x[0]), cria('small', '', x[1]));
            b.addEventListener('click', function () { if (i === 6 || cena.o[sel]) { x[2](cena.o[sel]); A.som('clique'); muda(); } }); ferr.appendChild(b);
        });
        var turma = cria('div', 'estudio-turma'), ades = cria('div', 'estudio-adesivos'), fundos = cria('div', 'banda-escolha');
        K.amigos.forEach(function (a) { ['1', '2'].forEach(function (k) { var b = K.semMexer(cria('button', 'adesivo'), a.nome + (k === '2' ? ' acenando' : '')), im = cria('img'); im.src = BONS[a.k + '-' + k]; im.alt = ''; b.appendChild(im); b.addEventListener('click', function () { bota({ i: a.k + '-' + k }); }); turma.appendChild(b); }); });
        ADES.forEach(function (e) { var b = K.semMexer(cria('button', 'adesivo', e), 'Adesivo ' + e); b.addEventListener('click', function () { bota({ e: e }); }); ades.appendChild(b); });
        FUNDOS.forEach(function (f, i) { var b = cria('button', 'ficha' + (i === cena.f ? ' ligada' : ''), f[0]); b.addEventListener('click', function () { cena.f = i; [].forEach.call(fundos.children, function (o) { o.classList.toggle('ligada', o === b); }); A.som('clique'); muda(); }); fundos.appendChild(b); });
        por(K.palco, recado, fundos, tela, ferr, por(cria('div', 'br-caixa estudio-caixa'), turma, ades), botoesImagem(K, tela, 'minha-cena-alelupi', function () { sel = -1; desenha(true); }));
        muda();
    };

    /* ================= Cartoes ================= */
    E.cartao = function (K) {
        var cria = K.cria, por = K.por, L = 1080, H = 1350;
        var T = {
            parabens: ['🎂 Parabéns', 'Parabéns!', ['#FF5C9A', '#FF78AE'], 'Hoje é o seu dia! Deus te fez, que alegria!', '🎈🎂🎁⭐'],
            natal: ['🎄 Natal', 'Feliz Natal!', ['#1F8A4A', '#28A058'], 'Jesus nasceu! O maior presente de todos.', '🎄⭐🔔🎁'],
            anonovo: ['🎆 Ano Novo', 'Feliz Ano Novo!', ['#2B3FA8', '#3A50C8'], 'Todo dia é dia de recomeçar com Deus!', '🎆⭐✨🎉'],
            obrigado: ['🙏 Obrigado', 'Obrigado!', ['#FF9A1F', '#FFAE40'], 'Você é um presente de Deus na minha vida!', '🌻💛⭐🌈'],
            amo: ['💜 Amo você', 'Amo você!', ['#8A4BE8', '#9C62F0'], 'O amor é paciente e bondoso, igual a você!', '💜💖💛💙'],
            campeao: ['🏆 Campeão', 'Campeão!', ['#1FA0F0', '#44B4F8'], 'Este certificado vai para quem aprendeu, cantou e brincou com o Alelupi!', '🏆⭐🥇🎖️']
        };
        var tipo = K.dezembro ? 'natal' : 'parabens', amigo = 0, IM = K.amigos.map(function (a) { var i = imagem(a.acenando); i.onload = function () { desenha(); }; return i; });
        var tela = cria('canvas', 'cartao-tela'), c = tela.getContext('2d'); tela.width = L; tela.height = H; tela.setAttribute('role', 'img'); tela.setAttribute('aria-label', 'Seu cartão');
        function campo(id, rot, max) { var l = cria('label', 'br-rotulo', rot), i = cria('input', 'br-campo'); i.id = id; l.htmlFor = id; i.maxLength = max; i.autocomplete = 'off'; i.addEventListener('input', desenha); return [l, i]; }
        var para = campo('cartao-para', 'Para quem é?', 22), de = campo('cartao-de', 'Quem está mandando?', 22);

        function desenha() {
            var t = T[tipo], i; raios(c, L, H, L / 2, 640, t[2][0], t[2][1]);
            c.lineJoin = 'round'; c.strokeStyle = '#fff'; c.lineWidth = 16; c.beginPath(); if (c.roundRect) { c.roundRect(34, 34, L - 68, H - 68, 60); } else { c.rect(34, 34, L - 68, H - 68); } c.stroke(); c.strokeStyle = '#FFD400'; c.lineWidth = 7; c.setLineDash([2, 26]); c.lineCap = 'round'; c.stroke(); c.setLineDash([]); c.lineCap = 'butt';
            var E4 = Array.from(t[4].replace(/\uFE0F/g, '')); c.textAlign = 'center'; c.textBaseline = 'middle'; c.fillStyle = '#000';
            [[130, 330, 84], [950, 330, 84], [120, 640, 74], [962, 640, 74]].forEach(function (p, k) { c.font = p[2] + 'px sans-serif'; c.fillText(E4[k % E4.length], p[0], p[1]); });
            arcoiris(c, t[1], L / 2, 170, 168, L - 170);
            figura(c, IM[amigo], L / 2, 830, amigo ? 510 : 460, 0);
            c.fillStyle = '#fff'; c.strokeStyle = ROXO; c.lineWidth = 12; c.beginPath(); if (c.roundRect) { c.roundRect(90, 850, L - 180, 350, 54); } else { c.rect(90, 850, L - 180, 350); } c.fill(); c.stroke();
            var p = para[1].value.trim(), d = de[1].value.trim(), y = 925;
            c.textAlign = 'center'; c.textBaseline = 'middle'; c.fillStyle = '#FF3B5C';
            if (p) { i = 84; do { c.font = '800 ' + i + 'px ' + FONTE; i -= 4; } while (c.measureText(p).width > 820 && i > 30); c.fillText(p, L / 2, y); y += 92; } else { y += 26; }
            c.fillStyle = '#3B1270'; c.font = '700 48px ' + FONTE; linhas(c, t[3], 820).forEach(function (l) { c.fillText(l, L / 2, y); y += 58; });
            if (d) { c.fillStyle = ROXO; c.font = '800 44px ' + FONTE; c.fillText('Com carinho, ' + d, L / 2, 1158); }
            c.font = '800 44px ' + FONTE; c.lineWidth = 10; c.strokeStyle = ROXO; c.strokeText('alelupi.com.br', L / 2, 1262); c.fillStyle = '#fff'; c.fillText('alelupi.com.br', L / 2, 1262);
        }
        var tipos = cria('div', 'banda-escolha'), quem = cria('div', 'estudio-turma');
        Object.keys(T).forEach(function (k) { var b = cria('button', 'ficha' + (k === tipo ? ' ligada' : ''), T[k][0]); b.addEventListener('click', function () { tipo = k; [].forEach.call(tipos.children, function (o) { o.classList.toggle('ligada', o === b); }); K.A.som('clique'); desenha(); }); tipos.appendChild(b); });
        K.amigos.forEach(function (a, i) { var b = K.semMexer(cria('button', 'adesivo' + (i ? '' : ' ligada')), a.nome), im = cria('img'); im.src = a.alegre; im.alt = ''; b.appendChild(im); b.addEventListener('click', function () { amigo = i; [].forEach.call(quem.children, function (o) { o.classList.toggle('ligada', o === b); }); K.A.som('clique'); desenha(); }); quem.appendChild(b); });
        var lado = por(cria('div', 'br-caixa cartao-lado'), cria('p', 'br-rotulo', 'Escolha o cartão'), tipos, para[0], para[1], de[0], de[1], cria('p', 'br-rotulo', 'Quem aparece?'), quem);
        por(K.palco, por(cria('div', 'cartao-grade'), tela, lado), botoesImagem(K, tela, 'cartao-alelupi', function () { desenha(); K.A.guardar('brincar', 'cartao', 3); }));
        desenha(); if (document.fonts && document.fonts.load) { Promise.all([document.fonts.load('800 80px "Baloo 2"', 'Parabéns'), document.fonts.load('700 48px "Baloo 2"', 'Você')]).then(desenha, function () { /* usa a fonte do sistema */ }); }
    };
})();
