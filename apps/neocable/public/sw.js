/*
 * NeoCable Intelligence - service worker do app instalavel (PWA).
 * - Paginas (HTML) sempre pela rede: nada de dados comerciais guardado no
 *   aparelho. Sem conexao, mostra offline.html.
 * - So os arquivos estaticos (assets/) ficam em cache, para abrir rapido.
 */
const VERSAO = 'neo-1';
const BASE = new URL('./', self.location).pathname;
const OFFLINE = BASE + 'offline.html';
const PRECARGA = [OFFLINE, BASE + 'assets/img/neocable.svg', BASE + 'assets/img/app/icone-192.png'];

self.addEventListener('install', (e) => {
    e.waitUntil(caches.open(VERSAO).then((c) => c.addAll(PRECARGA)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
    e.waitUntil(caches.keys()
        .then((chaves) => Promise.all(chaves.filter((k) => k !== VERSAO).map((k) => caches.delete(k))))
        .then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    if (req.mode === 'navigate') {
        e.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
        return;
    }

    if (url.pathname.startsWith(BASE + 'assets/')) {
        // cache primeiro, atualiza em segundo plano (o ?v= muda a cada deploy)
        e.respondWith(caches.open(VERSAO).then(async (cache) => {
            const salvo = await cache.match(req);
            const rede = fetch(req).then(async (resp) => {
                if (resp.ok) {
                    // remove versoes antigas do mesmo arquivo
                    for (const antigo of await cache.keys()) {
                        const u = new URL(antigo.url);
                        if (u.pathname === url.pathname && u.search !== url.search) await cache.delete(antigo);
                    }
                    await cache.put(req, resp.clone());
                }
                return resp;
            }).catch(() => salvo);
            return salvo || rede;
        }));
    }
});
