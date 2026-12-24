/* Alelupi - caixa magica: fundos, ponteiro do mouse, rastro, estrelas escondidas, sorteio, busca e visitas da turma. */
(function () {
    'use strict';

    var A = window.Alelupi;
    if (!A) { return; }
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
    var raiz = document.documentElement;
    var CORES = ['#FF3B5C', '#FF8A00', '#FFD400', '#2ECC52', '#1FA8FF', '#A24BFF', '#FF5CC0'];
    var mouse = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;

    function ler(k) { try { return localStorage.getItem('alelupi:' + k); } catch (e) { return null; } }
    function gravar(k, v) { try { localStorage.setItem('alelupi:' + k, v); } catch (e) { /* sem espaco: vale so nesta pagina */ } }
    function sorte(a, b) { return a + Math.random() * (b - a); }
    function efeitos() { return !A.calmo && !raiz.classList.contains('sem-efeitos'); }

    /* ---------- Desenho das faiscas (rastro do mouse, toque e festa) ---------- */
    var tela = document.createElement('canvas'), cx = tela.getContext('2d'), faiscas = [], rodando = false, dpr = 1;
    tela.className = 'magia-tela'; tela.setAttribute('aria-hidden', 'true');
    document.body.appendChild(tela);
    /* ---------- Desenho do fundo (neve, bolhas, estrelas, doces) ---------- */
    var ceu = document.createElement('canvas'), cc = ceu.getContext('2d'), graos = [], fundoLigado = false;
    ceu.className = 'magia-ceu'; ceu.setAttribute('aria-hidden', 'true');
    ($('.ceu') || document.body).appendChild(ceu);

    function medir() {
        dpr = Math.min(2, window.devicePixelRatio || 1);
        [tela, ceu].forEach(function (t) { t.width = Math.round(window.innerWidth * dpr); t.height = Math.round(window.innerHeight * dpr); });
    }
    medir();
    window.addEventListener('resize', medir);

    function estrela(c, x, y, r, giro) {
        c.beginPath();
        for (var i = 0; i < 10; i++) {
            var q = i % 2 ? r * 0.48 : r, a = giro + i * Math.PI / 5;
            c[i ? 'lineTo' : 'moveTo'](x + q * Math.cos(a), y + q * Math.sin(a));
        }
        c.closePath();
    }
    function faisca(x, y, vx, vy, r, vida, forma) {
        if (faiscas.length > 260) { faiscas.shift(); }
        faiscas.push({ x: x, y: y, vx: vx, vy: vy, r: r, v: vida, t: vida, c: CORES[Math.floor(Math.random() * 7)], g: Math.random() * 6, f: forma || 0 });
        if (!rodando) { rodando = true; requestAnimationFrame(passo); }
    }
    var antes = 0;
    function passo(agora) {
        var dt = Math.min(0.05, (agora - antes) / 1000 || 0.016); antes = agora;
        cx.setTransform(dpr, 0, 0, dpr, 0, 0);
        cx.clearRect(0, 0, window.innerWidth, window.innerHeight);
        faiscas = faiscas.filter(function (p) { return (p.v -= dt) > 0; });
        faiscas.forEach(function (p) {
            p.x += p.vx * dt; p.y += p.vy * dt; p.vy += 420 * dt; p.g += 4 * dt;
            var k = p.v / p.t;
            cx.globalAlpha = Math.min(1, k * 1.6);
            cx.fillStyle = p.c; cx.strokeStyle = '#5A1FA0'; cx.lineWidth = 1.5;
            if (p.f === 1) { cx.save(); cx.translate(p.x, p.y); cx.rotate(p.g); cx.fillRect(-p.r, -p.r * 0.5, p.r * 2, p.r); cx.restore(); return; }
            estrela(cx, p.x, p.y, p.r * (0.5 + 0.5 * k), p.g); cx.fill(); cx.stroke();
        });
        cx.globalAlpha = 1;
        if (faiscas.length) { requestAnimationFrame(passo); } else { rodando = false; }
    }
    function explosao(x, y, n, forca, papel) {
        if (!efeitos()) { return; }
        for (var i = 0; i < n; i++) {
            var a = Math.random() * 6.28, v = sorte(0.3, 1) * forca;
            faisca(x, y, Math.cos(a) * v, Math.sin(a) * v - forca * 0.4, sorte(5, 11), sorte(0.5, 1.1), papel && i % 3 ? 1 : 0);
        }
    }

    var ux = 0, uy = 0;
    document.addEventListener('pointermove', function (ev) {
        if (ev.pointerType !== 'mouse' || !efeitos() || raiz.getAttribute('data-ponteiro') === 'normal') { return; }
        var dx = ev.clientX - ux, dy = ev.clientY - uy;
        if (dx * dx + dy * dy < 500) { return; }
        ux = ev.clientX; uy = ev.clientY;
        faisca(ux + 8, uy + 8, sorte(-40, 40), sorte(-60, 10), sorte(3, 7), sorte(0.4, 0.8));
    }, { passive: true });
    document.addEventListener('pointerdown', function (ev) { explosao(ev.clientX, ev.clientY, 9, 230); }, { passive: true });

    /* ---------- Fundo animado de cada tema ---------- */
    var TIPOS = { natal: 60, noite: 46, mar: 26, doces: 20, arco: 26, sol: 0 };
    var DOCES = ['🍭', '🍬', '🧁', '🍩', '🍪'], PEIXES = ['🐠', '🐟', '🐡', '🐳'];
    function criarGraos(tema) {
        var n = TIPOS[tema] || 0, i;
        graos = [];
        if (window.innerWidth < 700) { n = Math.round(n * 0.6); }
        for (i = 0; i < n; i++) { graos.push({ x: Math.random(), y: Math.random(), r: Math.random(), v: sorte(0.5, 1), o: Math.random() * 6.28, i: i }); }
    }
    var antesF = 0, cadente = null;
    function passoFundo(agora) {
        if (!fundoLigado) { return; }
        requestAnimationFrame(passoFundo);
        if (agora - antesF < 32) { return; }
        var dt = Math.min(0.1, (agora - antesF) / 1000); antesF = agora;
        var L = window.innerWidth, H = window.innerHeight, tema = raiz.getAttribute('data-tema'), t = agora / 1000;
        cc.setTransform(dpr, 0, 0, dpr, 0, 0); cc.clearRect(0, 0, L, H);
        cc.textAlign = 'center'; cc.textBaseline = 'middle';
        graos.forEach(function (g) {
            var x, y;
            if (tema === 'natal') {
                g.y += dt * (0.03 + 0.05 * g.r) * g.v; if (g.y > 1.03) { g.y = -0.03; g.x = Math.random(); }
                x = g.x * L + Math.sin(t * 0.7 + g.o) * 22; y = g.y * H;
                cc.globalAlpha = 0.55 + 0.4 * g.r; cc.fillStyle = '#fff';
                cc.beginPath(); cc.arc(x, y, 2 + 5 * g.r, 0, 6.3); cc.fill();
            } else if (tema === 'noite') {
                cc.globalAlpha = 0.35 + 0.6 * Math.abs(Math.sin(t * g.v + g.o)); cc.fillStyle = g.i % 4 ? '#fff' : '#FFE27A';
                estrela(cc, g.x * L, g.y * H, 2 + 6 * g.r * g.r, g.o); cc.fill();
            } else if (tema === 'mar') {
                if (g.i % 5 === 0) {
                    var dir = g.i % 2 ? 1 : -1; g.x += dt * 0.035 * g.v * dir;
                    if (g.x > 1.08) { g.x = -0.08; } if (g.x < -0.08) { g.x = 1.08; }
                    cc.save(); cc.globalAlpha = 0.75; cc.translate(g.x * L, g.y * H + Math.sin(t + g.o) * 14); cc.scale(-dir, 1);
                    cc.font = (26 + 22 * g.r) + 'px sans-serif'; cc.fillText(PEIXES[(g.i / 5) % 4], 0, 0); cc.restore();
                } else {
                    g.y -= dt * (0.05 + 0.06 * g.r); if (g.y < -0.05) { g.y = 1.05; g.x = Math.random(); }
                    x = g.x * L + Math.sin(t + g.o) * 12; y = g.y * H;
                    cc.globalAlpha = 0.55; cc.strokeStyle = '#fff'; cc.lineWidth = 2; cc.beginPath(); cc.arc(x, y, 5 + 13 * g.r, 0, 6.3); cc.stroke();
                }
            } else {
                g.y += dt * (0.035 + 0.03 * g.r); if (g.y > 1.06) { g.y = -0.06; g.x = Math.random(); }
                cc.save(); cc.globalAlpha = 0.7; cc.translate(g.x * L + Math.sin(t * 0.6 + g.o) * 18, g.y * H); cc.rotate(t * 0.5 * (g.i % 2 ? 1 : -1) + g.o);
                if (tema === 'doces') { cc.font = (24 + 18 * g.r) + 'px sans-serif'; cc.fillText(DOCES[g.i % 5], 0, 0); }
                else { cc.fillStyle = CORES[g.i % 7]; estrela(cc, 0, 0, 7 + 9 * g.r, 0); cc.fill(); }
                cc.restore();
            }
        });
        if (tema === 'noite') {
            if (!cadente && Math.random() < 0.006) { cadente = { x: sorte(0.2, 0.9) * L, y: sorte(0, 0.3) * H, v: 1 }; }
            if (cadente) {
                cadente.v -= dt; cadente.x -= 620 * dt; cadente.y += 260 * dt;
                cc.globalAlpha = Math.max(0, cadente.v); cc.strokeStyle = '#FFF6C0'; cc.lineWidth = 4; cc.lineCap = 'round';
                cc.beginPath(); cc.moveTo(cadente.x, cadente.y); cc.lineTo(cadente.x + 90, cadente.y - 38); cc.stroke();
                if (cadente.v <= 0) { cadente = null; }
            }
        }
        cc.globalAlpha = 1;
    }
    function ligarFundo() {
        var liga = efeitos() && !document.hidden && graos.length > 0;
        if (liga && !fundoLigado) { fundoLigado = true; antesF = 0; requestAnimationFrame(passoFundo); }
        if (!liga) { fundoLigado = false; cc.setTransform(1, 0, 0, 1, 0, 0); cc.clearRect(0, 0, ceu.width, ceu.height); }
    }
    document.addEventListener('visibilitychange', ligarFundo);

    /* ---------- Painel ---------- */
    var caixa = $('[data-magia]'), painel = $('#magia-painel'), abrir = $('[data-magia-abrir]'), dica = $('[data-magia-dica]');
    var EMOJIS = { natal: ['🎄', '⭐', '🔔', '🎁'], noite: ['🌙', '⭐', '💤', '🌟'], mar: ['🐚', '🐙', '🌊', '🦀'], doces: ['🍭', '🧁', '🍬', '🍩'], arco: ['🌈', '⭐', '💜', '✨'], sol: ['⭐', '🎵', '❤️', '✨'] };

    function marcar(attr, valor) { $$('[' + attr + ']').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute(attr) === valor ? 'true' : 'false'); }); }
    function usarTema(t) {
        var real = window.AlelupiTema.aplicar(t);
        marcar('data-tema-op', t || 'auto');
        $$('.enfeite').forEach(function (e, i) { e.textContent = EMOJIS[real][i % 4]; });
        fundoLigado = false; criarGraos(real); setTimeout(ligarFundo, 40);
    }
    function usarPonteiro(p) { window.AlelupiTema.ponteiro(p); marcar('data-ponteiro-op', p || 'varinha'); }

    function mostrarPainel(sim) {
        painel.hidden = !sim; abrir.setAttribute('aria-expanded', sim ? 'true' : 'false');
        dica.hidden = true; caixa.classList.toggle('aberta', sim);
        if (sim) { A.som('clique'); $('[data-magia-fechar]').focus(); }
    }
    abrir.addEventListener('click', function () { mostrarPainel(painel.hidden); });
    $('[data-magia-fechar]').addEventListener('click', function () { mostrarPainel(false); abrir.focus(); });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && !painel.hidden) { mostrarPainel(false); abrir.focus(); } });
    document.addEventListener('click', function (ev) { if (!painel.hidden && !caixa.contains(ev.target)) { mostrarPainel(false); } });

    $$('[data-tema-op]').forEach(function (b) { b.addEventListener('click', function () { var t = b.getAttribute('data-tema-op'); gravar('tema', t); usarTema(t); A.som('certo'); }); });
    $$('[data-ponteiro-op]').forEach(function (b) { b.addEventListener('click', function () { var p = b.getAttribute('data-ponteiro-op'); gravar('ponteiro', p); usarPonteiro(p); A.som('clique'); }); });
    var bSom = $('[data-som]'), bEf = $('[data-efeitos]');
    function pintarChaves() {
        var m = A.mudo(), e = !raiz.classList.contains('sem-efeitos');
        bSom.setAttribute('aria-pressed', m ? 'false' : 'true'); bSom.firstElementChild.textContent = m ? '🔇' : '🔊';
        bEf.setAttribute('aria-pressed', e ? 'true' : 'false');
    }
    bSom.addEventListener('click', function () {
        gravar('som', A.mudo() ? '1' : '0'); pintarChaves();
        if (A.mudo()) { if ('speechSynthesis' in window) { window.speechSynthesis.cancel(); } } else { A.som('certo'); }
    });
    bEf.addEventListener('click', function () { var off = raiz.classList.toggle('sem-efeitos'); gravar('efeitos', off ? '0' : '1'); pintarChaves(); ligarFundo(); });

    /* ---------- Festa! ---------- */
    var festando = false;
    function festa() {
        if (festando) { return; }
        festando = true; mostrarPainel(false); raiz.classList.add('festa'); A.som('vitoria'); A.falar('É festa com o Alelupi!');
        var n = 0, tempo = setInterval(function () {
            explosao(sorte(0.1, 0.9) * window.innerWidth, sorte(0.15, 0.6) * window.innerHeight, 26, 420, true);
            if (++n >= 12) { clearInterval(tempo); raiz.classList.remove('festa'); festando = false; }
        }, 420);
    }
    $('[data-festa]').addEventListener('click', festa);
    var digitado = '';
    document.addEventListener('keydown', function (ev) {
        if (/^(INPUT|TEXTAREA|SELECT)$/.test(ev.target.tagName) || ev.key.length !== 1) { return; }
        digitado = (digitado + ev.key.toLowerCase()).slice(-7);
        if (digitado === 'alelupi') { digitado = ''; festa(); }
    });

    /* ---------- Balao de recado do botao ---------- */
    var sumir = null;
    function recado(t, ms) { dica.textContent = t; dica.hidden = false; clearTimeout(sumir); sumir = setTimeout(function () { dica.hidden = true; }, ms || 5000); }

    /* ---------- Estrelas escondidas ---------- */
    var achadas = (ler('tesouro') || '').split(',').filter(Boolean), estrelaEsc = $('[data-tesouro]');
    function pintarTesouro() {
        var total = parseInt(caixa.getAttribute('data-total'), 10) || 6;
        var todas = achadas.length >= total;
        $('[data-tesouro-conta]').textContent = achadas.length;
        $$('[data-premio]').forEach(function (b) { b.disabled = !todas; b.classList.toggle('trancado', !todas); });
        if (todas) { $('[data-tesouro-dica]').textContent = 'Você achou todas! A varinha dourada e o fundo arco-íris são seus!'; }
        return todas;
    }
    if (estrelaEsc) {
        var qual = estrelaEsc.getAttribute('data-tesouro');
        if (achadas.indexOf(qual) > -1) { estrelaEsc.hidden = true; }
        estrelaEsc.addEventListener('click', function () {
            if (achadas.indexOf(qual) < 0) { achadas.push(qual); gravar('tesouro', achadas.join(',')); }
            var r = estrelaEsc.getBoundingClientRect(); explosao(r.left + r.width / 2, r.top + r.height / 2, 34, 380);
            estrelaEsc.classList.add('achada'); setTimeout(function () { estrelaEsc.hidden = true; }, 700);
            if (pintarTesouro()) { recado('Uau! Você achou todas! Ganhou a varinha dourada! 🪄', 8000); A.falar('Uau! Você achou todas as estrelas escondidas!'); gravar('ponteiro', 'dourada'); usarPonteiro('dourada'); festa(); }
            else { A.som('vitoria'); recado('Você achou uma estrela escondida! Já são ' + achadas.length + '. Procure nas outras páginas!', 6000); A.falar('Você achou uma estrela escondida!'); }
        });
    }

    /* ---------- Um amigo passa correndo: toque nele! ---------- */
    var AMIGOS = [['ari', 'Ari', 'Rrrau! Você me achou!'], ['lele', 'Lelê', 'Béé! Que rapidinho!'], ['luna', 'Luna', 'Oba, você me pegou!'], ['pipo', 'Pipo', 'Piu piu! Oi, amigo!']];
    function visita() {
        setTimeout(visita, sorte(45000, 80000));
        if (!efeitos() || document.hidden || $('dialog[open]') || $('.amigo-visita') || $('[data-brincar]')) { return; }
        var a = AMIGOS[Math.floor(Math.random() * 4)], b = document.createElement('button'), im = document.createElement('img');
        b.type = 'button'; b.className = 'amigo-visita' + (Math.random() < 0.5 ? ' volta' : ''); b.setAttribute('aria-label', 'Dar oi para ' + a[1]);
        im.src = '/assets/img/turma/' + a[0] + '-acenando.webp'; im.alt = ''; b.appendChild(im);
        b.addEventListener('click', function () {
            var r = b.getBoundingClientRect(); explosao(r.left + r.width / 2, r.top + r.height / 2, 30, 380);
            A.som('certo'); A.falar(a[2]); recado(a[1] + ': ' + a[2], 3500); b.classList.add('pego'); setTimeout(function () { b.remove(); }, 600);
        });
        b.addEventListener('animationend', function (ev) { if (ev.target === b) { b.remove(); } });
        document.body.appendChild(b);
    }
    setTimeout(visita, 14000);

    /* ---------- Sorteio de video ---------- */
    $$('[data-sorteio]').forEach(function (botao) {
        botao.addEventListener('click', function () {
            var L = $$('.video:not(.video-short) button.video-capa').filter(function (v) { return !v.closest('[hidden]'); });
            if (!L.length) { window.location.href = '/videos'; return; }
            botao.disabled = true;
            var alvo = Math.floor(Math.random() * L.length), i = 0, voltas = A.calmo ? 1 : L.length * (L.length < 5 ? 3 : 1) + alvo + 1;
            L[0].closest('.grade-videos').scrollIntoView({ behavior: A.calmo ? 'auto' : 'smooth', block: 'center' });
            (function gira() {
                $$('.video.sorteado').forEach(function (v) { v.classList.remove('sorteado'); });
                var v = L[(A.calmo ? alvo : i) % L.length]; v.closest('.video').classList.add('sorteado'); A.som('clique'); i++;
                if (i < voltas) { setTimeout(gira, 90 + 260 * Math.pow(i / voltas, 3)); return; }
                v.scrollIntoView({ behavior: A.calmo ? 'auto' : 'smooth', block: 'center' }); A.som('vitoria');
                setTimeout(function () { var r = v.getBoundingClientRect(); explosao(r.left + r.width / 2, r.top + r.height / 2, 40, 420, true); }, 350);
                setTimeout(function () { v.closest('.video').classList.remove('sorteado'); botao.disabled = false; v.click(); }, 1300);
            })();
        });
    });

    /* ---------- Procurar videos ---------- */
    var busca = $('[data-busca]');
    if (busca) {
        var campo = $('[data-busca-texto]', busca), nada = $('[data-busca-nada]', busca), termo = '';
        var limpo = function (t) { return t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, ' ').trim(); };
        var filtrar = function () {
            var q = limpo(campo.value), fichas = termo ? termo.split('|') : null, n = 0;
            $$('.video[data-nome]').forEach(function (v) {
                var nome = v.getAttribute('data-nome');
                var ok = (!q || nome.indexOf(q) > -1) && (!fichas || fichas.some(function (f) { return nome.indexOf(f) > -1; }));
                v.hidden = !ok; n += ok ? 1 : 0;
            });
            nada.hidden = n > 0;
        };
        campo.addEventListener('input', filtrar);
        $$('[data-ficha]', busca).forEach(function (f) {
            f.addEventListener('click', function () {
                termo = f.getAttribute('data-ficha');
                $$('[data-ficha]', busca).forEach(function (o) { o.classList.toggle('ligada', o === f); o.setAttribute('aria-pressed', o === f ? 'true' : 'false'); });
                A.som('clique'); filtrar();
            });
        });
    }

    /* ---------- Historias ja assistidas e mapa ---------- */
    var vistos = (ler('vistos') || '').split(',').filter(Boolean);
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-numero]');
        if (!b || !(b.hasAttribute('data-video') || b.hasAttribute('data-ver'))) { return; }
        var n = b.getAttribute('data-numero');
        if (vistos.indexOf(n) < 0) { vistos.push(n); gravar('vistos', vistos.join(',')); }
        pintarMapa();
    });
    var mapa = $('[data-mapa]'), ficha = $('[data-mapa-ficha]');
    function pintarMapa() {
        if (!mapa) { return; }
        var P = $$('[data-parada]', mapa), prox = null;
        P.forEach(function (p) {
            var feito = vistos.indexOf(p.getAttribute('data-parada')) > -1 || parseInt(p.getAttribute('data-estrelas'), 10) > 0;
            p.classList.toggle('feita', feito);
            if (!feito && !prox) { prox = p; }
        });
        $('[data-mapa-conta]').textContent = P.filter(function (p) { return p.classList.contains('feita'); }).length;
        var eu = $('[data-mapa-eu]', mapa), alvo = prox || $('[data-mapa-final]', mapa);
        eu.style.left = alvo.style.left; eu.style.top = alvo.style.top; eu.hidden = false;
        return prox;
    }
    if (mapa) {
        var primeira = pintarMapa();
        $$('[data-parada]', mapa).forEach(function (p) {
            p.addEventListener('click', function () {
                var d = JSON.parse(p.getAttribute('data-info'));
                $('[data-f-img]', ficha).src = d.img; $('[data-f-nome]', ficha).textContent = d.nome; $('[data-f-musica]', ficha).textContent = 'Música: ' + d.musica; $('[data-f-biblia]', ficha).textContent = '📖 ' + d.biblia;
                var q = $('[data-f-quiz]', ficha), v = $('[data-f-video]', ficha), l = $('[data-f-link]', ficha);
                q.hidden = !d.quiz; q.href = d.quiz || '#';
                v.hidden = !d.video; l.hidden = !!d.video; l.href = d.busca;
                [v, l].forEach(function (b) { b.setAttribute('data-numero', d.n); });
                if (d.video) { v.setAttribute('data-video', d.video); v.setAttribute('data-titulo', d.titulo); } else { v.removeAttribute('data-video'); }
                A.som('clique'); A.falar(d.nome); ficha.showModal();
            });
        });
        ficha.addEventListener('click', function (ev) { if (ev.target === ficha || ev.target.closest('[data-f-fechar], [data-f-video], [data-f-link]')) { ficha.close(); } });
        $('[data-mapa-ir]').addEventListener('click', function () { $('[data-mapa-eu]', mapa).scrollIntoView({ behavior: A.calmo ? 'auto' : 'smooth', block: 'center' }); if (primeira) { A.som('certo'); } });
    }

    /* ---------- Colocar na tela do celular ---------- */
    var convite = null, instalar = $('[data-instalar]');
    window.addEventListener('beforeinstallprompt', function (ev) { ev.preventDefault(); convite = ev; instalar.hidden = false; });
    instalar.addEventListener('click', function () { if (convite) { convite.prompt(); convite = null; instalar.hidden = true; } });

    /* ---------- Recadinho: ouvir e mandar ---------- */
    $$('[data-falar]').forEach(function (b) { b.addEventListener('click', function () { A.falar(b.getAttribute('data-falar')); }); });
    $$('[data-compartilhar]').forEach(function (b) {
        b.addEventListener('click', function () {
            var t = b.getAttribute('data-compartilhar') + ' 💜 Alelupi: https://alelupi.com.br';
            if (navigator.share) { navigator.share({ text: t }).catch(function () { /* desistiu */ }); return; }
            if (navigator.clipboard) { navigator.clipboard.writeText(t).then(function () { recado('Copiado! Agora é só colar na mensagem.', 4000); }, function () { recado('Não deu para copiar. Tente de novo.', 4000); }); }
        });
    });

    /* ---------- Barra colorida, cartoes que aparecem e inclinam ---------- */
    var barra = $('[data-progresso]'), pedido = false;
    function rolar() {
        pedido = false;
        var max = document.documentElement.scrollHeight - window.innerHeight;
        barra.style.transform = 'scaleX(' + (max > 0 ? Math.min(1, window.scrollY / max) : 0) + ')';
    }
    window.addEventListener('scroll', function () { if (!pedido) { pedido = true; requestAnimationFrame(rolar); } }, { passive: true });
    rolar();

    if ('IntersectionObserver' in window && efeitos()) {
        var olho = new IntersectionObserver(function (L) { L.forEach(function (e) { if (e.isIntersecting) { e.target.classList.remove('espera'); olho.unobserve(e.target); } }); }, { rootMargin: '0px 0px -6% 0px' });
        $$('.video, .jogo, .cartao-dia, .cartao-amigo, .cartao-quiz, .jogar-chamada, .inscreva').forEach(function (el) {
            if (el.getBoundingClientRect().top > window.innerHeight) { el.classList.add('espera'); olho.observe(el); }
        });
    }
    if (mouse && !A.calmo) {
        $$('.video, a.jogo, .cartao-quiz').forEach(function (el) {
            el.classList.add('inclina');
            el.addEventListener('pointermove', function (ev) {
                if (!efeitos()) { return; }
                var r = el.getBoundingClientRect();
                el.style.setProperty('--ry', ((ev.clientX - r.left) / r.width - 0.5) * 16 + 'deg');
                el.style.setProperty('--rx', (0.5 - (ev.clientY - r.top) / r.height) * 14 + 'deg');
            });
            el.addEventListener('pointerleave', function () { el.style.removeProperty('--rx'); el.style.removeProperty('--ry'); });
        });
        /* O Alelupi grande acompanha o mouse */
        var heroi = $('.hero-turma');
        if (heroi) {
            document.addEventListener('pointermove', function (ev) {
                if (!efeitos() || window.scrollY > window.innerHeight) { return; }
                heroi.style.transform = 'translate(' + (ev.clientX / window.innerWidth - 0.5) * 26 + 'px,' + (ev.clientY / window.innerHeight - 0.5) * 18 + 'px) rotate(' + (ev.clientX / window.innerWidth - 0.5) * 5 + 'deg)';
            }, { passive: true });
        }
    }
    /* O numero da contagem sobe ate chegar */
    $$('[data-conta]').forEach(function (el) {
        var fim = parseInt(el.getAttribute('data-conta'), 10), i0 = null;
        if (!efeitos() || fim < 2) { return; }
        requestAnimationFrame(function sobe(t) { i0 = i0 || t; var k = Math.min(1, (t - i0) / 1200); el.textContent = Math.round(fim * (1 - Math.pow(1 - k, 3))); if (k < 1) { requestAnimationFrame(sobe); } });
    });

    /* ---------- Comeco ---------- */
    pintarChaves(); pintarTesouro();
    usarTema(ler('tema') || 'auto'); usarPonteiro(ler('ponteiro') || 'varinha');
    if (!ler('visto')) { setTimeout(function () { if (painel.hidden) { recado('Toque em mim! Tenho uma caixa mágica! ✨', 7000); gravar('visto', '1'); } }, 3500); }
})();
