/*
 * Service worker Esensi.
 *
 * Tujuan: aplikasi tetap terbuka saat sinyal putus (halaman offline) dan aset
 * statis tidak diunduh ulang. HALAMAN TER-AUTH TIDAK PERNAH DI-CACHE — hanya
 * aset publik di daftar putih supaya data pribadi tidak tertinggal di perangkat
 * bersama.
 */
const VERSI = 'esensi-v1';
const CACHE_ASET = `${VERSI}-aset`;
const CACHE_OFFLINE = `${VERSI}-offline`;

const ASET_AWAL = [
    '/offline.html',
    '/site.webmanifest',
    '/android-chrome-192x192.png',
    '/apple-touch-icon.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE_OFFLINE)
            .then((cache) => cache.addAll(ASET_AWAL))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((key) => !key.startsWith(VERSI))
                        .map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

/**
 * Hanya aset publik yang boleh masuk cache. Route pegawai/admin, foto
 * presensi, dan lampiran sengaja tidak cocok dengan pola ini.
 */
function bolehDiCache(url) {
    return (
        url.pathname.startsWith('/build/') ||
        url.pathname.startsWith('/images/') ||
        /^\/(favicon|android-chrome|apple-touch-icon|site\.webmanifest)/.test(url.pathname)
    );
}

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    // Navigasi: selalu ambil dari jaringan; bila gagal tampilkan halaman offline.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match('/offline.html')));
        return;
    }

    if (!bolehDiCache(url)) {
        return;
    }

    // Aset statis: cache dulu, unduh dan simpan bila belum ada.
    event.respondWith(
        caches.match(request).then(
            (tersimpan) =>
                tersimpan ||
                fetch(request).then((response) => {
                    if (response.ok) {
                        const salinan = response.clone();
                        caches.open(CACHE_ASET).then((cache) => cache.put(request, salinan));
                    }

                    return response;
                }),
        ),
    );
});
