// Native app-shell behaviors for the Cameroon Timber Hub PWA.

// 0. Generic offline-write queue (blueprint §45-46). Exposes window.OfflineQueue
//    for feature modules; see resources/js/offline-queue.js for the public API.
import './offline-queue.js';

// 1. Service worker (PWA install + offline).
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

// 1b. Logout: tell the service worker to drop every cached page so offline copies
//     from this session are gone for the next user of a shared device.
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    let path = '';
    try { path = new URL(form.action, location.href).pathname; } catch (_) { return; }
    if (path !== '/logout') return;
    if ('serviceWorker' in navigator && navigator.serviceWorker.controller) {
        navigator.serviceWorker.controller.postMessage('logout');
    }
    if (window.caches) { caches.keys().then((ks) => ks.forEach((k) => caches.delete(k))).catch(() => {}); }
}, true);

// 2. Install-to-home-screen prompt.
//    Dismissal is remembered for 14 days (localStorage; storage errors ignored).
const INSTALL_SNOOZE_KEY = 'pwa-install-dismissed-at';
const INSTALL_SNOOZE_MS = 14 * 24 * 60 * 60 * 1000;
const installSnoozed = () => {
    try {
        const at = parseInt(localStorage.getItem(INSTALL_SNOOZE_KEY) || '', 10);
        return Number.isFinite(at) && Date.now() - at < INSTALL_SNOOZE_MS;
    } catch (_) { return false; }
};
window.__dismissInstall = () => {
    try { localStorage.setItem(INSTALL_SNOOZE_KEY, String(Date.now())); } catch (_) {}
};

let deferredPrompt = null;
window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    if (!installSnoozed()) window.dispatchEvent(new CustomEvent('pwa-installable'));
});
window.__installPwa = async () => {
    if (!deferredPrompt) return;
    deferredPrompt.prompt();
    await deferredPrompt.userChoice.catch(() => {});
    deferredPrompt = null;
    window.__dismissInstall();
};

// iOS Safari never fires beforeinstallprompt: show a manual hint (not when already installed).
(() => {
    const ua = navigator.userAgent || '';
    const isIos = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isSafari = /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);
    const standalone = window.navigator.standalone === true || window.matchMedia('(display-mode: standalone)').matches;
    if (!isIos || !isSafari || standalone || installSnoozed()) return;
    window.addEventListener('load', () => setTimeout(() => window.dispatchEvent(new CustomEvent('pwa-ios-hint')), 3000));
})();

// 3. SPA navigation: intercept internal <a> clicks and route through Livewire's
//    navigate (instant, no full reload) when available.
document.addEventListener('click', (e) => {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const a = e.target.closest('a');
    if (!a) return;

    const href = a.getAttribute('href');
    if (!href || a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-native-ignore')) return;
    if (href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:')) return;

    let url;
    try { url = new URL(href, location.href); } catch { return; }
    if (url.origin !== location.origin) return;
    // Let the authenticated panels do real navigations.
    if (url.pathname.startsWith('/admin') || url.pathname.startsWith('/dashboard')) return;

    if (window.Livewire && typeof window.Livewire.navigate === 'function') {
        e.preventDefault();
        window.Livewire.navigate(url.href);
    }
});

// 4. Re-trigger the page enter transition + reset scroll on each navigation.
document.addEventListener('livewire:navigated', () => {
    const main = document.getElementById('app-main');
    if (main) {
        main.classList.remove('app-page');
        void main.offsetWidth; // force reflow so the animation replays
        main.classList.add('app-page');
    }
    window.scrollTo({ top: 0 });
    // Keep the status-bar tint in sync after an SPA navigation re-renders <head>.
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', document.documentElement.classList.contains('dark') ? '#14130f' : '#07533D');
});

// 5. Swipe from the left edge to go back (native gesture).
(() => {
    let startX = 0, startY = 0, tracking = false;
    window.addEventListener('touchstart', (e) => {
        const t = e.touches[0];
        if (t.clientX <= 24) { tracking = true; startX = t.clientX; startY = t.clientY; }
    }, { passive: true });
    window.addEventListener('touchend', (e) => {
        if (!tracking) return;
        tracking = false;
        const t = e.changedTouches[0];
        if (t.clientX - startX > 80 && Math.abs(t.clientY - startY) < 60) {
            history.back();
        }
    }, { passive: true });
})();

// 6. Pull-to-refresh at the top of the page.
(() => {
    const indicator = () => document.getElementById('pull-indicator');
    let startY = 0, pulling = false;
    window.addEventListener('touchstart', (e) => {
        if (window.scrollY <= 0) { startY = e.touches[0].clientY; pulling = true; }
    }, { passive: true });
    window.addEventListener('touchmove', (e) => {
        if (!pulling) return;
        const dy = e.touches[0].clientY - startY;
        const ind = indicator();
        if (dy > 0 && window.scrollY <= 0 && ind) {
            ind.style.opacity = Math.min(1, dy / 90);
            ind.style.transform = `translateY(${Math.min(dy / 2, 56)}px)`;
        }
    }, { passive: true });
    window.addEventListener('touchend', (e) => {
        if (!pulling) return;
        pulling = false;
        const dy = e.changedTouches[0].clientY - startY;
        const ind = indicator();
        if (ind) { ind.style.opacity = ''; ind.style.transform = ''; }
        if (dy > 100 && window.scrollY <= 0) {
            if (window.Livewire && typeof window.Livewire.navigate === 'function') {
                window.Livewire.navigate(location.href);
            } else {
                location.reload();
            }
        }
    }, { passive: true });
})();

// 7. Theme toggle (light / dark). The pre-paint boot script in the layout <head>
//    has already applied the initial `.dark` class from localStorage or the OS.
window.__toggleTheme = () => {
    const root = document.documentElement;
    const dark = !root.classList.contains('dark');
    root.classList.toggle('dark', dark);
    try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (e) {}
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', dark ? '#14130f' : '#07533D');
    window.dispatchEvent(new CustomEvent('theme-changed', { detail: { dark } }));
};

// Follow the OS until the user makes an explicit choice.
window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (e) => {
    try { if (localStorage.getItem('theme')) return; } catch (_) {}
    document.documentElement.classList.toggle('dark', e.matches);
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', e.matches ? '#14130f' : '#07533D');
});
