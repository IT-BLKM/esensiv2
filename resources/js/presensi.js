import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

/*
 * Halaman presensi (#31) + penyimpanan ke server (#32).
 *
 * Urutan kerja:
 * 1. Model deteksi wajah dimuat dari public/models sejak halaman dibuka.
 * 2. Kamera diminta otomatis saat halaman dibuka bila absen tersedia (#170).
 *    Tombol "Nyalakan kamera" tetap ada sebagai fallback bila izin ditolak
 *    atau browser memblokir permintaan otomatis.
 * 3. Lokasi diambil otomatis saat halaman dibuka, dengan tombol minta izin
 *    sebagai fallback.
 * 4. Tombol absen hanya aktif bila shift ada, kamera siap, lokasi siap, dan
 *    wajah terdeteksi. Bila model gagal dimuat atau melewati batas waktu,
 *    absen tetap bisa dilakukan (fallback issue #35) dengan pesan yang jelas.
 * 5. Hasil akhir presensi (sukses/gagal) tampil sebagai overlay menonjol
 *    (#158) agar pegawai tahu status absen dan penyebab kegagalannya.
 * 6. Absen pulang sebelum jam pulang dan setelah batas akhir (target +
 *    60 menit, #159) sama-sama meminta konfirmasi dulu; yang kedua
 *    memberi peringatan PSW4.
 * 7. Shift WFH (#160): status radius berbunyi "radius tidak berlaku";
 *    lokasi tetap diminta agar tombol absen bisa aktif dan koordinat
 *    tetap tercatat untuk riwayat.
 * 8. Absen pulang ulang (penggantian keterlambatan): setelah berhasil,
 *    URL dibersihkan agar halaman menampilkan status terbaru, bukan
 *    otomatis membuka kamera lagi.
 *
 * Model: `tiny_face_detector` dari @vladmandic/face-api, disalin ke
 * public/models agar tidak bergantung CDN saat runtime.
 *
 * Penyimpanan ke server ditangani `presensi.store` (StorePresensiAction,
 * issue #32). Bila server menerima, halaman dimuat ulang agar status
 * masuk/keluar ikut berubah.
 */

const BATAS_MUAT_MODEL_MS = 10000;

const root = document.getElementById('halaman-presensi');

if (root) {
    mulaiPresensi(root);
}

function mulaiPresensi(root) {
    const bisaAbsen = root.dataset.bisaAbsen === '1';
    const wfh = root.dataset.wfh === '1';
    const daftarKantor = (() => {
        try {
            const data = JSON.parse(root.dataset.kantor ?? '[]');

            return Array.isArray(data) ? data : [];
        } catch {
            return [];
        }
    })();

    const video = document.getElementById('video-presensi');
    const placeholder = document.getElementById('placeholder-kamera');
    const tombolKamera = document.getElementById('tombol-kamera');
    const petunjukKamera = document.getElementById('petunjuk-kamera');
    const tombolMuatModel = document.getElementById('tombol-muat-model');
    const wadahMuatModel = document.getElementById('wadah-muat-model');
    const statusWajah = document.getElementById('status-wajah');
    const pesanKamera = document.getElementById('pesan-kamera');
    const pesanModel = document.getElementById('pesan-model');
    const tombolLokasi = document.getElementById('tombol-lokasi');
    const pesanLokasi = document.getElementById('pesan-lokasi');
    const petaEl = document.getElementById('peta-presensi');
    const teksKoordinat = document.getElementById('teks-koordinat');
    const teksJarak = document.getElementById('teks-jarak');
    const teksAkurasi = document.getElementById('teks-akurasi');
    const teksRadius = document.getElementById('teks-radius');
    const form = document.getElementById('form-presensi');
    const tombolAbsen = document.getElementById('tombol-absen');
    const alasanTombol = document.getElementById('alasan-tombol');
    const pesanPresensi = document.getElementById('pesan-presensi');
    const inputFoto = document.getElementById('input-foto');
    const inputKoordinat = document.getElementById('input-koordinat');
    const inputAkurasi = document.getElementById('input-akurasi');
    const inputJenis = document.getElementById('input-jenis');
    const inputKonfirmasiPulangCepat = document.getElementById('input-konfirmasi-pulang-cepat');
    const overlay = document.getElementById('overlay-presensi');
    const overlayJudul = document.getElementById('overlay-presensi-judul');
    const overlayPesan = document.getElementById('overlay-presensi-pesan');
    const overlayIkonSukses = document.getElementById('overlay-presensi-ikon-sukses');
    const overlayIkonGagal = document.getElementById('overlay-presensi-ikon-gagal');
    const overlayTutup = document.getElementById('overlay-presensi-tutup');
    const overlayEkinerja = document.getElementById('overlay-presensi-ekinerja');
    const overlayEkinerjaBuka = document.getElementById('overlay-presensi-ekinerja-buka');
    const overlayEkinerjaNanti = document.getElementById('overlay-presensi-ekinerja-nanti');

    const state = {
        faceapi: null,
        modelSiap: false,
        modelGagal: false,
        kameraSiap: false,
        kameraDiminta: false,
        wajahTerdeteksi: false,
        lokasiSiap: false,
        koordinat: null,
        akurasi: null,
        peta: null,
        penanda: null,
        lingkaranAkurasi: null,
        deteksiTimer: null,
        galatDeteksi: 0,
        sibuk: false,
        timerReload: null,
        reloadSetelahTutup: false,
    };

    function tampilkan(el, teks) {
        if (!el) {
            return;
        }

        el.textContent = teks;
        el.classList.remove('hidden');
    }

    function sembunyikan(el) {
        el?.classList.add('hidden');
    }

    /*
     * Hasil presensi (#158): tampil sebagai overlay menonjol di tengah layar
     * agar pegawai tahu absen berhasil atau gagal dan apa penyebabnya.
     * Alert inline di bawah tombol tetap diisi sebagai cadangan.
     */
    function tampilkanOverlay(hasil, pesan) {
        if (!overlay) {
            return;
        }

        const sukses = hasil === 'sukses';

        overlayIkonSukses?.classList.toggle('hidden', !sukses);
        overlayIkonGagal?.classList.toggle('hidden', sukses);
        overlayEkinerja?.classList.toggle(
            'hidden',
            !(sukses && inputJenis?.value === 'keluar'),
        );

        if (overlayJudul) {
            const pulangUlang = root.dataset.pulangUlang === '1';

            overlayJudul.textContent = sukses
                ? (inputJenis?.value === 'keluar'
                    ? (pulangUlang ? 'Absen pulang ulang berhasil' : 'Absen pulang berhasil')
                    : 'Absen masuk berhasil')
                : 'Absen belum berhasil';
            overlayJudul.className = 'text-base font-semibold '.concat(sukses ? 'text-green-700' : 'text-red-700');
        }

        if (overlayPesan) {
            overlayPesan.textContent = pesan;
            overlayPesan.className = 'mt-1 text-sm '.concat(sukses ? 'text-gray-600' : 'text-red-800');
        }

        overlay.classList.remove('hidden');
        overlay.classList.add('flex');
        overlayTutup?.focus();
    }

    function tutupOverlay() {
        /*
         * Pada hasil sukses halaman menunggu reload; menutup lebih awal
         * langsung memuat ulang supaya status masuk/keluar ikut berubah.
         */
        if (state.timerReload !== null || state.reloadSetelahTutup) {
            if (state.timerReload !== null) {
                window.clearTimeout(state.timerReload);
                state.timerReload = null;
            }

            window.location.reload();

            return;
        }

        overlay?.classList.add('hidden');
        overlay?.classList.remove('flex');
        tombolAbsen?.focus();
    }

    function laporPresensi(hasil, pesan) {
        tampilkan(pesanPresensi, pesan);
        tampilkanOverlay(hasil, pesan);
    }

    /*
     * Jam kantor bisa berbeda dengan zona waktu browser. Bandingkan "HH:MM"
     * pada zona waktu kantor agar konfirmasi pulang cepat tidak salah waktu.
     */
    function jamSekarangDiZona() {
        try {
            return new Intl.DateTimeFormat('en-GB', {
                timeZone: root.dataset.zonaWaktu || 'Asia/Jakarta',
                hour: '2-digit',
                minute: '2-digit',
                hour12: false,
            }).format(new Date());
        } catch (error) {
            return '';
        }
    }

    function perluKonfirmasiPulangCepat() {
        const jamPulang = root.dataset.jamPulang;

        if (!jamPulang || inputJenis?.value !== 'keluar') {
            return false;
        }

        const sekarang = jamSekarangDiZona();

        return sekarang !== '' && sekarang < jamPulang;
    }

    /*
     * Absen pulang melewati batas akhir (target pulang + 60 menit, #159)
     * tercatat PSW4 — potongan tertinggi. Konfirmasi ini memakai nilai
     * `data-batas-awal-pulang` yang dihitung server agar aturannya sama.
     */
    function perluKonfirmasiPulangLewatBatas() {
        const batas = root.dataset.batasAwalPulang;

        if (!batas || inputJenis?.value !== 'keluar') {
            return false;
        }

        const sekarang = jamSekarangDiZona();

        return sekarang !== '' && sekarang > batas;
    }

    function perbaruiStatusWajah() {
        if (!statusWajah) {
            return;
        }

        if (!state.kameraSiap) {
            statusWajah.textContent = 'Kamera belum aktif.';

            return;
        }

        if (!state.modelSiap && !state.modelGagal) {
            statusWajah.textContent = 'Memuat model deteksi wajah...';

            return;
        }

        if (state.modelGagal) {
            statusWajah.textContent = 'Deteksi wajah gagal dimuat. Tekan "Muat ulang model wajah".';

            return;
        }

        statusWajah.textContent = state.wajahTerdeteksi
            ? 'Wajah terdeteksi.'
            : 'Arahkan wajah ke kamera.';
    }

    function perbaruiTombol() {
        if (!tombolAbsen) {
            return;
        }

        if (!bisaAbsen) {
            tombolAbsen.disabled = true;

            return;
        }

        const wajahSiap = state.modelSiap && state.wajahTerdeteksi;
        const alasan = [];

        if (!state.kameraSiap) {
            alasan.push('nyalakan kamera');
        }

        if (!state.lokasiSiap) {
            alasan.push('ambil lokasi');
        }

        if (!wajahSiap) {
            alasan.push(state.modelGagal ? 'muat ulang model wajah' : 'hadapkan wajah sampai terdeteksi');
        }

        const siap = alasan.length === 0;

        tombolAbsen.disabled = !siap;

        if (alasanTombol) {
            alasanTombol.textContent = siap
                ? 'Semua siap. Tekan tombol untuk mengirim presensi.'
                : 'Lengkapi dulu: '.concat(alasan.join(', ')).concat('.');
        }
    }

    function denganBatasWaktu(janji, milidetik) {
        return new Promise((selesai, gagal) => {
            const timer = window.setTimeout(
                () => gagal(new Error('Waktu memuat model deteksi wajah habis.')),
                milidetik,
            );

            janji.then(
                (hasil) => {
                    window.clearTimeout(timer);
                    selesai(hasil);
                },
                (error) => {
                    window.clearTimeout(timer);
                    gagal(error);
                },
            );
        });
    }

    async function muatModel() {
        try {
            const faceapi = await denganBatasWaktu(
                import('@vladmandic/face-api'),
                BATAS_MUAT_MODEL_MS,
            );

            await denganBatasWaktu(
                faceapi.nets.tinyFaceDetector.loadFromUri(root.dataset.modelsUrl),
                BATAS_MUAT_MODEL_MS,
            );

            state.faceapi = faceapi;
            state.modelSiap = true;
            state.modelGagal = false;
            pesanModel?.classList.add('hidden');
            wadahMuatModel?.classList.add('hidden');
        } catch (error) {
            state.modelGagal = true;
            pesanModel?.classList.remove('hidden');
            wadahMuatModel?.classList.remove('hidden');
        }

        perbaruiStatusWajah();
        perbaruiTombol();
    }

    function pesanKameraGagal(error, streamAktif = false) {
        if (error?.name === 'NotAllowedError' && streamAktif) {
            return 'Browser memblokir pemutaran kamera otomatis. Tekan "Nyalakan kamera" untuk mencoba lagi.';
        }

        if (error?.name === 'NotAllowedError') {
            return 'Izin kamera ditolak. Izinkan akses kamera di pengaturan browser lalu muat ulang halaman.';
        }

        if (error?.name === 'NotFoundError') {
            return 'Kamera tidak ditemukan. Pastikan perangkat memiliki kamera yang aktif.';
        }

        if (error?.name === 'NotReadableError') {
            return 'Kamera sedang dipakai aplikasi lain. Tutup aplikasi tersebut lalu coba lagi.';
        }

        return 'Kamera tidak bisa dinyalakan. Periksa izin browser lalu coba lagi.';
    }

    async function nyalakanKamera() {
        if (state.kameraSiap || state.kameraDiminta) {
            return;
        }

        if (!navigator.mediaDevices?.getUserMedia) {
            tampilkan(pesanKamera, 'Browser ini tidak mendukung akses kamera.');

            return;
        }

        let stream = null;

        state.kameraDiminta = true;
        tombolKamera.disabled = true;
        tombolKamera.textContent = 'Menyalakan kamera...';

        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: {
                    facingMode: 'user',
                    width: { ideal: 1280 },
                    height: { ideal: 720 },
                },
                audio: false,
            });

            video.srcObject = stream;
            await video.play();

            state.kameraSiap = true;
            placeholder?.classList.add('hidden');
            tombolKamera.classList.add('hidden');
            petunjukKamera?.classList.add('hidden');
            sembunyikan(pesanKamera);
            perbaruiStatusWajah();
            perbaruiTombol();
            jadwalkanDeteksi();
        } catch (error) {
            /*
             * Bila getUserMedia berhasil tetapi video.play() diblokir (mis.
             * kebijakan autoplay), stream harus dihentikan agar kamera tidak
             * menyala diam-diam dan percobaan berikutnya bersih.
             */
            stream?.getTracks().forEach((track) => track.stop());

            if (video) {
                video.srcObject = null;
            }

            state.kameraDiminta = false;
            tombolKamera.disabled = false;
            tombolKamera.textContent = 'Nyalakan kamera';
            tombolKamera.classList.remove('hidden');
            tampilkan(pesanKamera, pesanKameraGagal(error, stream !== null));
        }
    }

    function jadwalkanDeteksi() {
        if (state.deteksiTimer) {
            window.clearTimeout(state.deteksiTimer);
        }

        state.deteksiTimer = window.setTimeout(deteksiWajah, 600);
    }

    async function deteksiWajah() {
        if (state.modelGagal) {
            return;
        }

        if (!state.modelSiap || !state.kameraSiap || !state.faceapi || document.hidden) {
            jadwalkanDeteksi();

            return;
        }

        try {
            if (video.readyState >= 2 && video.videoWidth > 0) {
                const hasil = await state.faceapi.detectSingleFace(
                    video,
                    new state.faceapi.TinyFaceDetectorOptions({ inputSize: 224, scoreThreshold: 0.5 }),
                );
                const terdeteksi = Boolean(hasil);

                state.galatDeteksi = 0;

                if (terdeteksi !== state.wajahTerdeteksi) {
                    state.wajahTerdeteksi = terdeteksi;
                    perbaruiStatusWajah();
                    perbaruiTombol();
                }
            }
        } catch (error) {
            /*
             * Error sesaat (mis. video belum siap) diabaikan. Bila terus
             * berulang, deteksi dianggap tidak tersedia agar tombol absen tidak
             * terkunci selamanya — fallback issue #35.
             */
            state.galatDeteksi++;

            if (state.galatDeteksi >= 5) {
                state.modelGagal = true;
                state.wajahTerdeteksi = false;
                pesanModel?.classList.remove('hidden');
                wadahMuatModel?.classList.remove('hidden');
                perbaruiStatusWajah();
                perbaruiTombol();

                return;
            }
        }

        jadwalkanDeteksi();
    }

    function jarakMeter(lokasi, tujuan) {
        const radiusBumi = 6371000;
        const rad = (derajat) => (derajat * Math.PI) / 180;
        const dLat = rad(tujuan.latitude - lokasi.latitude);
        const dLng = rad(tujuan.longitude - lokasi.longitude);
        const a = Math.sin(dLat / 2) ** 2
            + Math.cos(rad(lokasi.latitude)) * Math.cos(rad(tujuan.latitude)) * Math.sin(dLng / 2) ** 2;

        return 2 * radiusBumi * Math.asin(Math.sqrt(a));
    }

    function formatJarak(meter) {
        return meter >= 1000
            ? `${(meter / 1000).toFixed(2)} km`
            : `${Math.round(meter)} m`;
    }

    function kantorTerdekat(lokasi) {
        return daftarKantor.reduce((terbaik, item) => {
            const jarak = jarakMeter(lokasi, item);

            return terbaik === null || jarak < terbaik.jarak ? { ...item, jarak } : terbaik;
        }, null);
    }

    function gambarPeta() {
        if (!state.koordinat || !petaEl) {
            return;
        }

        try {
            if (!state.peta) {
                const pusat = kantorTerdekat(state.koordinat) ?? daftarKantor[0];

                if (!pusat) {
                    return;
                }

                state.peta = L.map(petaEl, { scrollWheelZoom: false }).setView(
                    [pusat.latitude, pusat.longitude],
                    16,
                );

                L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
                }).addTo(state.peta);

                daftarKantor.forEach((item) => {
                    L.circle([item.latitude, item.longitude], {
                        radius: item.radius,
                        className: 'peta-radius-kantor',
                    }).addTo(state.peta).bindTooltip(item.nama ?? 'Kantor');
                });
            }

            if (state.penanda) {
                state.penanda.setLatLng([state.koordinat.latitude, state.koordinat.longitude]);
            } else {
                state.penanda = L.circleMarker(
                    [state.koordinat.latitude, state.koordinat.longitude],
                    { radius: 8, className: 'peta-lokasi-pegawai' },
                ).addTo(state.peta);
            }

            if (state.lingkaranAkurasi) {
                state.lingkaranAkurasi.setLatLng([state.koordinat.latitude, state.koordinat.longitude]);
                state.lingkaranAkurasi.setRadius(state.akurasi ?? 0);
            } else {
                state.lingkaranAkurasi = L.circle(
                    [state.koordinat.latitude, state.koordinat.longitude],
                    { radius: state.akurasi ?? 0, className: 'peta-akurasi-pegawai' },
                ).addTo(state.peta);
            }

            const pusat = kantorTerdekat(state.koordinat) ?? daftarKantor[0];

            if (pusat) {
                state.peta.fitBounds(
                    L.latLngBounds([
                        [pusat.latitude, pusat.longitude],
                        [state.koordinat.latitude, state.koordinat.longitude],
                    ]),
                    { padding: [24, 24], maxZoom: 18 },
                );
            }
        } catch (error) {
            petaEl.classList.add('hidden');
            tampilkan(pesanLokasi, 'Peta tidak bisa dimuat. Indikator teks tetap tersedia.');
        }
    }

    function pesanLokasiGagal(error) {
        if (error?.code === error?.PERMISSION_DENIED) {
            return 'Izin lokasi ditolak. Izinkan akses lokasi untuk melanjutkan presensi.';
        }

        if (error?.code === error?.POSITION_UNAVAILABLE) {
            return 'Lokasi tidak tersedia. Pastikan GPS aktif lalu coba lagi.';
        }

        if (error?.code === error?.TIMEOUT) {
            return 'Pengambilan lokasi terlalu lama. Coba lagi di area dengan sinyal lebih baik.';
        }

        return 'Lokasi tidak bisa diambil. Periksa izin lokasi lalu coba lagi.';
    }

    function ambilLokasi() {
        if (!navigator.geolocation) {
            tampilkan(pesanLokasi, 'Browser ini tidak mendukung geolokasi.');

            return;
        }

        tombolLokasi.disabled = true;
        tombolLokasi.textContent = 'Mengambil lokasi...';

        navigator.geolocation.getCurrentPosition(
            (posisi) => {
                state.koordinat = {
                    latitude: posisi.coords.latitude,
                    longitude: posisi.coords.longitude,
                };
                state.akurasi = posisi.coords.accuracy;
                state.lokasiSiap = true;

                const terdekat = kantorTerdekat(state.koordinat);
                const jarak = terdekat?.jarak ?? 0;
                const dalamRadius = terdekat !== null && jarak <= terdekat.radius;

                if (teksKoordinat) {
                    teksKoordinat.textContent = `${state.koordinat.latitude.toFixed(6)}, ${state.koordinat.longitude.toFixed(6)}`;
                }

                if (teksJarak) {
                    teksJarak.textContent = terdekat
                        ? `${formatJarak(jarak)} (radius ${formatJarak(terdekat.radius)})`
                        : 'Lokasi kantor belum diatur';
                }

                if (teksAkurasi) {
                    teksAkurasi.textContent = `±${Math.round(state.akurasi)} m`;
                }

                if (teksRadius) {
                    /*
                     * Shift WFH (#160): radius kantor tidak berlaku, tapi
                     * lokasi tetap diminta agar tombol absen bisa aktif
                     * dan koordinat tetap tercatat untuk riwayat.
                     */
                    teksRadius.textContent = wfh
                        ? 'Shift WFH — radius tidak berlaku'
                        : (dalamRadius ? 'Di dalam radius kantor' : 'Di luar radius kantor');
                }

                inputKoordinat.value = `${state.koordinat.latitude},${state.koordinat.longitude}`;
                inputAkurasi.value = String(Math.round(state.akurasi));

                sembunyikan(pesanLokasi);
                gambarPeta();
                perbaruiTombol();

                tombolLokasi.disabled = false;
                tombolLokasi.textContent = 'Perbarui lokasi';
            },
            (error) => {
                tampilkan(pesanLokasi, pesanLokasiGagal(error));
                tombolLokasi.disabled = false;
                tombolLokasi.textContent = 'Minta izin lokasi';
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
        );
    }

    function ambilFoto() {
        if (!state.kameraSiap || video.videoWidth === 0) {
            return null;
        }

        const kanvas = document.createElement('canvas');
        kanvas.width = video.videoWidth;
        kanvas.height = video.videoHeight;

        const konteks = kanvas.getContext('2d');
        konteks.drawImage(video, 0, 0, kanvas.width, kanvas.height);

        return kanvas.toDataURL('image/jpeg', 0.85);
    }

    async function kirimPresensi(event) {
        event.preventDefault();

        if (!bisaAbsen || state.sibuk) {
            return;
        }

        if (!state.modelSiap || !state.wajahTerdeteksi) {
            laporPresensi('gagal', 'Wajah wajib terdeteksi sebelum absen. Arahkan wajah ke kamera lalu coba lagi.');

            return;
        }

        if (!state.lokasiSiap) {
            laporPresensi('gagal', 'Lokasi belum didapat. Tekan "Minta izin lokasi" lalu coba lagi.');

            return;
        }

        if (inputKonfirmasiPulangCepat) {
            inputKonfirmasiPulangCepat.value = '0';
        }

        if (perluKonfirmasiPulangCepat()) {
            const jamPulang = root.dataset.jamPulang;
            const yakin = window.confirm(
                `Sekarang ${jamSekarangDiZona()}, sedangkan jam pulang shift ${jamPulang}. `
                + 'Jika tetap absen pulang sekarang, presensi tercatat pulang lebih awal '
                + 'dan dapat dikenakan potongan PSW. Lanjutkan?',
            );

            if (!yakin) {
                return;
            }

            if (inputKonfirmasiPulangCepat) {
                inputKonfirmasiPulangCepat.value = '1';
            }
        } else if (perluKonfirmasiPulangLewatBatas()) {
            const batas = root.dataset.batasAwalPulang;
            const yakin = window.confirm(
                `Sekarang ${jamSekarangDiZona()}, melewati batas akhir absen pulang ${batas}. `
                + 'Absen pulang setelah batas ini tercatat PSW4 dan terkena potongan tertinggi. '
                + 'Lanjutkan?',
            );

            if (!yakin) {
                return;
            }
        }

        const foto = ambilFoto();

        if (foto === null) {
            laporPresensi('gagal', 'Foto belum bisa diambil. Pastikan kamera menyala lalu coba lagi.');

            return;
        }

        inputFoto.value = foto;
        state.sibuk = true;
        tombolAbsen.disabled = true;

        try {
            const jawaban = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            const hasil = await jawaban.json().catch(() => ({}));
            const kesalahanValidasi = hasil.errors
                ? Object.values(hasil.errors).flat()[0]
                : null;

            const sukses = jawaban.ok;
            const pesan = kesalahanValidasi
                ?? hasil.message
                ?? (sukses
                    ? 'Presensi berhasil dicatat.'
                    : 'Presensi belum bisa diproses. Coba lagi beberapa saat lagi.');

            laporPresensi(sukses ? 'sukses' : 'gagal', pesan);

            if (sukses) {
                if (inputJenis?.value === 'keluar') {
                    /*
                     * Setelah absen pulang, tunggu pegawai memilih portal
                     * e-Kinerja; halaman disegarkan saat overlay ditutup.
                     * Absen pulang ulang kembali ke URL presensi biasa agar
                     * kamera tidak otomatis aktif lagi saat status dibaca.
                     */
                    if (root.dataset.pulangUlang === '1' && root.dataset.presensiUrl) {
                        window.history.replaceState({}, '', root.dataset.presensiUrl);
                    }

                    state.reloadSetelahTutup = true;
                } else {
                    state.timerReload = window.setTimeout(() => window.location.reload(), 2000);
                }
            }
        } catch (error) {
            laporPresensi('gagal', 'Tidak bisa menghubungi server. Periksa koneksi lalu coba lagi.');
        } finally {
            state.sibuk = false;
            perbaruiTombol();
        }
    }

    tombolKamera?.addEventListener('click', nyalakanKamera);
    tombolLokasi?.addEventListener('click', ambilLokasi);
    tombolMuatModel?.addEventListener('click', muatModel);
    form?.addEventListener('submit', kirimPresensi);
    overlayTutup?.addEventListener('click', tutupOverlay);
    overlayEkinerjaNanti?.addEventListener('click', () => window.location.reload());
    overlayEkinerjaBuka?.addEventListener('click', () => {
        // Biarkan tab e-Kinerja terbuka lebih dulu, lalu segarkan halaman ini.
        window.setTimeout(() => window.location.reload(), 300);
    });

    window.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && overlay && !overlay.classList.contains('hidden')) {
            tutupOverlay();
        }
    });

    window.addEventListener('pagehide', () => {
        if (state.deteksiTimer) {
            window.clearTimeout(state.deteksiTimer);
        }

        video?.srcObject?.getTracks().forEach((track) => track.stop());
    });

    muatModel();
    perbaruiTombol();

    if (bisaAbsen) {
        /*
         * #170: kamera dan lokasi diminta otomatis saat halaman dibuka.
         * Tombol "Nyalakan kamera" tetap tampil sebagai fallback bila izin
         * ditolak atau browser memblokir permintaan otomatis.
         */
        nyalakanKamera();
        ambilLokasi();
    }
}
