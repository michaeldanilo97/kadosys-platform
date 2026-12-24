/* Alelupi - meu amiguinho: escolher, vestir, dar comida, dar banho, por para dormir e brincar. */
(function () {
    'use strict';

    var A = window.Alelupi, Arte = window.AmiguinhoArte, raiz = document.querySelector('[data-ami]');
    if (!A || !Arte || !raiz) { return; }
    var D = JSON.parse(raiz.getAttribute('data-ami')), pet = D.pet, estrelas = D.estrelas;

    /* Falas gravadas (assets/voz). O nome do amiguinho aparece so no balao. */
    var F = {
        oi: 'Oi! Que saudade de você!', novo: 'Oba! Agora eu sou o seu amiguinho!', escolha: 'Escolha o seu amiguinho!',
        fome: 'Minha barriguinha está roncando!', sujo: 'Preciso de um banho!', sono: 'Que soninho...', triste: 'Vamos brincar?', bem: 'Estou tão feliz com você!',
        graca: 'Obrigado, Deus, pela comidinha!', gostoso: 'Hum, que delícia!', favorito: 'Essa é a minha comida preferida!', cheio: 'Estou cheinho! Obrigado!', agua: 'Que água fresquinha!',
        esponja: 'Agora esfregue bem a espuma!', chuveiro: 'Agora tire a espuma com o chuveiro!', limpo: 'Eba! Estou limpinho e cheiroso!', jalimpo: 'Já estou limpinho!', dentes: 'Meus dentinhos estão brilhando!',
        boanoite: 'Boa noite! Deus cuida de mim e de você.', bomdia: 'Bom dia! Dormi tão bem!', semsono: 'Não estou com sono agora!',
        bola: 'Joga a bola para mim!', peguei: 'Peguei!', danca: 'Vamos dançar!', cocegas: 'Hihihi! Faz cócegas!', carinho: 'Eu gosto muito de você!',
        roupa: 'Que roupa linda!', trancada: 'Ganhe mais estrelas para abrir essa roupa!', trancadaNivel: 'Cuide mais de mim para abrir essa roupa!', nivel: 'Oba! Eu cresci!', foto: 'Diga xis!'
    };

    function cria(tag, classe, texto) { var e = document.createElement(tag); if (tag === 'button') { e.type = 'button'; } if (classe) { e.className = classe; } if (texto !== undefined) { e.textContent = texto; } return e; }
    function por(pai) { for (var i = 1; i < arguments.length; i++) { pai.appendChild(arguments[i]); } return pai; }
    function sorte(a, b) { return a + Math.random() * (b - a); }
    function lim(v) { return Math.max(15, Math.min(100, Math.round(v))); }

    /* ---------- Som ---------- */
    function nota(freq, quando, dur, vol, tipo) {
        if (A.mudo()) { return null; }
        try {
            var c = A.contexto(), t = c.currentTime + (quando || 0), o = c.createOscillator(), o2 = c.createOscillator(), g = c.createGain(), g2 = c.createGain();
            o.type = tipo || 'sine'; o2.type = 'sine'; o.frequency.value = freq; o2.frequency.value = freq * 4; g2.gain.value = 0.18;
            g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(vol || 0.2, t + 0.01); g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
            o.connect(g); o2.connect(g2); g2.connect(g); g.connect(c.destination); o.start(t); o2.start(t); o.stop(t + dur + 0.05); o2.stop(t + dur + 0.05);
            return g;
        } catch (e) { return null; }
    }
    function chiado(dur, freq, vol) {
        if (A.mudo()) { return; }
        try {
            var c = A.contexto(), b = c.createBuffer(1, Math.round(c.sampleRate * dur), c.sampleRate), d = b.getChannelData(0), s = c.createBufferSource(), f = c.createBiquadFilter(), g = c.createGain();
            for (var i = 0; i < d.length; i++) { d[i] = (Math.random() * 2 - 1) * (1 - i / d.length); }
            s.buffer = b; f.type = 'bandpass'; f.frequency.value = freq; g.gain.value = vol || 0.2; s.connect(f); f.connect(g); g.connect(c.destination); s.start();
        } catch (e) { /* sem som */ }
    }

    /* ---------- Guardar ---------- */
    var espera = null, enviando = false, denovo = false;
    function corpo() { return new URLSearchParams({ dados: JSON.stringify(pet), _csrf: document.getElementById('csrf').value }); }
    function guardar(ja) { clearTimeout(espera); espera = setTimeout(envia, ja ? 0 : 1200); }
    function envia() {
        espera = null;
        if (enviando) { denovo = true; return Promise.resolve(); }
        enviando = true;
        return fetch('/cantinho/amiguinho', { method: 'POST', body: corpo(), credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); }).catch(function () { return null; })
            .then(function (r) { enviando = false; if (denovo) { denovo = false; guardar(true); } return r; });
    }
    window.addEventListener('pagehide', function () { if (espera && pet && pet.nome) { clearTimeout(espera); espera = null; navigator.sendBeacon('/cantinho/amiguinho', corpo()); } });

    function botaoPet(classe, p, rotulo, o) { var b = cria('button', classe); b.innerHTML = Arte.desenhar(p, o); por(b, cria('small', '', rotulo)); return b; }
    function bolinhas(classe, atual, aoEscolher) {
        var c = cria('div', classe);
        D.cores.forEach(function (nome, i) { var b = cria('button', 'ami-cor'); b.style.setProperty('--c', Arte.CORES[i][0]); b.setAttribute('aria-label', 'Cor ' + nome); b.setAttribute('aria-pressed', i === atual ? 'true' : 'false'); b.addEventListener('click', function () { [].forEach.call(c.children, function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); A.som('clique'); aoEscolher(i); }); c.appendChild(b); });
        return c;
    }

    /* ================= Escolher o bichinho ================= */
    function escolher() {
        raiz.innerHTML = '';
        var p = pet ? JSON.parse(JSON.stringify(pet)) : { especie: 'cachorro', cor: 0, roupa: {}, nome: '', comida: 60, banho: 60, sono: 80, alegria: 70, carinho: 0 };
        var vit = cria('div', 'ami-caixa ami-vitrine'), lado = cria('div', 'ami-caixa'), esp = cria('div', 'ami-especies'), erro = cria('p', 'ami-erro'); erro.setAttribute('role', 'alert');
        function mostra() { vit.innerHTML = Arte.desenhar(p, { olho: 'feliz', boca: 'rindo' }); }
        function lista() {
            esp.innerHTML = '';
            Object.keys(D.especies).forEach(function (k) { var b = botaoPet('ami-op', { especie: k, cor: p.cor }, D.especies[k]); b.setAttribute('aria-pressed', k === p.especie ? 'true' : 'false'); b.addEventListener('click', function () { p.especie = k; A.som('clique'); A.falar(D.especies[k] + '!'); mostra(); [].forEach.call(esp.children, function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); }); esp.appendChild(b); });
        }
        var rot = cria('label', '', ''), campo = cria('input', 'br-campo'); rot.htmlFor = campo.id = 'ami-nome'; por(rot, cria('h2', '', 'Que nome ele vai ter?')); campo.maxLength = 14; campo.autocomplete = 'off'; campo.placeholder = 'Nome do amiguinho'; campo.value = p.nome;
        var ok = cria('button', 'botao botao-grande botao-verde botao-largo', pet ? 'Pronto!' : '💜 Quero este!');
        ok.addEventListener('click', function () {
            p.nome = campo.value.replace(/\s+/g, ' ').trim();
            if (p.nome.length < 2) { erro.textContent = 'Dê um nome com 2 letras ou mais.'; campo.focus(); return; }
            ok.disabled = true; var antes = pet; pet = p;
            envia().then(function (r) {
                ok.disabled = false;
                if (!r || !r.ok) { pet = antes; erro.textContent = r && r.erro ? r.erro : 'Não deu para guardar. Veja a internet e tente de novo.'; return; }
                pet.nivel = r.nivel; A.som('vitoria'); cuidar(!antes); if (!antes) { diz(F.novo, 'Oi! Eu sou ' + pet.nome + '! Agora eu sou o seu amiguinho!'); }
            });
        });
        por(lado, cria('h2', '', 'Escolha o bichinho'), esp, cria('h2', '', 'Escolha a cor'), bolinhas('ami-cores', p.cor, function (i) { p.cor = i; mostra(); lista(); }), rot, campo, ok, erro);
        if (pet) { var volta = cria('button', 'botao botao-branco', 'Voltar sem mudar'); volta.style.marginTop = '.8rem'; volta.addEventListener('click', function () { cuidar(); }); lado.appendChild(volta); }
        por(raiz, por(cria('div', 'ami-criar'), vit, lado)); lista(); mostra();
        if (!pet) { A.falar(F.escolha); }
    }

    /* ================= Cuidar ================= */
    var COMODOS = { cozinha: ['🍎', 'Cozinha', '#FF8A00', 'comida'], banheiro: ['🛁', 'Banheiro', '#1FA8FF', 'banho'], quarto: ['🌙', 'Quarto', '#7A44D0', 'sono'], quintal: ['⚽', 'Quintal', '#2ECC52', 'alegria'], guarda: ['👕', 'Roupas', '#FF5CC0', null] };
    var VONTADES = [['comida', '🍎 Comida'], ['banho', '🛁 Banho'], ['sono', '🌙 Sono'], ['alegria', '🎈 Alegria']];
    var LUGARES = { cabeca: 'Cabeça', rosto: 'Rosto', corpo: 'Roupa', costas: 'Costas', pes: 'Pés', mao: 'Mão', cena: 'Quarto' };
    var COMIDAS = [['🍎', 'Maçã'], ['🍌', 'Banana'], ['🥕', 'Cenoura'], ['🍇', 'Uva'], ['🍉', 'Melancia'], ['🥬', 'Folhinhas'], ['🥪', 'Sanduíche'], ['🍖', 'Carne'], ['🐟', 'Peixe'], ['🥛', 'Leite'], ['💧', 'Água'], ['🧁', 'Bolinho']];
    var PREFERIDA = { leao: '🍖', ovelha: '🥬', elefante: '🍉', passaro: '🍇', cachorro: '🥪', gato: '🐟', coelho: '🥕', dino: '🍌' };
    var palco, bicho, bandeja, balao, barras, placaN, comodo = 'quintal', lugar = 'cabeca', ocupado = false, dormindo = null, sujeira = [], espuma = [], ferramenta = null, calaTempo = null, volta = null, graca = false, musica = null;

    function precisa() { return VONTADES.map(function (v) { return [v[0], pet[v[0]]]; }).sort(function (a, b) { return a[1] - b[1]; })[0]; }
    function diz(fala, texto) { if (!balao) { return; } balao.textContent = texto || fala; balao.hidden = false; A.falar(fala); clearTimeout(calaTempo); calaTempo = setTimeout(function () { balao.hidden = true; }, 3800); }
    function rosto(olho, boca, ms) {
        var s = bicho.querySelector('svg'); clearTimeout(volta);
        var triste = precisa()[1] < 30; s.setAttribute('data-olho', olho || 'aberto'); s.setAttribute('data-boca', boca || (triste ? 'triste' : 'feliz'));
        if (ms) { volta = setTimeout(function () { rosto(); }, ms); }
    }
    function desenha() {
        var nu = comodo === 'banheiro';
        bicho.firstChild.innerHTML = Arte.desenhar(pet, { nu: nu, sujeira: pet.banho < 80 || nu ? sujeira : [] });
        bicho.style.setProperty('--tam', pet.nivel >= 8 ? 1 : (pet.nivel >= 4 ? 0.93 : 0.85)); bicho.setAttribute('aria-label', 'Fazer carinho em ' + pet.nome);
        if (dormindo) { rosto('dorme', 'feliz'); } else { rosto(); }
    }
    function sujar() { var q = pet.banho >= 80 ? 0 : Math.ceil((85 - pet.banho) / 9), L = [[160, 350, 1.1], [246, 130, 1], [232, 384, 1], [118, 150, 0.9], [200, 330, 0.9], [276, 340, 0.8], [168, 110, 0.8], [160, 424, 0.8]]; sujeira = L.slice(0, q); }
    function pintaBarras() {
        VONTADES.forEach(function (v) { var b = barras[v[0]], n = pet[v[0]]; b.style.setProperty('--v', n + '%'); b.style.setProperty('--k', n < 35 ? '#FF3B5C' : (n < 60 ? '#FFB800' : '#2ECC52')); b.setAttribute('aria-valuenow', n); });
        placaN.textContent = 'Nível ' + pet.nivel;
        [].forEach.call(raiz.querySelectorAll('[data-comodo]'), function (b) { var k = COMODOS[b.getAttribute('data-comodo')][3]; b.classList.toggle('precisa', !!k && pet[k] < 45); });
    }
    function solta(txt, x, y, n) { for (var i = 0; i < (n || 1); i++) { var e = cria('span', 'ami-solto', txt); e.style.left = (x === undefined ? 50 : x) + sorte(-9, 9) + '%'; e.style.top = (y === undefined ? 40 : y) + sorte(-6, 6) + '%'; e.style.setProperty('--dx', sorte(-60, 60) + 'px'); e.style.animationDelay = i * 0.09 + 's'; palco.appendChild(e); (function (x_) { setTimeout(function () { x_.remove(); }, 1300 + i * 90); })(e); } }
    function pula() { bicho.classList.remove('pula'); void bicho.offsetWidth; bicho.classList.add('pula'); }
    function cuidou(qual, soma, pontos) {
        var util = pet[qual] < 96, antes = pet.nivel;
        pet[qual] = lim(pet[qual] + soma); if (util && pontos) { pet.carinho += pontos; }
        pet.nivel = 1 + Math.floor(Math.sqrt(pet.carinho / 4)); pintaBarras(); guardar();
        if (pet.nivel > antes) { setTimeout(function () { diz(F.nivel, 'Oba! Eu cresci! Nível ' + pet.nivel + '!'); A.som('vitoria'); solta('⭐', 50, 35, 9); pula(); desenha(); }, 1500); }
    }
    /* Uma vez por visita: o servidor guarda por crianca e aceita repetido (o aparelho pode ser dividido entre irmaos). */
    var ganhas = {};
    function conquista(k) { if (!ganhas[k]) { ganhas[k] = true; A.guardar('amiguinho', k, 3); } }

    /* ---------- Carinho ---------- */
    function carinho() {
        if (ocupado) { return; }
        if (dormindo) { acordar(); return; }
        pula(); rosto('feliz', 'rindo', 1500); solta('💜', 50, 34, 4); nota(660, 0, 0.18, 0.12); nota(880, 0.09, 0.22, 0.12);
        cuidou('alegria', 2, 0); if (Math.random() < 0.45) { diz(Math.random() < 0.5 ? F.cocegas : F.carinho); }
    }

    /* ---------- Cozinha ---------- */
    function comer(c) {
        if (ocupado) { return; }
        if (pet.comida >= 98 && c[0] !== '💧') { rosto('feliz', 'feliz', 1800); diz(F.cheio); return; }
        ocupado = true; if (!graca) { graca = true; diz(F.graca); }
        var v = cria('span', 'ami-voa', c[0]); v.style.left = '50%'; v.style.top = '96%'; palco.appendChild(v); rosto('aberto', 'aberta');
        var r = palco.getBoundingClientRect(), b = bicho.querySelector('.ami-cabeca').getBoundingClientRect();
        requestAnimationFrame(function () { requestAnimationFrame(function () { v.style.left = (b.left + b.width / 2 - r.left) / r.width * 100 + '%'; v.style.top = (b.top + b.height * 0.66 - r.top) / r.height * 100 + '%'; }); });
        setTimeout(function () {
            v.style.fontSize = '1.6rem'; bicho.classList.add('mastiga'); rosto('feliz', 'rindo'); var n = 0, t = setInterval(function () { chiado(0.09, c[0] === '💧' || c[0] === '🥛' ? 500 : 1900, 0.35); if (++n === 2) { v.remove(); } if (n >= 5) { clearInterval(t); fim(); } }, 210);
        }, 620);
        function fim() {
            bicho.classList.remove('mastiga'); ocupado = false; var pref = PREFERIDA[pet.especie] === c[0]; rosto('feliz', 'rindo', 1500); solta(pref ? '💖' : '😋', 50, 30, pref ? 7 : 2); nota(523, 0, 0.2, 0.15); nota(784, 0.1, 0.3, 0.15);
            if (pref) { pula(); diz(F.favorito); } else if (c[0] === '💧') { diz(F.agua); } else if (Math.random() < 0.5) { diz(F.gostoso); }
            cuidou('comida', pref ? 26 : (c[0] === '💧' ? 6 : 15), 1); conquista('comida');
        }
    }

    /* ---------- Banheiro ---------- */
    function pegar(q) { ferramenta = ferramenta === q ? null : q; [].forEach.call(bandeja.querySelectorAll('[data-f]'), function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-f') === ferramenta ? 'true' : 'false'); }); if (ferramenta === 'esponja') { diz(F.esponja); } if (ferramenta === 'chuveiro') { diz(F.chuveiro); } }
    var ultimoSom = 0;
    function esfrega(px, py) {
        if (!ferramenta || ocupado) { return; }
        var ag = Date.now(), r = palco.getBoundingClientRect(), x = (px - r.left) / r.width * 100, y = (py - r.top) / r.height * 100;
        if (ferramenta === 'esponja') {
            if (espuma.length < 34) { var e = cria('span', 'ami-bolha'), t = sorte(22, 50); e.style.width = e.style.height = t + 'px'; e.style.left = x + sorte(-4, 4) + '%'; e.style.top = y + sorte(-4, 4) + '%'; palco.appendChild(e); espuma.push(e); }
            [].forEach.call(bicho.querySelectorAll('[data-sujo]'), function (s) { var q = s.getBoundingClientRect(); if (Math.abs(q.left + q.width / 2 - px) < q.width * 0.9 + 14 && Math.abs(q.top + q.height / 2 - py) < q.height * 0.9 + 14) { s.remove(); sujeira.pop(); cuidou('banho', 4, 0); } });
            if (ag - ultimoSom > 160) { ultimoSom = ag; chiado(0.12, 3200, 0.12); }
            if (!bicho.querySelector('.ol-feliz') || Math.random() < 0.1) { rosto('feliz', 'rindo', 900); }
        } else if (ferramenta === 'chuveiro') {
            for (var i = 0; i < 2; i++) { (function () { var g = cria('span', 'ami-gota'); g.style.left = x + sorte(-6, 6) + '%'; g.style.top = Math.max(0, y - 12) + '%'; palco.appendChild(g); setTimeout(function () { g.remove(); }, 480); })(); }
            if (ag - ultimoSom > 130) { ultimoSom = ag; chiado(0.16, 5200, 0.1); }
            var tinha = espuma.length; espuma = espuma.filter(function (b) { var q = b.getBoundingClientRect(); if (Math.abs(q.left + q.width / 2 - px) < 62 && q.top + q.height / 2 - py > -50 && q.top - py < 190) { b.style.opacity = 0; b.style.top = parseFloat(b.style.top) + 25 + '%'; setTimeout(function () { b.remove(); }, 500); return false; } return true; });
            if (tinha && !espuma.length) { if (sujeira.length) { diz(F.esponja, 'Ainda tem sujeirinha! Pegue a esponja!'); return; } limpo(); }
        } else if (ferramenta === 'escova') { escovar(); }
    }
    function limpo() { ocupado = true; setTimeout(function () { ocupado = false; pula(); rosto('feliz', 'rindo', 2200); solta('✨', 50, 45, 10); A.som('vitoria'); diz(F.limpo); cuidou('banho', 100, 4); sujeira = []; conquista('banho'); pegar(ferramenta); }, 450); }
    function escovar() {
        ocupado = true; rosto('feliz', 'rindo'); var v = cria('span', 'ami-voa', '🪥'), r = palco.getBoundingClientRect(), b = bicho.querySelector('.ami-cabeca').getBoundingClientRect(), n = 0; v.style.top = (b.top + b.height * 0.7 - r.top) / r.height * 100 + '%'; v.style.transition = 'left .15s'; palco.appendChild(v);
        var t = setInterval(function () { v.style.left = 50 + (n % 2 ? 5 : -3) + '%'; chiado(0.1, 4200, 0.16); if (n % 3 === 0) { solta('🫧', 50, 40, 1); } if (++n > 11) { clearInterval(t); v.remove(); ocupado = false; rosto('feliz', 'rindo', 1800); solta('✨', 50, 36, 6); A.som('certo'); diz(F.dentes); cuidou('banho', 8, 1); conquista('dentes'); if (ferramenta) { pegar(ferramenta); } } }, 170);
    }

    /* ---------- Quarto ---------- */
    var NINAR = [[330, 0, .5], [330, .5, .5], [392, 1, 1.5], [330, 2.5, .5], [330, 3, .5], [392, 3.5, 1.5], [330, 5, .5], [392, 5.5, .5], [523, 6, 1], [494, 7, 1], [440, 8, 1], [440, 9, .5], [392, 9.5, 1.3], [294, 11, .5], [330, 11.5, .5], [349, 12, 1], [294, 13, .5], [330, 13.5, .5], [349, 14, 1.5]];
    function dormir() {
        if (dormindo) { acordar(); return; }
        if (pet.sono >= 97) { diz(F.semsono); return; }
        palco.classList.add('noite'); bicho.classList.add('dorme'); diz(F.boanoite); rosto('dorme', 'feliz'); var n = 0, soma = Math.ceil((100 - pet.sono) / 13);
        musica = []; setTimeout(function () { if (dormindo) { NINAR.forEach(function (x) { var g = nota(x[0], x[1] * 0.85, x[2] * 0.85 + 0.5, 0.13); if (g) { musica.push(g); } }); } }, 3300);
        dormindo = setInterval(function () { solta('💤', 58, 30, 1); pet.sono = lim(pet.sono + soma); pintaBarras(); if (++n >= 14 || pet.sono >= 100) { acordar(true); } }, 1150); bandejas();
    }
    function parar() { clearInterval(dormindo); dormindo = null; (musica || []).forEach(function (g) { try { g.disconnect(); } catch (e) { /* ja parou */ } }); musica = null; if (palco) { palco.classList.remove('noite'); bicho.classList.remove('dorme'); } }
    function acordar(sozinho) { parar(); rosto('feliz', 'rindo', 1800); pula(); diz(F.bomdia); A.som('certo'); cuidou('sono', sozinho ? 5 : 0, 0); if (sozinho) { pet.carinho += 3; cuidou('sono', 0, 0); conquista('sono'); } bandejas(); }

    /* ---------- Quintal ---------- */
    function bola(px) {
        if (ocupado || dormindo) { return; }
        ocupado = true; var r = palco.getBoundingClientRect(), x = px === undefined ? (Math.random() < 0.5 ? 20 : 80) : Math.max(14, Math.min(86, (px - r.left) / r.width * 100)), b = cria('span', 'ami-voa', '⚽');
        b.style.left = '50%'; b.style.top = '100%'; palco.appendChild(b); chiado(0.1, 900, 0.3);
        requestAnimationFrame(function () { requestAnimationFrame(function () { b.style.left = x + '%'; b.style.top = '86%'; }); });
        setTimeout(function () { bicho.classList.add('corre'); rosto('aberto', 'rindo'); bicho.style.left = x + '%'; }, 420);
        setTimeout(function () { b.remove(); bicho.classList.remove('corre'); pula(); solta('⚽', x, 40, 1); A.som('certo'); if (Math.random() < 0.6) { diz(F.peguei); } rosto('feliz', 'rindo', 1400); cuidou('alegria', 9, 1); conquista('alegria'); }, 1180);
        setTimeout(function () { bicho.style.left = '50%'; ocupado = false; }, 1900);
    }
    function dancar() {
        if (ocupado || dormindo) { return; }
        ocupado = true; bicho.classList.add('danca'); rosto('feliz', 'rindo'); diz(F.danca);
        var M = [523, 659, 784, 659, 698, 880, 784, 659, 587, 698, 880, 698, 784, 659, 523, 523], n = 0, t = setInterval(function () { nota(M[n % 16], 0, 0.25, 0.16, 'triangle'); nota(n % 4 < 2 ? 131 : 98, 0, 0.18, n % 2 ? 0.01 : 0.22); if (n % 2) { chiado(0.05, 6000, 0.12); } if (n % 3 === 0) { solta(['🎵', '🎶', '⭐'][n % 9 / 3], 50, 40, 1); } if (++n >= 24) { clearInterval(t); bicho.classList.remove('danca'); ocupado = false; rosto('feliz', 'rindo', 1500); cuidou('alegria', 18, 2); conquista('alegria'); } }, 230);
    }

    /* ---------- Roupas ---------- */
    function guardaRoupa() {
        var total = document.querySelector('[data-total-estrelas]'); if (total) { estrelas = parseInt(total.textContent, 10) || estrelas; }
        var caixa = cria('div', 'ami-caixa'), abas = cria('div', 'ami-lugares'), grade = cria('div', 'ami-roupas');
        Object.keys(LUGARES).forEach(function (k) { var b = cria('button', 'ficha' + (k === lugar ? ' ligada' : ''), LUGARES[k]); b.setAttribute('aria-pressed', k === lugar ? 'true' : 'false'); b.addEventListener('click', function () { lugar = k; A.som('clique'); bandejas(); }); abas.appendChild(b); });
        var atual = pet.roupa[lugar], tom = atual ? atual[1] : 0;
        if (lugar !== 'cena') { var nada = botaoPet('ami-op', { especie: pet.especie, cor: pet.cor }, 'Sem nada'); nada.setAttribute('aria-pressed', atual ? 'false' : 'true'); nada.addEventListener('click', function () { delete pet.roupa[lugar]; A.som('clique'); desenha(); guardar(); bandejas(); }); grade.appendChild(nada); }
        Object.keys(D.roupas[lugar]).forEach(function (id, i) {
            var it = D.roupas[lugar][id], falta = estrelas < it[1] ? '⭐ ' + it[1] : (pet.nivel < it[2] ? 'Nível ' + it[2] : ''), r = {}, b, cor = atual && atual[0] === id ? tom : (i * 3 + 1) % 8;
            if (lugar === 'cena') { b = cria('button', 'ami-op'); por(b, cria('span', 'papel p-quarto c-' + id), cria('small', '', it[0])); } else { r[lugar] = [id, cor]; b = botaoPet('ami-op', { especie: pet.especie, cor: pet.cor, roupa: r }, it[0]); }
            b.setAttribute('aria-pressed', atual && atual[0] === id ? 'true' : 'false'); if (falta) { b.classList.add('trancada'); por(b, cria('span', 'cadeado', '🔒 ' + falta)); }
            b.addEventListener('click', function () {
                if (falta) { A.som('errado'); if (estrelas < it[1]) { diz(F.trancada, 'Abre com ' + it[1] + ' estrelas. Você tem ' + estrelas + '!'); } else { diz(F.trancadaNivel, 'Abre no nível ' + it[2] + '. Cuide mais de mim!'); } return; }
                pet.roupa[lugar] = [id, cor]; A.som('certo'); desenha(); pula(); rosto('feliz', 'rindo', 1500); solta('✨', 50, 40, 5); if (Math.random() < 0.4) { diz(F.roupa); } guardar(); bandejas(); if (lugar === 'cena') { cenario(); }
            });
            grade.appendChild(b);
        });
        por(caixa, abas, grade);
        if (atual && lugar !== 'cena') { caixa.appendChild(bolinhas('ami-tons', tom, function (i) { pet.roupa[lugar][1] = i; desenha(); guardar(); })); }
        return caixa;
    }
    function foto() {
        diz(F.foto); rosto('feliz', 'rindo', 2500); setTimeout(function () {
            var s = bicho.querySelector('svg').cloneNode(true); s.setAttribute('width', 800); s.setAttribute('height', 1040);
            [].forEach.call(s.querySelectorAll('.ol, .bo'), function (e) { if (!e.matches('.ol-feliz, .bo-rindo') && !(pet.especie === 'passaro' && e.matches('.bo-aberta'))) { e.remove(); } });
            var im = new Image(); im.onload = function () {
                var c = cria('canvas'), x = c.getContext('2d'), i; c.width = 1080; c.height = 1350; var R = ['#FF9AC8', '#FFB3D6']; x.fillStyle = R[0]; x.fillRect(0, 0, 1080, 1350); x.fillStyle = R[1]; for (i = 0; i < 16; i++) { x.beginPath(); x.moveTo(540, 720); x.arc(540, 720, 1300, i * Math.PI / 8, i * Math.PI / 8 + Math.PI / 16); x.fill(); }
                x.strokeStyle = '#fff'; x.lineWidth = 22; x.strokeRect(36, 36, 1008, 1278); x.drawImage(im, 215, 210, 650, 845); x.textAlign = 'center'; x.lineJoin = 'round'; x.strokeStyle = '#5A1FA0'; x.fillStyle = '#fff';
                x.font = '800 116px "Baloo 2", sans-serif'; x.lineWidth = 26; x.strokeText(pet.nome, 540, 1200, 900); x.fillText(pet.nome, 540, 1200, 900); x.font = '800 46px "Baloo 2", sans-serif'; x.lineWidth = 12; x.strokeText('alelupi.com.br', 540, 1276); x.fillText('alelupi.com.br', 540, 1276);
                c.toBlob(function (b) { if (!b) { return; } var a = document.createElement('a'), u = URL.createObjectURL(b); a.href = u; a.download = 'meu-amiguinho.png'; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(u); }, 4000); A.som('certo'); }, 'image/png');
            }; im.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new XMLSerializer().serializeToString(s));
        }, 500);
    }

    /* ---------- Comodos ---------- */
    function coisa(emoji, nome, faz) { var b = cria('button', 'ami-coisa'); por(b, cria('span', '', emoji), document.createTextNode(nome)); b.addEventListener('click', faz); return b; }
    function bandejas() {
        bandeja.innerHTML = ''; bandeja.className = comodo === 'guarda' ? '' : 'ami-bandeja';
        if (comodo === 'cozinha') { COMIDAS.forEach(function (c) { bandeja.appendChild(coisa(c[0], c[1], function () { comer(c); })); }); }
        if (comodo === 'banheiro') {
            [['esponja', '🧽', 'Esponja'], ['chuveiro', '🚿', 'Chuveiro'], ['escova', '🪥', 'Escova']].forEach(function (f) {
                var b = coisa(f[1], f[2], function (ev) {
                    if (f[0] === 'escova') { if (!ocupado) { escovar(); } return; }
                    var teclado = ev.detail === 0 && ferramenta === f[0];
                    if (!teclado) { pegar(f[0]); return; }
                    /* sem mouse nem toque: cada vez que aperta, esfrega um pedaco */
                    var q = bicho.querySelector('[data-sujo]'), alvo = (ferramenta === 'esponja' ? q : espuma[0]) || bicho, r = alvo.getBoundingClientRect(); esfrega(r.left + r.width / 2, r.top + r.height / 2);
                }); b.setAttribute('data-f', f[0]); b.setAttribute('aria-pressed', 'false'); bandeja.appendChild(b);
            });
        }
        if (comodo === 'quarto') { bandeja.appendChild(coisa(dormindo ? '☀️' : '🌙', dormindo ? 'Acordar' : 'Dormir', dormir)); }
        if (comodo === 'quintal') { por(bandeja, coisa('⚽', 'Jogar bola', function () { bola(); }), coisa('🎵', 'Dançar', dancar), coisa('💜', 'Carinho', carinho)); }
        if (comodo === 'guarda') { bandeja.appendChild(guardaRoupa()); }
    }
    function cenario() {
        palco.className = 'ami-palco p-' + (comodo === 'guarda' && lugar === 'cena' ? 'quarto' : comodo) + (comodo === 'quarto' || (comodo === 'guarda' && lugar === 'cena') ? ' c-' + (pet.roupa.cena ? pet.roupa.cena[0] : 'estrelas') : '');
        [].forEach.call(palco.querySelectorAll('.ami-movel, .ami-banheira, .ami-bolha, .ami-voa'), function (e) { e.remove(); }); espuma = [];
        ({ cozinha: [['🪟', 14, 26], ['🍽️', 88, 30], ['🍯', 12, 74]], banheiro: [['🪞', 14, 24], ['🦆', 86, 60]], quarto: [['🧸', 13, 76], ['🛏️', 86, 70]], quintal: [['🌳', 11, 52], ['🌻', 88, 72], ['☁️', 78, 14], ['🦋', 24, 24]], guarda: [['🪞', 12, 60], ['🧦', 89, 74]] }[comodo] || []).forEach(function (m) { var e = cria('span', 'ami-movel', m[0]); e.style.left = m[1] + '%'; e.style.top = m[2] + '%'; e.style.transform = 'translate(-50%,-50%)'; e.setAttribute('aria-hidden', 'true'); palco.insertBefore(e, bicho); });
        if (comodo === 'banheiro') { var b = cria('div', 'ami-banheira'); palco.appendChild(b); }
    }
    function ir(k, quieto) {
        if (ocupado) { return; }
        parar(); comodo = k; ferramenta = null; bicho.style.left = '50%'; if (k === 'banheiro') { sujar(); }
        [].forEach.call(raiz.querySelectorAll('[data-comodo]'), function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-comodo') === k ? 'true' : 'false'); });
        cenario(); desenha(); bandejas(); if (quieto) { return; }
        A.som('clique'); balao.hidden = true; if (k === 'cozinha') { graca = false; }
        if (k === 'cozinha' && pet.comida < 50) { diz(F.fome); } else if (k === 'banheiro') { diz(sujeira.length ? F.sujo : F.jalimpo); } else if (k === 'quarto' && pet.sono < 60) { diz(F.sono); } else if (k === 'quintal') { diz(F.bola); }
    }
    function cuidar(novo) {
        raiz.innerHTML = ''; sujar();
        var placa = cria('div', 'ami-caixa'), topo = cria('div', 'ami-placa'), linha = cria('div', 'ami-barras'); placaN = cria('span', 'ami-nivel'); barras = {};
        var mudar = cria('button', 'ficha', '✏️ Mudar'), fotoB = cria('button', 'ficha', '📸 Foto'); mudar.addEventListener('click', function () { if (!ocupado) { parar(); escolher(); } }); fotoB.addEventListener('click', foto);
        por(topo, cria('span', 'ami-nome', pet.nome), placaN, fotoB, mudar);
        VONTADES.forEach(function (v) { var d = cria('div', 'ami-barra', v[1]), i = cria('i'); i.setAttribute('role', 'progressbar'); i.setAttribute('aria-label', v[0]); i.setAttribute('aria-valuemin', 0); i.setAttribute('aria-valuemax', 100); barras[v[0]] = i; por(d, i); linha.appendChild(d); });
        palco = cria('div', 'ami-palco'); balao = cria('p', 'ami-fala'); balao.hidden = true; balao.setAttribute('role', 'status'); bicho = cria('button', 'ami-pet'); por(bicho, cria('span')); por(palco, bicho, cria('div', 'ami-escuro'), balao); bandeja = cria('div');
        var nav = cria('div', 'ami-comodos'); Object.keys(COMODOS).forEach(function (k) { var c = COMODOS[k], b = cria('button', 'ami-comodo'); b.setAttribute('data-comodo', k); b.style.setProperty('--c', c[2]); por(b, cria('span', '', c[0]), document.createTextNode(c[1])); b.addEventListener('click', function () { if (k !== comodo || !b.matches('[aria-pressed="true"]')) { ir(k); } }); nav.appendChild(b); });
        por(raiz, por(placa, topo, linha), palco, nav, bandeja);
        bicho.addEventListener('click', function () { if (!ferramenta) { carinho(); } });
        var esfregando = false;
        palco.addEventListener('pointerdown', function (ev) { if (ferramenta) { esfregando = true; ev.preventDefault(); esfrega(ev.clientX, ev.clientY); } else if (comodo === 'quintal' && !bicho.contains(ev.target)) { bola(ev.clientX); } });
        palco.addEventListener('pointermove', function (ev) {
            if (ferramenta && (esfregando || ev.pointerType === 'mouse')) { esfrega(ev.clientX, ev.clientY); return; }
            var r = bicho.getBoundingClientRect(), dx = Math.max(-1, Math.min(1, (ev.clientX - r.left - r.width / 2) / 260)), dy = Math.max(-1, Math.min(1, (ev.clientY - r.top - r.height * 0.42) / 220));
            [].forEach.call(bicho.querySelectorAll('.ami-pupila'), function (p) { p.style.transform = 'translate(' + dx * 5 + 'px,' + dy * 6 + 'px)'; });
        });
        palco.addEventListener('touchmove', function (ev) { if (ferramenta) { ev.preventDefault(); } }, { passive: false });
        ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (n) { palco.addEventListener(n, function () { esfregando = false; }); });
        pintaBarras(); ir('quintal', true);
        if (!novo) { var p = precisa(); setTimeout(function () { if (balao && !ocupado && comodo === 'quintal') { solta('💜', 50, 35, 3); if (p[1] < 45) { diz({ comida: F.fome, banho: F.sujo, sono: F.sono, alegria: F.triste }[p[0]]); } else { diz(F.oi); } } }, 600); }
    }
    /* As vontades tambem caem enquanto a pagina fica aberta */
    setInterval(function () { if (pet && barras && !dormindo && !document.hidden) { pet.comida = lim(pet.comida - 0.5); pet.alegria = lim(pet.alegria - 0.5); pintaBarras(); } }, 300000);

    window.AlelupiFalasAmiguinho = F;
    if (pet) { cuidar(); } else { escolher(); }
})();
