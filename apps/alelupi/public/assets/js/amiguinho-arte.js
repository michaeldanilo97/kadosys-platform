/* Alelupi - desenho do amiguinho (SVG): bichos, cores e roupas. Usado no cantinho e na pagina de cuidar. */
(function () {
    'use strict';

    var P = '#5A1FA0', ESC = '#3B1270', n = 0;
    var CORES = [['#FF9A3D', '#E0661A', '#FFE0B8'], ['#FF7DB8', '#E04A90', '#FFD9EA'], ['#FFD23A', '#F0A000', '#FFF4C4'], ['#6CD65C', '#38A83C', '#DDF8CF'], ['#4DB8FF', '#1E86DC', '#D6EFFF'], ['#A878F0', '#7A44D0', '#E8DAFF'], ['#FFFFFF', '#D8CCE8', '#FFF3E4'], ['#B47A4A', '#855228', '#F2D9BC']];
    function L(w) { return ' stroke="' + P + '" stroke-width="' + (w || 8) + '" stroke-linejoin="round" stroke-linecap="round"'; }
    function el(x, y, a, b, f, extra) { return '<ellipse cx="' + x + '" cy="' + y + '" rx="' + a + '" ry="' + b + '" fill="' + f + '"' + (extra === undefined ? L() : extra) + '/>'; }
    function pa(d, f, extra) { return '<path d="' + d + '" fill="' + (f || 'none') + '"' + (extra === undefined ? L() : extra) + '/>'; }
    function g(s, extra) { return '<g' + (extra ? ' ' + extra : '') + '>' + s + '</g>'; }
    function estrela(x, y, r, f, w) { var d = ''; for (var i = 0; i < 10; i++) { var q = i % 2 ? r * 0.5 : r, a = -Math.PI / 2 + i * Math.PI / 5; d += (i ? 'L' : 'M') + (x + q * Math.cos(a)).toFixed(1) + ' ' + (y + q * Math.sin(a)).toFixed(1); } return pa(d + 'Z', f, w === 0 ? '' : L(w || 6)); }
    function coracao(x, y, s, f) { return '<path transform="translate(' + x + ' ' + y + ') scale(' + s + ')" d="M0 18C-30 -4 -16 -26 0 -10C16 -26 30 -4 0 18Z" fill="' + f + '"/>'; }

    /* ---------- Partes de cada bicho: atras da cabeca, na frente, rabo ---------- */
    var BICHOS = {
        leao: {
            rabo: function (c) { return pa('M262 372C330 372 330 318 318 300', '', ' stroke="' + P + '" stroke-width="26" stroke-linecap="round"') + pa('M262 372C330 372 330 318 318 300', '', ' stroke="' + c[0] + '" stroke-width="12" stroke-linecap="round"') + el(318, 290, 20, 26, c[1]); },
            atras: function (c) { var s = '', i, a; for (i = 0; i < 14; i++) { a = i * Math.PI / 7; s += el((200 + 122 * Math.cos(a)).toFixed(1), (172 + 108 * Math.sin(a)).toFixed(1), 36, 36, c[1]); } for (i = 0; i < 14; i++) { a = i * Math.PI / 7; s += el((200 + 116 * Math.cos(a)).toFixed(1), (172 + 102 * Math.sin(a)).toFixed(1), 34, 34, c[1], ''); } return s; },
            frente: function (c) { return el(200, 222, 46, 32, c[2], '') + el(200, 204, 15, 11, ESC, ''); }, orelhas: function (c) { return el(112, 92, 28, 28, c[0]) + el(288, 92, 28, 28, c[0]) + el(112, 94, 13, 13, c[2], '') + el(288, 94, 13, 13, c[2], ''); }
        },
        ovelha: {
            rabo: function (c) { return el(276, 372, 26, 24, c[0]); },
            atras: function (c) { var s = '', i, a; for (i = 0; i < 12; i++) { a = i * Math.PI / 6; s += el((200 + 108 * Math.cos(a)).toFixed(1), (168 + 96 * Math.sin(a)).toFixed(1), 36, 34, c[0]); } for (i = 0; i < 12; i++) { a = i * Math.PI / 6; s += el((200 + 104 * Math.cos(a)).toFixed(1), (168 + 92 * Math.sin(a)).toFixed(1), 33, 31, c[0], ''); } return s; },
            orelhas: function (c) { return el(84, 176, 34, 17, c[2], L() + ' transform="rotate(-24 84 176)"') + el(316, 176, 34, 17, c[2], L() + ' transform="rotate(24 316 176)"'); },
            rosto: function (c) { return el(200, 188, 94, 82, c[2]); },
            frente: function (c) { return el(160, 96, 32, 28, c[0]) + el(240, 96, 32, 28, c[0]) + el(200, 86, 38, 32, c[0]) + el(160, 97, 27, 23, c[0], '') + el(240, 97, 27, 23, c[0], '') + el(200, 88, 33, 27, c[0], '') + el(200, 206, 11, 8, '#E0709A', ''); }
        },
        elefante: {
            rabo: function (c) { return pa('M270 380C306 380 312 360 318 344', '', ' stroke="' + P + '" stroke-width="22" stroke-linecap="round"') + pa('M270 380C306 380 312 360 318 344', '', ' stroke="' + c[0] + '" stroke-width="8" stroke-linecap="round"'); },
            atras: function (c) { return el(72, 168, 62, 76, c[0]) + el(328, 168, 62, 76, c[0]) + el(74, 172, 38, 52, '#FF9FCB', '') + el(326, 172, 38, 52, '#FF9FCB', ''); },
            frente: function (c) { var d = 'M204 200C204 262 238 276 268 254'; return pa(d, '', ' stroke="' + P + '" stroke-width="52" stroke-linecap="round"') + pa(d, '', ' stroke="' + c[0] + '" stroke-width="36" stroke-linecap="round"') + pa('M192 222q12 6 24 0M198 240q12 4 22 -4M212 256q10 2 18 -8', '', ' stroke="' + c[1] + '" stroke-width="5" stroke-linecap="round"'); }, boca: [158, 236]
        },
        passaro: {
            rabo: function (c) { return el(284, 368, 40, 17, c[1], L() + ' transform="rotate(-28 284 368)"') + el(288, 386, 40, 15, c[0], L() + ' transform="rotate(-8 288 386)"'); },
            atras: function (c) { return el(172, 62, 16, 36, c[1], L() + ' transform="rotate(-28 172 62)"') + el(228, 62, 16, 36, c[1], L() + ' transform="rotate(28 228 62)"') + el(200, 50, 18, 42, c[1]); },
            frente: function () { return ''; }, bico: true, asas: true
        },
        cachorro: {
            rabo: function (c) { return g(pa('M262 376C312 370 322 330 312 300', '', ' stroke="' + P + '" stroke-width="34" stroke-linecap="round"') + pa('M262 376C312 370 322 330 312 300', '', ' stroke="' + c[0] + '" stroke-width="18" stroke-linecap="round"'), 'class="ami-rabo"'); },
            atras: function () { return ''; },
            mancha: function (c) { return el(248, 172, 42, 48, c[1], ''); },
            frente: function (c) { return el(88, 160, 32, 70, c[1], L() + ' transform="rotate(16 88 160)"') + el(312, 160, 32, 70, c[1], L() + ' transform="rotate(-16 312 160)"') + el(200, 226, 52, 36, c[2], '') + el(200, 204, 20, 14, ESC, '') + el(194, 200, 6, 4, '#fff', ''); }
        },
        gato: {
            rabo: function (c) { return g(pa('M262 382C330 390 344 340 318 316C304 302 318 286 330 292', '', ' stroke="' + P + '" stroke-width="32" stroke-linecap="round"') + pa('M262 382C330 390 344 340 318 316C304 302 318 286 330 292', '', ' stroke="' + c[0] + '" stroke-width="16" stroke-linecap="round"'), 'class="ami-rabo"'); },
            atras: function (c) { return pa('M92 140L96 36L184 86Z', c[0], L(9)) + pa('M308 140L304 36L216 86Z', c[0], L(9)) + pa('M110 116L112 66L152 88Z', '#FF9FCB', '') + pa('M290 116L288 66L248 88Z', '#FF9FCB', ''); },
            mancha: function (c) { return pa('M200 80v30M174 84v22M226 84v22', '', ' stroke="' + c[1] + '" stroke-width="11" stroke-linecap="round"'); },
            frente: function () { return pa('M188 200h24l-12 13Z', '#E0709A', ' stroke="#E0709A" stroke-width="5" stroke-linejoin="round"') + pa('M106 208l-44 -8M106 224l-44 6M294 208l44 -8M294 224l44 6', '', ' stroke="' + P + '" stroke-width="5" stroke-linecap="round"'); }
        },
        coelho: {
            rabo: function (c) { return el(274, 380, 24, 24, c[2]); },
            atras: function (c) { return el(146, 40, 32, 82, c[0], L() + ' transform="rotate(-10 146 40)"') + el(254, 40, 32, 82, c[0], L() + ' transform="rotate(10 254 40)"') + el(147, 44, 15, 58, '#FF9FCB', ' transform="rotate(-10 147 44)"') + el(253, 44, 15, 58, '#FF9FCB', ' transform="rotate(10 253 44)"'); },
            frente: function (c) { return el(182, 222, 24, 18, c[2], '') + el(218, 222, 24, 18, c[2], '') + el(200, 206, 12, 9, '#E0709A', ''); }, dentes: true
        },
        dino: {
            rabo: function (c) { return pa('M240 400C320 416 356 372 352 326C330 360 290 356 262 340Z', c[0]) + pa('M312 352l14 -22l12 20ZM340 330l18 -14l0 24Z', c[1], L(6)); },
            atras: function (c) { return pa('M118 100L108 52L156 74L164 26L200 62L236 26L244 74L292 52L282 100Z', c[1], L(9)); },
            mancha: function (c) { return el(124, 128, 11, 9, c[1], '') + el(148, 106, 8, 7, c[1], '') + el(276, 128, 11, 9, c[1], '') + el(252, 106, 8, 7, c[1], ''); },
            frente: function (c) { return el(200, 222, 62, 38, c[2], '') + el(182, 206, 5, 7, c[1], '') + el(218, 206, 5, 7, c[1], ''); }
        }
    };

    /* ---------- Roupas: (cor, id) devolve o desenho; as do corpo devolvem partes ---------- */
    var BARRA = 'M124 300Q200 276 276 300L282 372Q200 396 118 372Z';
    function faixas(c, passo, alt, y0, y1) { var s = ''; for (var y = y0; y < y1; y += passo) { s += '<rect x="90" y="' + y + '" width="220" height="' + alt + '" fill="' + c + '"/>'; } return s; }
    var CORPO = {
        camiseta: function (c) { return { m: c[0], d: pa(BARRA, c[0], '') + estrela(200, 336, 24, '#FFD400', 5) }; },
        listrada: function (c) { return { m: c[0], d: pa(BARRA, '#fff', '') + faixas(c[0], 30, 15, 286, 380) }; },
        vestido: function (c) { return { m: c[0], fora: pa('M142 290Q200 274 258 290L306 398Q292 414 276 402Q260 418 242 406Q222 420 200 408Q178 420 158 406Q140 418 124 402Q108 414 94 398Z', c[0]) + pa('M146 318Q200 334 254 318', '', ' stroke="#fff" stroke-width="10"') + coracao(200, 358, 1, '#fff') + el(136, 372, 8, 8, '#fff', '') + el(264, 372, 8, 8, '#fff', '') }; },
        pijama: function (c) { var s = '<rect x="90" y="250" width="220" height="190" fill="' + c[0] + '"/>'; [[150, 316], [236, 306], [190, 350], [252, 362], [150, 384], [214, 398]].forEach(function (p, i) { s += i % 2 ? estrela(p[0], p[1], 11, '#FFF3B0', 0) : '<path d="M' + p[0] + ' ' + (p[1] - 11) + 'a11 11 0 1 0 10 16a9 9 0 0 1 -10 -16Z" fill="#fff"/>'; }); return { m: c[0], d: s }; },
        macacao: function (c) { return { m: '#fff', d: pa(BARRA, '#fff', '') + faixas('#FF8AA8', 22, 8, 290, 340) + '<rect x="90" y="344" width="220" height="100" fill="' + c[0] + '"/><rect x="154" y="306" width="92" height="60" rx="12" fill="' + c[0] + '"/>' + pa('M160 312L146 280M240 312L254 280', '', ' stroke="' + c[0] + '" stroke-width="15"') + '<rect x="176" y="322" width="48" height="28" rx="7" fill="' + c[1] + '"/>' + el(160, 314, 7, 7, '#FFD400', '') + el(240, 314, 7, 7, '#FFD400', '') }; },
        palhaco: function (c) { return { m: c[0], d: '<rect x="90" y="250" width="110" height="190" fill="' + c[0] + '"/><rect x="200" y="250" width="110" height="190" fill="#FFD400"/>' + el(150, 390, 10, 10, '#fff', '') + el(250, 390, 10, 10, c[0], '') + el(148, 336, 10, 10, '#fff', '') + el(252, 336, 10, 10, c[0], ''), fora: pa('M134 284Q144 262 160 280Q172 260 186 280Q200 260 214 280Q228 260 240 280Q256 262 266 284Q256 306 240 296Q228 314 214 298Q200 316 186 298Q172 314 160 296Q144 306 134 284Z', '#fff', L(7)) + el(200, 332, 13, 13, '#FF3B5C', L(6)) + el(200, 368, 13, 13, '#1FA8FF', L(6)) }; },
        capachuva: function (c) { return { m: c[0], fora: pa('M136 288Q200 268 264 288L290 392Q200 418 110 392Z', c[0]) + pa('M200 284V402', '', L(6)) + el(216, 320, 7, 7, '#fff', L(4)) + el(216, 350, 7, 7, '#fff', L(4)) + el(216, 380, 7, 7, '#fff', L(4)) + pa('M136 344h34v26h-34ZM232 344h30v26h-30Z', c[1], L(5)) }; },
        heroi: function (c) { return { m: c[0], d: '<rect x="90" y="250" width="220" height="190" fill="' + c[0] + '"/><rect x="90" y="374" width="220" height="16" fill="#FFD400"/>', fora: el(200, 330, 31, 27, '#FFD400', L(6)) + pa('M208 310L188 334h12l-8 20l22 -26h-12Z', '#FF3B5C', '') }; },
        tunica: function () { var s = '', T = ['#FF3B5C', '#FF8A00', '#FFD400', '#2ECC52', '#1FA8FF', '#A24BFF', '#FF5CC0']; for (var i = 0; i < 11; i++) { s += '<rect x="' + (90 + i * 20) + '" y="260" width="20" height="170" fill="' + T[i % 7] + '"/>'; } return { m: '#FF8A00', clip: 'M142 290Q200 274 258 290L294 408Q200 428 106 408Z', d2: s, fora: pa('M142 290Q200 274 258 290L294 408Q200 428 106 408Z') + pa('M128 348Q200 364 272 348', '', ' stroke="#fff" stroke-width="11"') + pa('M236 354l6 40', '', ' stroke="#fff" stroke-width="9" stroke-linecap="round"') }; },
        terno: function (c) { return { m: c[1], d: '<rect x="90" y="250" width="220" height="190" fill="' + c[1] + '"/>' + pa('M164 268L200 366L236 268Z', '#fff', ''), fora: pa('M200 300l-26 -15v30ZM200 300l26 -15v30Z', '#FF3B5C', L(6)) + el(200, 300, 8, 8, '#FF3B5C', L(5)) + el(200, 380, 5, 5, '#FFD400', '') + el(200, 398, 5, 5, '#FFD400', '') }; }
    };
    var CABECA = {
        laco: function (c) { return g(pa('M0 0C-20 -34 -62 -36 -58 0C-62 34 -20 32 0 0C20 -34 62 -36 58 0C62 34 20 32 0 0Z', c[0]) + el(0, 0, 14, 16, c[1]), 'transform="translate(262 82) rotate(18)"'); },
        bone: function (c) { return pa('M104 96C108 26 292 26 296 96Q200 74 104 96Z', c[0]) + pa('M196 88C240 82 330 86 350 108C320 120 240 116 196 104Z', c[1]) + el(200, 40, 12, 9, c[1]) + estrela(168, 70, 17, '#fff', 4); },
        festa: function (c) { return pa('M146 88L200 -34L254 88Q200 106 146 88Z', c[0]) + pa('M166 46Q200 60 232 40M156 72Q200 88 246 66', '', ' stroke="#fff" stroke-width="11" stroke-linecap="round"') + el(200, -34, 17, 17, '#FFD400', L(7)); },
        gorro: function (c) { return pa('M112 82C118 -8 240 -28 312 48C330 68 326 94 316 104C300 66 270 60 262 84Z', c[0]) + '<rect x="98" y="66" width="190" height="38" rx="19" fill="#fff"' + L() + '/>' + el(318, 110, 20, 20, '#fff'); },
        flores: function (c) { var s = ''; [[108, 108], [144, 82], [200, 70], [256, 82], [292, 108]].forEach(function (p, i) { for (var k = 0; k < 5; k++) { var a = k * 1.2566; s += el((p[0] + 14 * Math.cos(a)).toFixed(1), (p[1] + 14 * Math.sin(a)).toFixed(1), 11, 11, i % 2 ? '#fff' : c[0], L(5)); } s += el(p[0], p[1], 9, 9, '#FFD400', ''); }); return s; },
        fones: function (c) { return pa('M84 176C70 24 330 24 316 176', '', ' stroke="' + P + '" stroke-width="30"') + pa('M84 176C70 24 330 24 316 176', '', ' stroke="' + c[0] + '" stroke-width="15"') + '<rect x="58" y="146" width="40" height="72" rx="20" fill="' + c[1] + '"' + L() + '/><rect x="302" y="146" width="40" height="72" rx="20" fill="' + c[1] + '"' + L() + '/>'; },
        cowboy: function (c) { return pa('M58 92C96 66 304 66 342 92C330 120 70 120 58 92Z', c[0]) + pa('M126 84C132 10 172 24 200 34C228 24 268 10 274 84Q200 104 126 84Z', c[0]) + pa('M127 78Q200 98 273 78', '', ' stroke="' + c[1] + '" stroke-width="13"') + estrela(200, 82, 15, '#FFD400', 4); },
        coroa: function (c) { return pa('M120 92L104 16L154 50L200 -4L246 50L296 16L280 92Q200 74 120 92Z', '#FFD400') + el(104, 16, 10, 10, c[0], L(5)) + el(200, -4, 11, 11, c[0], L(5)) + el(296, 16, 10, 10, c[0], L(5)) + coracao(200, 62, 1, c[0]) + el(152, 70, 7, 7, '#1FA8FF', '') + el(248, 70, 7, 7, '#1FA8FF', ''); },
        cartola: function (c) { return pa('M142 78V-24Q200 -40 258 -24V78Z', c[1]) + pa('M142 54Q200 70 258 54V32Q200 48 142 32Z', '#FFD400', '') + pa('M90 80C120 62 280 62 310 80C290 106 110 106 90 80Z', c[1]); },
        antenas: function (c) { return pa('M116 92Q200 62 284 92', '', ' stroke="' + P + '" stroke-width="19" stroke-linecap="round"') + pa('M116 92Q200 62 284 92', '', ' stroke="' + c[0] + '" stroke-width="8" stroke-linecap="round"') + pa('M162 76L140 14M238 76L260 14', '', L(7)) + estrela(138, 4, 24, '#FFD400') + estrela(262, 4, 24, '#FFD400'); }
    };
    var ROSTO = {
        redondo: function (c) { return el(154, 180, 35, 35, 'rgba(255,255,255,.35)', ' stroke="' + c[1] + '" stroke-width="10"') + el(246, 180, 35, 35, 'rgba(255,255,255,.35)', ' stroke="' + c[1] + '" stroke-width="10"') + pa('M189 178q11 -8 22 0', '', ' stroke="' + c[1] + '" stroke-width="10"'); },
        nariz: function () { return el(200, 206, 23, 22, '#FF3B5C', L(6)) + el(192, 198, 6, 5, '#fff', ''); },
        sol: function (c) { return pa('M108 158H194Q194 214 154 214Q112 212 108 158ZM206 158H292Q288 212 246 214Q206 214 206 158Z', '#2A1A4A', ' stroke="' + c[0] + '" stroke-width="9" stroke-linejoin="round"') + pa('M190 164h20', '', ' stroke="' + c[0] + '" stroke-width="10"') + pa('M124 172l22 0M222 172l22 0', '', ' stroke="#fff" stroke-width="7" stroke-linecap="round" opacity=".7"'); },
        estrelas: function (c) { return '<g opacity=".92">' + estrela(152, 182, 48, c[0], 7) + estrela(248, 182, 48, c[0], 7) + '</g>' + el(152, 184, 17, 17, '#2A1A4A', '') + el(248, 184, 17, 17, '#2A1A4A', '') + el(146, 178, 5, 5, '#fff', '') + el(242, 178, 5, 5, '#fff', ''); },
        mascara: function (c) { return '<path fill-rule="evenodd" d="M92 160Q150 132 200 158Q250 132 308 160Q306 218 250 216Q216 214 200 194Q184 214 150 216Q94 218 92 160ZM128 180a26 26 0 1 0 52 0a26 26 0 1 0 -52 0ZM220 180a26 26 0 1 0 52 0a26 26 0 1 0 -52 0Z" fill="' + c[0] + '"' + L(7) + '/>'; },
        bigode: function (c) { return pa('M200 218C176 204 150 214 130 236C120 244 108 238 108 228C108 254 140 262 164 252C182 246 192 238 200 230C208 238 218 246 236 252C260 262 292 254 292 228C292 238 280 244 270 236C250 214 224 204 200 218Z', c[1], L(5)); }
    };
    var COSTAS = {
        mochila: function (c) { return '<rect x="104" y="276" width="192" height="120" rx="34" fill="' + c[0] + '"' + L() + '/>'; },
        balao: function (c) { return g(pa('M96 356C60 280 40 200 52 140', '', L(5)) + el(52, 84, 44, 54, c[0]) + pa('M44 136h16l-8 -10Z', c[0], L(6)) + el(38, 64, 8, 13, '#fff', ' opacity=".7" transform="rotate(20 38 64)"'), 'class="ami-balao"'); },
        capa: function (c) { return g(pa('M150 280C100 330 78 390 66 428Q100 416 128 430Q162 418 200 432Q238 418 272 430Q300 416 334 428C322 390 300 330 250 280Z', c[0]), 'class="ami-capa"'); },
        asas: function (c) { return g(pa('M150 330C90 250 30 250 14 290C-2 330 40 344 30 352C20 376 70 384 74 384C90 400 140 376 150 330Z', '#fff') + pa('M250 330C310 250 370 250 386 290C402 330 360 344 370 352C380 376 330 384 326 384C310 400 260 376 250 330Z', '#fff') + pa('M44 302q28 -8 52 14M58 338q24 -4 44 8M356 302q-28 -8 -52 14M342 338q-24 -4 -44 8', '', ' stroke="' + c[0] + '" stroke-width="7" stroke-linecap="round"'), 'class="ami-asas"'); }
    };
    function sapato(f) { return g(f, '') + '<g transform="translate(400 0) scale(-1 1)">' + f + '</g>'; }
    var PES = {
        tenis: function (c) { return sapato(pa('M122 432C116 404 140 396 164 398C190 400 198 416 196 432Z', c[0]) + pa('M116 434h84', '', ' stroke="' + P + '" stroke-width="19" stroke-linecap="round"') + pa('M118 434h80', '', ' stroke="#fff" stroke-width="8" stroke-linecap="round"') + pa('M152 408l16 8M148 418l16 6', '', ' stroke="#fff" stroke-width="6" stroke-linecap="round"')); },
        botas: function (c) { return sapato(pa('M128 384H190V436H112C108 416 126 412 128 404Z', c[0]) + pa('M126 392h66', '', ' stroke="' + c[2] + '" stroke-width="11"')); },
        pantufa: function (c) { return sapato(el(156, 422, 42, 23, c[0]) + el(134, 398, 9, 15, c[0], L(6)) + el(158, 396, 9, 15, c[0], L(6)) + el(136, 420, 4, 5, ESC, '') + el(156, 420, 4, 5, ESC, '') + el(146, 428, 5, 4, '#FF5CC0', '')); },
        patins: function (c) { return sapato(pa('M128 388H190V426H112C110 412 126 408 128 402Z', c[0]) + pa('M112 428h80', '', L(9)) + el(128, 442, 11, 11, '#FFD400', L(6)) + el(176, 442, 11, 11, '#FFD400', L(6))); }
    };
    var MAO = {
        flor: function (c) { var s = pa('M0 30V-26', '', ' stroke="#2E9E40" stroke-width="9" stroke-linecap="round"') + pa('M0 10q18 -16 24 2q-14 8 -24 -2Z', '#48C458', L(4)); for (var k = 0; k < 6; k++) { s += el((19 * Math.cos(k * 1.047)).toFixed(1), (-46 + 19 * Math.sin(k * 1.047)).toFixed(1), 14, 14, c[0], L(5)); } return s + el(0, -46, 12, 12, '#FFD400', ''); },
        pirulito: function (c) { return pa('M0 34V-14', '', ' stroke="' + P + '" stroke-width="15" stroke-linecap="round"') + pa('M0 34V-14', '', ' stroke="#fff" stroke-width="6" stroke-linecap="round"') + el(0, -46, 36, 36, c[0]) + pa('M0 -46c4 -10 18 -4 14 10c-6 16 -32 10 -30 -12c2 -22 34 -26 44 -4', '', ' stroke="#fff" stroke-width="8" stroke-linecap="round"'); },
        varinha: function (c) { return pa('M0 40L0 -26', '', ' stroke="' + P + '" stroke-width="19" stroke-linecap="round"') + pa('M0 40L0 -26', '', ' stroke="' + c[0] + '" stroke-width="8" stroke-linecap="round"') + estrela(0, -48, 32, '#FFD400', 7); },
        violao: function (c) { return g(pa('M-9 -20h18v-92h-18Z', '#8A5228', L(6)) + '<rect x="-15" y="-132" width="30" height="26" rx="6" fill="#5C3414"' + L(6) + '/>' + el(0, 26, 44, 40, c[0]) + el(0, -20, 30, 28, c[0]) + el(0, 8, 28, 26, c[0], '') + el(0, 4, 13, 13, ESC, '') + pa('M-14 38h28', '', L(7)), 'transform="rotate(24) scale(.86)"'); },
        guardachuva: function (c) { return pa('M0 52V-96', '', L(9)) + pa('M-92 -78C-86 -152 86 -152 92 -78Q76 -92 61 -78Q46 -92 30 -78Q15 -92 0 -78Q-15 -92 -30 -78Q-46 -92 -61 -78Q-76 -92 -92 -78Z', c[0]) + pa('M-30 -80Q-24 -126 0 -132Q24 -126 30 -80', '', ' stroke="#fff" stroke-width="6" opacity=".7"'); },
        trofeu: function () { return pa('M-34 -76H34C36 -30 18 -16 0 -14C-18 -16 -36 -30 -34 -76Z', '#FFD400') + pa('M-34 -64c-30 -4 -26 32 6 32M34 -64c30 -4 26 32 -6 32', '', L(7)) + pa('M0 -14v22M-24 12h48', '', L(13)) + estrela(0, -48, 15, '#fff', 0); }
    };

    /** Desenha o amiguinho. p = {especie, cor, roupa: {lugar: [id, cor]}}; o = {olho, boca, nu, sujeira}. */
    function desenhar(p, o) {
        o = o || {};
        var B = BICHOS[p.especie] || BICHOS.cachorro, c = CORES[p.cor] || CORES[0], R = o.nu ? {} : (p.roupa || {}), id = 'ami' + (++n), s = '';
        function roupa(T, lugar) { var r = R[lugar]; return r && T[r[0]] ? T[r[0]](CORES[r[1]] || CORES[0]) : null; }
        var corpo = roupa(CORPO, 'corpo'), m = corpo ? corpo.m : c[0], alca = R.costas && R.costas[0] === 'mochila' ? pa('M156 284q-10 34 -6 62M244 284q10 34 6 62', '', ' stroke="' + CORES[R.costas[1]][1] + '" stroke-width="13" stroke-linecap="round"') : '';
        var braco = function (lado) {
            var x = lado < 0 ? 122 : 278, giro = lado < 0 ? 22 : -22, pata = B.asas ? c[1] : c[0];
            var item = lado > 0 ? roupa(MAO, 'mao') : null;
            return g(g(el(x, 336, 25, 47, pata) + (corpo ? pa('M' + (x - 25) + ' 336A25 47 0 0 1 ' + (x + 25) + ' 336Z', m) : '') + (item ? g(item, 'transform="translate(' + (x + 12) + ' 366) rotate(' + -giro + ') scale(1.2)"') : ''), 'transform="rotate(' + giro + ' ' + x + ' 300)"'), 'class="ami-braco ' + (lado < 0 ? 'esq' : 'dir') + '"');
        };
        s += el(200, 446, 92, 13, 'rgba(40,10,80,.2)', '');
        s += '<g class="ami-corpo-todo">' + (roupa(COSTAS, 'costas') || '') + B.rabo(c);
        s += el(160, 424, 37, 22, B.asas ? '#FF8A00' : c[0]) + el(240, 424, 37, 22, B.asas ? '#FF8A00' : c[0]);
        s += '<clipPath id="' + id + 'c"><ellipse cx="200" cy="344" rx="80" ry="80"/></clipPath>';
        s += el(200, 344, 80, 80, c[0]) + el(200, 358, 50, 55, c[2], '');
        s += roupa(PES, 'pes') || '';
        if (corpo && corpo.d) { s += g(corpo.d, 'clip-path="url(#' + id + 'c)"') + '<ellipse cx="200" cy="344" rx="80" ry="80" fill="none"' + L() + '/>'; }
        if (corpo && corpo.d2) { s += '<clipPath id="' + id + 't"><path d="' + corpo.clip + '"/></clipPath>' + g(corpo.d2, 'clip-path="url(#' + id + 't)"'); }
        s += (corpo && corpo.fora || '') + alca + braco(-1) + braco(1);
        s += '<g class="ami-cabeca">' + B.atras(c) + (B.orelhas ? B.orelhas(c) : '') + (B.rosto ? B.rosto(c) : el(200, 175, 116, 102, c[0]) + (B.mancha ? B.mancha(c) : ''));
        s += el(120, 220, 21, 14, '#FF8FB0', ' opacity=".75"') + el(280, 220, 21, 14, '#FF8FB0', ' opacity=".75"') + B.frente(c);
        /* olhos */
        s += '<g class="ol ol-aberto">' + [154, 246].map(function (x) { return el(x, 180, 17, 22, ESC, '') + '<g class="ami-pupila">' + el(x - 5, 171, 7, 8, '#fff', '') + el(x + 5, 190, 3.5, 4, '#fff', '') + '</g>'; }).join('') + '</g>';
        s += '<g class="ol ol-feliz">' + pa('M136 188Q154 162 172 188M228 188Q246 162 264 188', '', ' stroke="' + ESC + '" stroke-width="10" stroke-linecap="round"') + '</g>';
        s += '<g class="ol ol-dorme">' + pa('M136 180Q154 200 172 180M228 180Q246 200 264 180', '', ' stroke="' + ESC + '" stroke-width="10" stroke-linecap="round"') + '</g>';
        /* boca */
        var bx = B.boca ? B.boca[0] : 200, by = B.boca ? B.boca[1] : 226, tr = 'transform="translate(' + (bx - 200) + ' ' + (by - 226) + ')"', BL = ' stroke="' + ESC + '" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"';
        if (B.bico) {
            s += '<g class="bo bo-aberta">' + pa('M172 214Q200 262 228 214Z', '#C81F4A', L(7)) + '</g><g class="bico-baixo">' + pa('M176 216Q200 240 224 216Z', '#F07800', L(7)) + '</g>' + pa('M164 210Q200 178 236 210Q200 224 164 210Z', '#FFA01F', L(7));
        } else {
            s += '<g ' + tr + '><g class="bo bo-feliz">' + pa('M176 224Q188 242 200 226Q212 242 224 224', '', BL) + (B.dentes ? pa('M191 232h18v13h-18Z', '#fff', BL.replace('7', '5')) : '') + '</g>';
            s += '<g class="bo bo-rindo">' + pa('M170 224Q200 230 230 224Q226 258 200 258Q174 258 170 224Z', '#C81F4A', BL) + el(200, 248, 14, 7, '#FF7D9A', '') + '</g>';
            s += '<g class="bo bo-aberta">' + el(200, 238, 20, 21, '#C81F4A', BL) + el(200, 248, 11, 7, '#FF7D9A', '') + '</g>';
            s += '<g class="bo bo-triste">' + pa('M182 240Q200 224 218 240', '', BL) + '</g></g>';
        }
        s += roupa(ROSTO, 'rosto') || '';
        s += (roupa(CABECA, 'cabeca') || '') + '</g>';
        s += '<g class="ami-sujo">' + (o.sujeira || []).map(function (q, i) { return '<path data-sujo="' + i + '" transform="translate(' + q[0] + ' ' + q[1] + ') rotate(' + i * 47 + ') scale(' + (q[2] || 1) + ')" d="M-20 2C-24 -14 -8 -20 0 -14C12 -22 24 -8 19 3C22 16 6 20 -2 14C-14 20 -24 12 -20 2Z" fill="#8A5A2C" opacity=".72"/>'; }).join('') + '</g></g>';
        return '<svg class="ami-svg" viewBox="0 -60 400 520" data-olho="' + (o.olho || 'aberto') + '" data-boca="' + (o.boca || 'feliz') + '" role="img" aria-label="Amiguinho" xmlns="http://www.w3.org/2000/svg">' + s + '</svg>';
    }

    window.AmiguinhoArte = { desenhar: desenhar, CORES: CORES, tem: { cabeca: CABECA, rosto: ROSTO, corpo: CORPO, costas: COSTAS, pes: PES, mao: MAO } };

    /* Retrato pequeno no cantinho */
    Array.prototype.forEach.call(document.querySelectorAll('[data-ami-mini]'), function (e) {
        var p = JSON.parse(e.getAttribute('data-ami-mini')), menor = Math.min.apply(null, ['comida', 'banho', 'sono', 'alegria'].map(function (k) { return p[k] === undefined ? 100 : p[k]; }));
        e.innerHTML = desenhar(p, { boca: menor < 30 ? 'triste' : 'feliz', olho: 'aberto' });
    });
})();
