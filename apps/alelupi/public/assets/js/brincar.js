/* Alelupi - brincadeiras abertas (/brincar): banda, bolo, ovelhas, vogais, estatua, repete e baloes. */
(function () {
    'use strict';

    var A = window.Alelupi, raiz = document.querySelector('[data-brincar]');
    if (!A || !raiz) { return; }
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var palco = $('[data-palco]', raiz), fim = $('[data-fim]', raiz), chave = raiz.getAttribute('data-brincar');
    var amigos = JSON.parse(raiz.getAttribute('data-amigos'));
    var CORES = ['#FF3B5C', '#FF8A00', '#FFD400', '#2ECC52', '#19BFBF', '#1FA8FF', '#A24BFF', '#FF5CC0'];

    function cria(tag, classe, texto) {
        var e = document.createElement(tag);
        if (tag === 'button') { e.type = 'button'; }
        if (classe) { e.className = classe; }
        if (texto !== undefined) { e.textContent = texto; }
        return e;
    }
    function por(pai) { for (var i = 1; i < arguments.length; i++) { pai.appendChild(arguments[i]); } return pai; }
    function sorte(a, b) { return a + Math.random() * (b - a); }
    function semMexer(e, nome) { e.setAttribute('aria-label', nome); return e; }

    /** Responde na hora do toque e tambem ao clique do teclado e do leitor de tela (sem contar duas vezes). */
    function aoApertar(b, faz) {
        var ultimo = -1e9;
        b.addEventListener('pointerdown', function (ev) { ev.preventDefault(); ultimo = Date.now(); faz(); });
        b.addEventListener('click', function () { if (Date.now() - ultimo > 700) { faz(); } });
    }

    /* ---------- Som dos instrumentos (feito na hora, sem arquivos) ---------- */
    function nota(freq, quando, dur, tipo, vol) {
        if (A.mudo()) { return; }
        try {
            var c = A.contexto(), t = c.currentTime + (quando || 0), g = c.createGain(), d = dur || 0.6;
            var P = { xilofone: [['sine', 1, 1], ['sine', 4, 0.25]], piano: [['triangle', 1, 1], ['sine', 2, 0.4], ['sine', 3, 0.15]], flauta: [['sine', 1, 1], ['triangle', 2, 0.12]], sanfona: [['sawtooth', 1, 0.35], ['square', 1.005, 0.2], ['sawtooth', 2, 0.12]] }[tipo || 'xilofone'];
            var longo = tipo === 'flauta' || tipo === 'sanfona';
            g.gain.setValueAtTime(0.0001, t);
            g.gain.exponentialRampToValueAtTime((vol || 0.25), t + (longo ? 0.05 : 0.008));
            if (longo) { g.gain.setValueAtTime((vol || 0.25) * 0.85, t + d * 0.7); }
            g.gain.exponentialRampToValueAtTime(0.0001, t + d);
            P.forEach(function (p) { var o = c.createOscillator(), h = c.createGain(); o.type = p[0]; o.frequency.value = freq * p[1]; h.gain.value = p[2]; o.connect(h); h.connect(g); o.start(t); o.stop(t + d + 0.05); });
            g.connect(c.destination);
        } catch (e) { /* sem som, tudo bem */ }
    }
    var ruido = null;
    function bate(qual, quando, vol) {
        if (A.mudo()) { return; }
        try {
            var c = A.contexto(), t = c.currentTime + (quando || 0), g = c.createGain(), v = vol || 0.5;
            if (qual === 'bumbo') {
                var o = c.createOscillator(); o.frequency.setValueAtTime(150, t); o.frequency.exponentialRampToValueAtTime(45, t + 0.18);
                g.gain.setValueAtTime(v, t); g.gain.exponentialRampToValueAtTime(0.001, t + 0.28); o.connect(g); g.connect(c.destination); o.start(t); o.stop(t + 0.3); return;
            }
            if (!ruido) { ruido = c.createBuffer(1, c.sampleRate, c.sampleRate); var d = ruido.getChannelData(0); for (var i = 0; i < d.length; i++) { d[i] = Math.random() * 2 - 1; } }
            var s = c.createBufferSource(), f = c.createBiquadFilter(), dur = { caixa: 0.16, prato: 0.7, palma: 0.12, chocalho: 0.07 }[qual] || 0.1;
            s.buffer = ruido; f.type = qual === 'prato' || qual === 'chocalho' ? 'highpass' : 'bandpass'; f.frequency.value = { caixa: 1800, prato: 6500, palma: 1200, chocalho: 7500 }[qual];
            g.gain.setValueAtTime(v * 0.7, t); g.gain.exponentialRampToValueAtTime(0.001, t + dur);
            s.connect(f); f.connect(g); g.connect(c.destination); s.start(t, Math.random() * 0.2, dur + 0.05);
        } catch (e) { /* sem som */ }
    }

    var recomecar = null;
    function terminar(est, titulo, texto) {
        palco.hidden = true; fim.hidden = false;
        $('[data-fim-titulo]', fim).textContent = titulo; $('[data-fim-texto]', fim).textContent = texto;
        $('[data-fim-estrelas]', fim).innerHTML = A.estrelasHtml(est);
        A.som('vitoria'); A.falar([titulo.replace(/, .*!$/, '!'), texto]); A.confete($('[data-confete]', fim));
        A.guardar('brincar', chave, est);
        fim.scrollIntoView({ behavior: A.calmo ? 'auto' : 'smooth', block: 'center' });
    }
    $('[data-denovo]', fim).addEventListener('click', function () { fim.hidden = true; palco.hidden = false; palco.innerHTML = ''; recomecar(); });
    function inicio(texto, emoji, aoTocar) {
        var c = cria('div', 'br-inicio'), b = cria('button', 'botao botao-grande botao-verde', texto);
        por(c, cria('p', 'br-emoji', emoji), b); palco.appendChild(c); b.addEventListener('click', function () { palco.innerHTML = ''; aoTocar(); });
    }
    function recado(p, t) { p.textContent = t; }

    var JOGOS = {};

    /* ---------- 1. Banda ---------- */
    JOGOS.banda = function () {
        var FREQ = [261.63, 293.66, 329.63, 349.23, 392, 440, 493.88, 523.25], NOMES = ['Dó', 'Ré', 'Mi', 'Fá', 'Sol', 'Lá', 'Si', 'Dó'];
        var MUSICAS = {
            '⭐ Brilha, estrelinha': '1155665 4433221 5544332 5544332 1155665 4433221',
            '🐑 A ovelhinha': '3212333 222 355 3212333 322321',
            '☀️ Canção da alegria': '334554321123322 334554321123211',
            '🎵 Dó, ré, mi, fá': '123444 121222 154333 123444'
        };
        var instr = 'xilofone', guia = null, pos = 0, erros = 0, gravando = null, gravado = [], teclas = [];
        var escolha = cria('div', 'banda-escolha'); escolha.setAttribute('role', 'group'); escolha.setAttribute('aria-label', 'Instrumento');
        [['xilofone', '🎶 Xilofone'], ['piano', '🎹 Piano'], ['flauta', '🪈 Flauta'], ['sanfona', '🪗 Sanfona']].forEach(function (x, i) {
            var b = cria('button', 'ficha' + (i ? '' : ' ligada'), x[1]);
            b.addEventListener('click', function () { instr = x[0]; [].forEach.call(escolha.children, function (o) { o.classList.toggle('ligada', o === b); }); nota(FREQ[0], 0, 0.6, instr); nota(FREQ[4], 0.15, 0.6, instr); });
            escolha.appendChild(b);
        });
        var recadoP = cria('p', 'br-recado', 'Toque à vontade! No computador, use as teclas de 1 a 8.'); recadoP.setAttribute('role', 'status');
        var mesa = cria('div', 'banda-teclas');
        FREQ.forEach(function (f, i) {
            var b = semMexer(cria('button', 'tecla'), 'Nota ' + NOMES[i] + (i === 7 ? ' agudo' : ''));
            b.style.setProperty('--c', CORES[i]); b.style.setProperty('--h', (100 - i * 6) + '%');
            por(b, cria('b', '', String(i + 1)), cria('span', '', NOMES[i]));
            aoApertar(b, function () { toca(i); });
            mesa.appendChild(b); teclas.push(b);
        });
        var bat = cria('div', 'banda-bateria');
        [['bumbo', '🥁', 'Bumbo'], ['caixa', '🪘', 'Caixa'], ['prato', '🥏', 'Prato'], ['palma', '👏', 'Palma'], ['chocalho', '🪇', 'Chocalho']].forEach(function (x) {
            var b = cria('button', 'bateria'); por(b, cria('span', '', x[1]), cria('b', '', x[2]));
            var t = function () { bate(x[0]); pula(b); grava('b', x[0]); };
            aoApertar(b, t);
            bat.appendChild(b);
        });
        function pula(b) { b.classList.remove('tocou'); void b.offsetWidth; b.classList.add('tocou'); }
        function grava(t, v) { if (gravando !== null && gravado.length < 400) { gravado.push([Date.now() - gravando, t, v, instr]); } }
        function brilha() { teclas.forEach(function (b, i) { b.classList.toggle('luz', !!guia && guia[pos] === i); }); }
        function toca(i) {
            nota(FREQ[i], 0, instr === 'flauta' || instr === 'sanfona' ? 0.5 : 0.9, instr); pula(teclas[i]); grava('n', i);
            if (!guia) { return; }
            if (guia[pos] === i) {
                pos++; recado(recadoP, 'Faltam ' + (guia.length - pos) + ' notas!');
                if (pos >= guia.length) { guia = null; brilha(); setTimeout(function () { terminar(erros <= 2 ? 3 : (erros <= 8 ? 2 : 1), 'Que músico!', 'Você tocou a música inteira!'); }, 700); return; }
            } else { erros++; }
            brilha();
        }
        var lista = cria('div', 'botoes centro');
        Object.keys(MUSICAS).forEach(function (nome) {
            var b = cria('button', 'botao botao-roxo', nome);
            b.addEventListener('click', function () { guia = MUSICAS[nome].replace(/ /g, '').split('').map(function (n) { return parseInt(n, 10) - 1; }); pos = 0; erros = 0; recado(recadoP, 'Siga a tecla que brilha!'); A.falar('Siga a tecla que brilha!'); brilha(); mesa.scrollIntoView({ behavior: A.calmo ? 'auto' : 'smooth', block: 'center' }); });
            lista.appendChild(b);
        });
        var bg = cria('button', 'botao botao-vermelho', '⏺ Gravar'), bo = cria('button', 'botao botao-azul', '▶ Ouvir'); bo.disabled = true;
        bg.addEventListener('click', function () {
            if (gravando === null) { gravando = Date.now(); gravado = []; bg.textContent = '⏹ Parar'; bo.disabled = true; recado(recadoP, 'Gravando... toque alguma coisa!'); }
            else { gravando = null; bg.textContent = '⏺ Gravar'; bo.disabled = !gravado.length; recado(recadoP, gravado.length ? 'Pronto! Toque em Ouvir.' : 'Você não tocou nada ainda!'); }
        });
        bo.addEventListener('click', function () {
            if (!gravado.length) { return; }
            var t0 = gravado[0][0]; bo.disabled = true;
            gravado.forEach(function (g) { setTimeout(function () { if (g[1] === 'n') { nota(FREQ[g[2]], 0, 0.8, g[3]); if (teclas[g[2]].isConnected) { pula(teclas[g[2]]); } } else { bate(g[2]); } }, g[0] - t0); });
            setTimeout(function () { bo.disabled = false; }, gravado[gravado.length - 1][0] - t0 + 400);
        });
        por(palco, escolha, mesa, bat, recadoP, por(cria('div', 'botoes centro'), bg, bo), cria('h2', 'sub-secao centro', 'Tocar uma música'), lista);
        document.onkeydown = function (ev) { var n = parseInt(ev.key, 10); if (!ev.repeat && n >= 1 && n <= 8 && !palco.hidden) { toca(n - 1); } };
    };

    /* ---------- 2. Bolo ---------- */
    JOGOS.bolo = function () {
        var nome = '', anos = 0;
        var c1 = cria('div', 'br-caixa'), rot = cria('label', 'br-rotulo', 'Quem faz aniversário?'), campo = cria('input', 'br-campo');
        campo.maxLength = 20; campo.id = 'bolo-nome'; campo.autocomplete = 'off'; campo.placeholder = 'Nome ou apelido'; rot.htmlFor = 'bolo-nome';
        var nums = cria('div', 'bolo-numeros');
        for (var i = 1; i <= 12; i++) { (function (n) { var b = cria('button', 'bolo-num', String(n)); b.style.setProperty('--c', CORES[n % 8]); semMexer(b, n + (n === 1 ? ' ano' : ' anos')); b.addEventListener('click', function () { anos = n; nome = campo.value.trim(); montar(); }); nums.appendChild(b); })(i); }
        por(palco, por(c1, rot, campo, cria('p', 'br-rotulo', 'Quantos anos?'), nums));

        function montar() {
            palco.innerHTML = '';
            var cena = cria('div', 'bolo-cena'), bolo = cria('div', 'bolo'), velas = cria('div', 'bolo-velas'), acesas = anos;
            var dica = cria('p', 'br-recado', 'Toque nas velinhas para assoprar!'); dica.setAttribute('role', 'status');
            var V = [];
            for (var i = 0; i < anos; i++) {
                (function (k) {
                    var v = semMexer(cria('button', 'vela'), 'Velinha ' + (k + 1)); v.style.setProperty('--c', CORES[k % 8]); por(v, cria('i', 'chama'));
                    v.addEventListener('click', function () { apaga(v); }); velas.appendChild(v); V.push(v);
                })(i);
            }
            var a1 = cria('div', 'andar a1'), a2 = cria('div', 'andar a2'), a3 = cria('div', 'andar a3');
            a2.textContent = anos; a3.textContent = nome || 'Parabéns!';
            por(bolo, velas, a1, a2, a3); por(cena, cria('div', 'bolo-escuro'), bolo);
            var sopro = cria('button', 'botao botao-grande botao-azul', '💨 Assoprar tudo!');
            sopro.addEventListener('click', function () { sopro.disabled = true; bate('prato', 0, 0.25); V.forEach(function (v, k) { setTimeout(function () { apaga(v); }, 120 + k * 110); }); });
            por(palco, cena, dica, por(cria('div', 'botoes centro'), sopro));
            A.falar('Encha a bochecha! Três, dois, um, pode assoprar!');
            function apaga(v) {
                if (v.classList.contains('apagada')) { return; }
                v.classList.add('apagada'); v.disabled = true; acesas--; nota(520 + acesas * 40, 0, 0.25, 'flauta', 0.15);
                if (acesas > 0) { recado(dica, acesas === 1 ? 'Falta uma!' : 'Faltam ' + acesas + '!'); return; }
                sopro.disabled = true; recado(dica, 'Viva!'); cena.classList.add('viva');
                [[392, 0, .3], [392, .32, .18], [440, .5, .45], [392, 1, .45], [523.25, 1.5, .45], [493.88, 2, .85], [392, 3, .3], [392, 3.32, .18], [440, 3.5, .45], [392, 4, .45], [587.33, 4.5, .45], [523.25, 5, .95]].forEach(function (n) { nota(n[0], n[1] + 0.2, n[2] + 0.15, 'xilofone'); });
                setTimeout(function () { terminar(3, 'Parabéns' + (nome ? ', ' + nome : '') + '!', 'Obrigado, Deus, por ' + (anos === 1 ? 'um ano' : anos + ' anos') + ' de vida!'); }, 6300);
            }
        }
    };

    /* ---------- 3. Ovelhas ---------- */
    JOGOS.ovelhas = function () {
        inicio('Procurar!', '🐑', function () {
            var campo = cria('div', 'campo-ovelhas'), dica = cria('p', 'br-recado', 'Conte: toque em cada ovelha!'), n = 0, erros = 0;
            dica.setAttribute('role', 'status');
            var NUM = ['uma', 'duas', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove', 'dez'];
            var lugares = A.embaralhar([[6, 34], [22, 50], [40, 32], [57, 48], [76, 34], [10, 72], [30, 80], [49, 70], [70, 74], [87, 58]]).slice(0, 9);
            var moitas = [[4, 88], [20, 20], [52, 90], [88, 84], [92, 22]], certa = Math.floor(Math.random() * 5);
            function conta(b) {
                n++; b.classList.add('achada'); b.disabled = true; por(b, cria('b', 'ovelha-num', String(n)));
                nota(330 + n * 40, 0, 0.35, 'xilofone'); A.falar(NUM[n - 1]);
                if (n === 9) { recado(dica, 'Nove! Faltou a dez! Procure nas moitas!'); setTimeout(function () { A.falar('Nove! Faltou a dez! Cadê ela? Procure nas moitas!'); }, 700); campo.classList.add('ultima'); }
                else if (n < 9) { recado(dica, 'Já achou ' + n + '!'); }
                else { recado(dica, 'Dez! Achou a ovelhinha perdida!'); setTimeout(function () { terminar(erros <= 1 ? 3 : (erros <= 3 ? 2 : 1), 'Achou!', 'As dez ovelhas estão juntas. O pastor ficou muito feliz! (Lucas 15)'); }, 1500); }
            }
            moitas.forEach(function (p, i) {
                var m = semMexer(cria('button', 'moita', '🌳'), 'Moita'); m.style.left = p[0] + '%'; m.style.top = p[1] + '%';
                if (i === certa) { m.classList.add('mexe'); }
                m.addEventListener('click', function () {
                    if (n < 9) { recado(dica, 'Primeiro ache as outras 9!'); return; }
                    if (i !== certa) { erros++; m.classList.add('vazia'); m.disabled = true; A.som('errado'); recado(dica, 'Aqui não... procure em outra!'); return; }
                    m.classList.add('vazia'); m.disabled = true;
                    var o = cria('span', 'ovelha surpresa', '🐑'); o.style.left = p[0] + '%'; o.style.top = p[1] + '%'; campo.appendChild(o); conta(o);
                });
                campo.appendChild(m);
            });
            lugares.forEach(function (p, i) {
                var o = semMexer(cria('button', 'ovelha', '🐑'), 'Ovelha'); o.style.left = p[0] + '%'; o.style.top = p[1] + '%'; o.style.animationDelay = (-i * 0.37) + 's';
                o.addEventListener('click', function () { conta(o); }); campo.appendChild(o);
            });
            por(palco, dica, campo); A.falar('Vamos contar as ovelhas!');
        });
    };

    /* ---------- 4. Vogais ---------- */
    JOGOS.vogais = function () {
        var P = A.embaralhar([['ABELHA', '🐝'], ['AVIÃO', '✈️'], ['ABACAXI', '🍍'], ['ELEFANTE', '🐘'], ['ESTRELA', '⭐'], ['ESCOVA', '🪥'], ['IGREJA', '⛪'], ['ILHA', '🏝️'], ['OVELHA', '🐑'], ['OVO', '🥚'], ['OLHO', '👁️'], ['UVA', '🍇'], ['URSO', '🐻'], ['UNICÓRNIO', '🦄']]).slice(0, 7);
        inicio('Investigar!', '🕵️', function () {
            var i = 0, certos = 0, painel = cria('div', 'br-caixa vogais'), emoji = cria('p', 'vogal-emoji'), palavra = cria('p', 'vogal-palavra'), dica = cria('p', 'br-recado'), teclas = cria('div', 'vogal-teclas'), errou = false, trava = false;
            dica.setAttribute('role', 'status');
            ['A', 'E', 'I', 'O', 'U'].forEach(function (v, k) {
                var b = cria('button', 'vogal', v); b.style.setProperty('--c', CORES[[0, 5, 3, 1, 6][k]]);
                b.addEventListener('click', function () {
                    if (trava) { return; }
                    if (P[i][0].charAt(0) === v) {
                        trava = true; if (!errou) { certos++; } A.som('certo'); escreve(v); palavra.classList.add('certa'); A.falar(v + ' de ' + P[i][0].toLowerCase() + '!');
                        setTimeout(function () { i++; trava = false; if (i >= P.length) { terminar(certos >= 6 ? 3 : (certos >= 4 ? 2 : 1), 'Caso resolvido!', 'Você acertou ' + certos + ' de ' + P.length + ' de primeira.'); } else { nova(); } }, 1700);
                    } else { errou = true; A.som('errado'); b.classList.add('errada'); setTimeout(function () { b.classList.remove('errada'); }, 500); recado(dica, 'Não é ' + v + '. Fale a palavra bem devagar!'); A.falar(P[i][0].toLowerCase()); }
                });
                teclas.appendChild(b);
            });
            function escreve(v) { palavra.innerHTML = ''; por(palavra, cria('b', v ? 'cheia' : '', v || '?'), cria('span', '', P[i][0].slice(1))); }
            function nova() { errou = false; emoji.textContent = P[i][1]; palavra.classList.remove('certa'); escreve(''); recado(dica, 'Pista ' + (i + 1) + ' de ' + P.length); emoji.style.animation = 'none'; void emoji.offsetWidth; emoji.style.animation = ''; A.falar([P[i][0].toLowerCase(), 'Que letra é?']); }
            var ouvir = semMexer(cria('button', 'ouvir', '🔊'), 'Ouvir a palavra'); ouvir.addEventListener('click', function () { A.falar(P[i][0].toLowerCase()); });
            por(palco, por(painel, dica, emoji, por(cria('div', 'vogal-linha'), palavra, ouvir), teclas)); nova();
        });
    };

    /* ---------- 5. Estatua ---------- */
    JOGOS.estatua = function () {
        inicio('Dançar!', '🕺', function () {
            var cena = cria('div', 'estatua-cena'), dica = cria('p', 'br-recado', 'Toque para dançar!'), rodada = 0, vidas = 3, musica = false, encerrado = false, laco = null, passos = 0, barra = cria('div', 'barra-estrelas'), cheio = cria('span'); por(barra, cheio); cheio.style.width = '0%';
            var fila = cria('div', 'estatua-fila'), B = [], coracoes = cria('p', 'estatua-vidas', '❤️❤️❤️'); dica.setAttribute('role', 'status');
            amigos.slice(1).forEach(function (a) { var im = cria('img'); im.src = a.alegre; im.alt = ''; fila.appendChild(im); B.push([im, a]); });
            var botao = cria('button', 'botao botao-grande botao-rosa estatua-botao', '💃 Dançar!');
            por(palco, dica, por(cena, coracoes, fila), barra, por(cria('div', 'botoes centro'), botao));
            var MEL = [0, 4, 7, 4, 9, 7, 4, 2], passo = 0;
            function toca() {
                if (!musica || encerrado) { return; }
                nota(261.63 * Math.pow(2, (MEL[passo % 8] + (rodada % 3) * 2) / 12), 0, 0.3, 'xilofone', 0.2);
                if (passo % 2 === 0) { bate('bumbo', 0, 0.4); } else { bate('palma', 0, 0.3); }
                bate('chocalho', 0.12, 0.15); passo++; laco = setTimeout(toca, 240 - rodada * 12);
            }
            function comeca() {
                if (encerrado) { return; }
                musica = true; cena.classList.add('dancando'); cena.classList.remove('parada'); recado(dica, 'Música! Toque para dançar!'); toca();
                setTimeout(para, sorte(3200, 6000));
            }
            function para() {
                if (encerrado) { return; }
                musica = false; clearTimeout(laco); cena.classList.remove('dancando'); cena.classList.add('parada'); recado(dica, 'ESTÁTUA! Não mexa!'); nota(196, 0, 0.5, 'sanfona', 0.2); A.falar('Estátua!');
                setTimeout(function () {
                    if (encerrado) { return; }
                    rodada++;
                    if (rodada >= 5) { acaba('Estátua campeã!', 'Você dançou ' + passos + ' passos e parou na hora certa!'); } else { comeca(); }
                }, 2800);
            }
            function acaba(t, x) { encerrado = true; musica = false; clearTimeout(laco); document.onkeydown = null; terminar(vidas === 3 ? 3 : (vidas > 0 ? 2 : 1), t, x); }
            function danca() {
                if (encerrado) { return; }
                if (musica) { passos++; cheio.style.width = Math.min(100, passos * 2) + '%'; var p = B[passos % B.length]; p[0].src = passos % 2 ? p[1].acenando : p[1].alegre; botao.classList.remove('tocou'); void botao.offsetWidth; botao.classList.add('tocou'); return; }
                vidas--; coracoes.textContent = '❤️'.repeat(Math.max(0, vidas)) + '🤍'.repeat(3 - Math.max(0, vidas)); A.som('errado'); recado(dica, 'Ops, você mexeu!');
                if (vidas <= 0) { acaba('Quase!', 'A estátua mexeu! Espere a música voltar para dançar.'); }
            }
            aoApertar(botao, danca);
            comeca();
        });
    };

    /* ---------- 6. Repete comigo ---------- */
    JOGOS.repete = function () {
        inicio('Começar!', '🎶', function () {
            var F = [261.63, 329.63, 392, 523.25], seq = [], pos = 0, vez = false, grade = cria('div', 'repete-grade'), dica = cria('p', 'br-recado', 'Olhe e escute...'), B = []; dica.setAttribute('role', 'status');
            amigos.slice(1).forEach(function (a, i) {
                var b = semMexer(cria('button', 'repete-amigo'), a.nome), im = cria('img'); im.src = a.alegre; im.alt = ''; b.style.setProperty('--c', CORES[[0, 1, 3, 5][i]]); por(b, im, cria('b', '', a.nome));
                b.addEventListener('click', function () { if (vez) { canta(i); joga(i); } }); grade.appendChild(b); B.push(b);
            });
            function canta(i) { nota(F[i], 0, 0.5, 'xilofone', 0.3); B[i].classList.remove('canta'); void B[i].offsetWidth; B[i].classList.add('canta'); }
            function mostra() { vez = false; grade.classList.add('ouvindo'); recado(dica, 'Olhe e escute... (' + seq.length + ')'); seq.forEach(function (n, k) { setTimeout(function () { canta(n); }, 600 + k * Math.max(380, 640 - seq.length * 28)); }); setTimeout(function () { vez = true; pos = 0; grade.classList.remove('ouvindo'); recado(dica, 'Agora é você!'); }, 700 + seq.length * Math.max(380, 640 - seq.length * 28)); }
            function mais() { seq.push(Math.floor(Math.random() * 4)); mostra(); }
            function joga(i) {
                if (seq[pos] !== i) { vez = false; A.som('errado'); var n = seq.length - 1; setTimeout(function () { terminar(n >= 7 ? 3 : (n >= 4 ? 2 : (n >= 1 ? 1 : 0)), n >= 4 ? 'Que memória!' : 'Boa tentativa!', 'Você repetiu ' + n + (n === 1 ? ' som.' : ' sons seguidos.')); }, 700); return; }
                pos++;
                if (pos === seq.length) { vez = false; if (seq.length >= 10) { setTimeout(function () { terminar(3, 'Incrível!', 'Você repetiu 10 sons seguidos!'); }, 700); return; } recado(dica, 'Isso!'); setTimeout(mais, 900); }
            }
            por(palco, dica, grade); mais();
        });
    };

    /* ---------- 7. Baloes ---------- */
    JOGOS.baloes = function () {
        var C = [['vermelhos', '#FF3B5C'], ['amarelos', '#FFD400'], ['verdes', '#2ECC52'], ['azuis', '#1FA8FF'], ['roxos', '#A24BFF']];
        inicio('Estourar!', '🎈', function () {
            var ceu = cria('div', 'baloes-ceu'), dica = cria('p', 'br-recado'), alvo = -1, certos = 0, erros = 0, META = 15, ativo = true, timer = null; dica.setAttribute('role', 'status');
            por(palco, dica, ceu);
            function troca() { var n; do { n = Math.floor(Math.random() * 5); } while (n === alvo); alvo = n; escreve(); A.falar('Estoure os balões ' + C[alvo][0] + '!'); }
            function escreve() { dica.innerHTML = ''; var b = cria('b', '', C[alvo][0].toUpperCase()); b.style.setProperty('--c', C[alvo][1]); b.className = 'cor-alvo'; por(dica, document.createTextNode('Estoure os '), b, document.createTextNode(' · ' + certos + ' de ' + META)); }
            function solta() {
                if (!ativo || !ceu.isConnected) { return; }
                var k = Math.random() < 0.45 ? alvo : Math.floor(Math.random() * 5), b = semMexer(cria('button', 'balao'), 'Balão ' + C[k][0].replace(/is$/, 'l').replace(/s$/, ''));
                b.style.setProperty('--c', C[k][1]); b.style.left = sorte(2, 84) + '%'; b.style.animationDuration = sorte(5.5, 8) + 's';
                aoApertar(b, function () {
                    if (!ativo || b.classList.contains('pum')) { return; }
                    if (k === alvo) { certos++; bate('caixa', 0, 0.5); nota(440 + certos * 30, 0, 0.2, 'xilofone', 0.2); b.classList.add('pum'); setTimeout(function () { b.remove(); }, 260); }
                    else { erros++; A.som('errado'); b.classList.add('nao'); setTimeout(function () { b.classList.remove('nao'); }, 400); }
                    if (certos >= META) { ativo = false; clearTimeout(timer); setTimeout(function () { terminar(erros <= 2 ? 3 : (erros <= 6 ? 2 : 1), 'Pum! Pum! Pum!', 'Você estourou ' + META + ' balões das cores certas!'); }, 500); return; }
                    if (k === alvo && certos % 5 === 0) { troca(); } else { escreve(); }
                });
                b.addEventListener('animationend', function (ev) { if (ev.target === b && ev.animationName === 'sobe-balao') { b.remove(); } });
                ceu.appendChild(b); timer = setTimeout(solta, sorte(420, 800));
            }
            troca(); solta();
        });
    };

    /* ---------- Brincadeiras maiores (oficina.js) ---------- */
    var EX = window.AlelupiExtras || {}, kit = { A: A, palco: palco, amigos: amigos, cria: cria, por: por, semMexer: semMexer, nota: nota, bate: bate, terminar: terminar, dezembro: new Date().getMonth() === 11 && new Date().getDate() <= 26 };
    Object.keys(EX).forEach(function (k) { JOGOS[k] = function () { EX[k](kit); }; });

    recomecar = JOGOS[chave];
    if (recomecar) { recomecar(); }
})();
