/*
 * Registrasi service worker + tombol "Pasang aplikasi".
 *
 * Tombol disembunyikan sampai browser memberi sinyal bisa dipasang
 * (`beforeinstallprompt`) atau saat dibuka di iOS, yang tidak punya event
 * tersebut sehingga perlu instruksi manual.
 */
const wadahPasang = () => document.querySelectorAll('[data-pwa-install-wrap]');
const hintIos = () => document.querySelectorAll('[data-pwa-ios-hint]');
const tombolPasang = () => document.querySelectorAll('[data-pwa-install]');

let promptPasang = null;

function sedangTerpasang() {
    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        window.navigator.standalone === true
    );
}

function perangkatIos() {
    return (
        /iphone|ipad|ipod/i.test(window.navigator.userAgent) ||
        (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1)
    );
}

function tampilkanTombolPasang() {
    if (sedangTerpasang()) {
        return;
    }

    wadahPasang().forEach((el) => el.classList.remove('hidden'));
}

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    promptPasang = event;
    tampilkanTombolPasang();
});

window.addEventListener('appinstalled', () => {
    promptPasang = null;
    wadahPasang().forEach((el) => el.classList.add('hidden'));
    hintIos().forEach((el) => el.classList.add('hidden'));
});

document.addEventListener('click', async (event) => {
    const tombol = event.target.closest('[data-pwa-install]');

    if (!tombol) {
        return;
    }

    if (promptPasang !== null) {
        promptPasang.prompt();
        await promptPasang.userChoice;
        promptPasang = null;
        wadahPasang().forEach((el) => el.classList.add('hidden'));

        return;
    }

    if (perangkatIos()) {
        hintIos().forEach((el) => el.classList.toggle('hidden'));
    }
});

if (!sedangTerpasang() && perangkatIos()) {
    tampilkanTombolPasang();
}

if ('serviceWorker' in window.navigator) {
    window.addEventListener('load', () => {
        window.navigator.serviceWorker.register('/sw.js').catch(() => {
            // Offline tidak wajib; aplikasi tetap berjalan tanpa service worker.
        });
    });
}
