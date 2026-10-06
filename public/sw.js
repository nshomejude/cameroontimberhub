// Cameroon Timber Hub — app-shell service worker (hand-rolled, no Workbox).
//
// Also implements the generic offline-write-queue replay side (blueprint
// §45-46). Feature code never talks to this file directly — it goes
// through resources/js/offline-queue.js's OfflineQueue.enqueue()/flush().
// This worker only: (a) wakes on the Background Sync `sync` event (tag
// "offline-queue-sync") where supported, and replays whatever is sitting
// in the same IndexedDB queue, removing each item only on a real 2xx.
// Browsers without Background Sync (Safari/iOS) never fire that event —
// for them OfflineQueue's own `online` listener + manual flush() is the
// entire fallback path, so this worker doing nothing there is expected,
// not a bug.
const CACHE = 'cth-shell-v3';
// Only the static offline page is precached. '/' is NOT precached: the layout
// renders the logged-in nav (account/log out) for authenticated users, so it is
// cached at runtime only when the response carries the guest marker.
const PRECACHE = ['/offline.html'];
const MAX_RUNTIME_ENTRIES = 60;

// Paths that must never be cached or intercepted (authenticated / stateful areas).
const DENY_PREFIXES = [
    '/admin', '/dashboard', '/exporter', '/account', '/messages', '/rfq', '/orders',
    '/login', '/logout', '/register', '/forgot-password', '/reset-password', '/password',
    '/email', '/security', '/settings', '/disputes', '/billing', '/payments',
    '/api', '/livewire', '/inspector', '/logistics/shipments', '/order-documents',
    '/documents', '/compliance-pack', '/certificates', '/demo', '/request-quote',
];
// Public pages that may be cached for offline reading (exact match or prefix + '/').
const PUBLIC_PREFIXES = [
    '/marketplace', '/companies', '/species', '/pricing', '/about', '/how-it-works',
    '/contact', '/mobile-app', '/knowledge', '/insights', '/terms', '/privacy', '/cookies',
    '/carbon-projects', '/made-in-cameroon', '/buy-cameroon-wood', '/verification',
];

function matchesPrefix(path, prefixes) {
    return prefixes.some((p) => path === p || path.startsWith(p + '/'));
}

function isDeniedPath(path) {
    return matchesPrefix(path, DENY_PREFIXES);
}

function isPublicPath(path) {
    return path === '/' || matchesPrefix(path, PUBLIC_PREFIXES);
}

// Pure check on the response headers/status (no body access).
function isCacheableResponse(resp) {
    if (!resp || !resp.ok || resp.status !== 200 || resp.type !== 'basic') return false;
    const cc = (resp.headers.get('Cache-Control') || '').toLowerCase();
    if (cc.includes('private') || cc.includes('no-store')) return false;
    // Set-Cookie is hidden from SW code (forbidden header): best-effort only; the guest marker check is the real guard.
    if (resp.headers.has('Set-Cookie')) return false;
    return true;
}

async function trimRuntimeCache(cache) {
    const keys = await cache.keys();
    const excess = keys.length - MAX_RUNTIME_ENTRIES;
    for (let i = 0; i < excess; i++) {
        await cache.delete(keys[i]); // oldest first (insertion order)
    }
}

async function cacheNavigation(req, resp) {
    if (!isCacheableResponse(resp)) return;
    const ct = resp.headers.get('Content-Type') || '';
    if (!ct.includes('text/html')) return;
    const body = await resp.clone().text();
    // Guest variant only: a logged-in render is personalised.
    if (!body.includes('name="cth-auth" content="guest"')) return;
    const cache = await caches.open(CACHE);
    await cache.put(req, resp.clone());
    await trimRuntimeCache(cache);
}

async function cacheAsset(req, resp) {
    if (!isCacheableResponse(resp)) return;
    const cache = await caches.open(CACHE);
    await cache.put(req, resp);
    await trimRuntimeCache(cache);
}

async function clearAllCaches() {
    const keys = await caches.keys();
    await Promise.all(keys.map((k) => caches.delete(k)));
    // Keep the offline fallback available after a logout.
    try { const c = await caches.open(CACHE); await c.addAll(PRECACHE); } catch (e) {}
}

const QUEUE_DB_NAME = 'cth-offline-queue';
const QUEUE_DB_VERSION = 1;
const QUEUE_STORE = 'requests';

function openQueueDb() {
    return new Promise((resolve, reject) => {
        const req = indexedDB.open(QUEUE_DB_NAME, QUEUE_DB_VERSION);
        req.onupgradeneeded = () => {
            const db = req.result;
            if (!db.objectStoreNames.contains(QUEUE_STORE)) {
                db.createObjectStore(QUEUE_STORE, { keyPath: 'id', autoIncrement: true });
            }
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
}

async function getQueuedItems() {
    const db = await openQueueDb();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(QUEUE_STORE, 'readonly');
        const req = tx.objectStore(QUEUE_STORE).getAll();
        req.onsuccess = () => resolve(req.result || []);
        req.onerror = () => reject(req.error);
    });
}

async function removeQueuedItem(id) {
    const db = await openQueueDb();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(QUEUE_STORE, 'readwrite');
        tx.objectStore(QUEUE_STORE).delete(id);
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
    });
}

async function notifyClients(message) {
    const clientsList = await self.clients.matchAll({ type: 'window' });
    clientsList.forEach((c) => c.postMessage(message));
}

async function replayQueue() {
    const items = await getQueuedItems();
    for (const item of items) {
        try {
            const headers = Object.assign({ 'Content-Type': 'application/json' }, item.headers || {});
            const resp = await fetch(item.url, {
                method: item.method || 'POST',
                headers,
                body: item.body != null ? JSON.stringify(item.body) : undefined,
                credentials: 'same-origin',
            });
            if (resp && resp.ok) {
                await removeQueuedItem(item.id);
                await notifyClients({ type: 'offline-queue-synced', id: item.id, url: item.url, method: item.method });
            }
            // Non-2xx: leave it queued, keep trying the rest.
        } catch (e) {
            // Offline again — stop, wait for the next sync/flush attempt.
            break;
        }
    }
}

// Background Sync (Chrome/Edge/Android). Safari/iOS never dispatch this —
// OfflineQueue's own online-listener fallback covers those browsers.
self.addEventListener('sync', (event) => {
    if (event.tag === 'offline-queue-sync') {
        event.waitUntil(replayQueue());
    }
});

// Manual fallback trigger from the page (works everywhere, including
// browsers without Background Sync): postMessage({ type: 'FLUSH_QUEUE' }).
self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'FLUSH_QUEUE') {
        event.waitUntil(replayQueue());
    }
    // Sent by the page on logout: drop every cached page so a later user on a
    // shared device cannot be served the previous session's HTML offline.
    if (event.data && (event.data === 'logout' || event.data.type === 'logout')) {
        event.waitUntil(clearAllCaches());
    }
});

self.addEventListener('install', (event) => {
    self.skipWaiting();
    event.waitUntil(caches.open(CACHE).then((c) => c.addAll(PRECACHE).catch(() => {})));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
    );
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== location.origin) return;

    // Never intercept authenticated / stateful areas.
    if (isDeniedPath(url.pathname)) return;

    // Page navigations: network-first; only public guest pages are stored.
    if (req.mode === 'navigate') {
        event.respondWith(
            fetch(req)
                .then((resp) => {
                    if (isPublicPath(url.pathname)) {
                        event.waitUntil(cacheNavigation(req, resp.clone()).catch(() => {}));
                    }
                    return resp;
                })
                .catch(() => Promise.resolve(isPublicPath(url.pathname) ? caches.match(req) : null).then((r) => r || caches.match('/offline.html')))
        );
        return;
    }

    // Static assets (built bundles, icons, fonts): cache-first.
    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/') || url.pathname.includes('/fonts')) {
        event.respondWith(
            caches.match(req).then((cached) => cached || fetch(req).then((resp) => {
                event.waitUntil(cacheAsset(req, resp.clone()).catch(() => {}));
                return resp;
            }))
        );
    }
});
