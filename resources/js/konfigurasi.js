/*
 * Halaman Konfigurasi admin.
 *
 * 1. Editor kelompok berbentuk chip: tambah lewat Enter/koma/tombol, hapus
 *    lewat tanda silang. Nilai tetap dikirim melalui input teks bernama, jadi
 *    validasi server tidak berubah dan halaman tetap bisa dipakai tanpa JS.
 * 2. Alat bantu penugasan kelompok WFH: cari pegawai, filter kelompok, pilih
 *    semua yang tampil, dan penghitung pegawai terpilih.
 */

function bacaDaftarKelompok(nilai) {
    return String(nilai ?? '')
        .split(',')
        .map((kode) => kode.trim().toUpperCase())
        .filter((kode) => kode !== '');
}

function inisialisasiEditorKelompok(root) {
    const nilai = root.querySelector('[data-nilai]');
    const input = root.querySelector('[data-kode-input]');
    const tombolTambah = root.querySelector('[data-tambah]');
    const daftarChip = root.querySelector('[data-chip-list]');
    const template = root.querySelector('[data-chip-template]');
    const pesan = root.querySelector('[data-pesan]');

    if (!nilai || !input || !tombolTambah || !daftarChip || !template) {
        return;
    }

    let pemakaian = {};

    try {
        pemakaian = JSON.parse(root.dataset.pemakaian || '{}') ?? {};
    } catch (error) {
        pemakaian = {};
    }

    nilai.classList.add('hidden');
    input.classList.remove('hidden');
    tombolTambah.classList.remove('hidden');

    // Label harus mengarah ke input yang terlihat, bukan input tersembunyi.
    if (nilai.id) {
        input.id = nilai.id;
        nilai.removeAttribute('id');
    }

    const wajib = nilai.required;
    nilai.required = false;

    /*
     * Kode yang masih diketik (belum ditekan Enter/Tambah) ikut disimpan saat
     * form dikirim; kode tidak valid menahan pengiriman agar tidak hilang.
     */
    root.closest('form')?.addEventListener('submit', (event) => {
        if (input.value.trim() !== '') {
            tambahKelompok();
        }

        if (input.value.trim() !== '') {
            event.preventDefault();
            input.focus();

            return;
        }

        if (wajib && bacaDaftarKelompok(nilai.value).length === 0) {
            event.preventDefault();
            tampilkanPesan('Daftar kelompok tidak boleh kosong.');
            input.focus();
        }
    });

    function tampilkanPesan(teks) {
        if (!pesan) {
            return;
        }

        pesan.textContent = teks;
        pesan.classList.toggle('hidden', teks === '');
    }

    function render() {
        daftarChip.innerHTML = '';

        bacaDaftarKelompok(nilai.value).forEach((kode) => {
            const chip = template.content.firstElementChild.cloneNode(true);
            chip.querySelector('[data-chip-label]').textContent = kode;

            const hapus = chip.querySelector('[data-chip-hapus]');
            hapus.setAttribute('aria-label', `Hapus kelompok ${kode}`);
            hapus.addEventListener('click', () => hapusKelompok(kode));

            daftarChip.appendChild(chip);
        });
    }

    function hapusKelompok(kode) {
        const pakai = pemakaian[kode] ?? {};
        const anggota = Number(pakai.anggota ?? 0);
        const jadwal = Number(pakai.jadwal ?? 0);

        if (anggota > 0 || jadwal > 0) {
            const bagian = [];

            if (anggota > 0) {
                bagian.push(`${anggota} pegawai`);
            }

            if (jadwal > 0) {
                bagian.push(`${jadwal} jadwal WFH`);
            }

            const lanjut = window.confirm(
                `Kelompok ${kode} masih dipakai ${bagian.join(' dan ')}. ` +
                    'Menghapus dari daftar tidak menghapus riwayat laporan. Lanjutkan?',
            );

            if (!lanjut) {
                return;
            }
        }

        nilai.value = bacaDaftarKelompok(nilai.value)
            .filter((item) => item !== kode)
            .join(',');
        render();
        input.focus();
    }

    function tambahKelompok() {
        const masukan = input.value
            .split(',')
            .map((kode) => kode.trim().toUpperCase())
            .filter((kode) => kode !== '');

        if (masukan.length === 0) {
            return;
        }

        const tidakValid = masukan.find((kode) => !/^[A-Z0-9]{1,10}$/.test(kode));

        if (tidakValid !== undefined) {
            tampilkanPesan(`Kode "${tidakValid}" tidak valid: hanya huruf/angka, maksimal 10 karakter.`);

            return;
        }

        const sekarang = bacaDaftarKelompok(nilai.value);
        const baru = masukan.filter((kode) => !sekarang.includes(kode));

        if (baru.length > 0) {
            nilai.value = [...sekarang, ...baru].join(',');
            render();
        }

        input.value = '';
        tampilkanPesan('');
        input.focus();
    }

    tombolTambah.addEventListener('click', tambahKelompok);
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ',') {
            event.preventDefault();
            tambahKelompok();
        }
    });
    input.addEventListener('input', () => {
        if (input.value.includes(',')) {
            tambahKelompok();
        }
    });

    render();
}

function inisialisasiPenugasanKelompok(form) {
    const cari = form.querySelector('[data-cari-pegawai]');
    const barisPegawai = Array.from(form.querySelectorAll('[data-baris-pegawai]'));
    const tombolFilter = Array.from(form.querySelectorAll('[data-filter-kelompok]'));
    const pilihTampil = form.querySelector('[data-pilih-tampil]');
    const jumlahDipilih = form.querySelector('[data-jumlah-dipilih]');
    const catatanKosong = form.querySelector('[data-pegawai-kosong]');
    const tombolTerapkan = form.querySelector('[data-terapkan]');
    const modeInputs = Array.from(form.querySelectorAll('[data-mode-penugasan]'));
    const tujuanKelompok = form.querySelector('[data-tujuan-kelompok]');

    if (barisPegawai.length === 0) {
        return;
    }

    const state = { cari: '', filter: 'semua' };

    function modeAktif() {
        return form.querySelector('[data-mode-penugasan]:checked')?.value ?? 'ganti';
    }

    function kelompokBaris(baris) {
        return (baris.dataset.kelompok || '').split('|').filter((kode) => kode !== '');
    }

    function terlihat(baris) {
        const teks = `${baris.dataset.nama || ''} ${baris.dataset.nip || ''}`.toLowerCase();
        const kelompok = kelompokBaris(baris);
        const cocokCari = state.cari === '' || teks.includes(state.cari);
        const cocokFilter =
            state.filter === 'semua' ||
            (state.filter === 'kosong' ? kelompok.length === 0 : kelompok.includes(state.filter));

        return cocokCari && cocokFilter;
    }

    function perbaruiJumlahDipilih() {
        const dipilih = form.querySelectorAll('input[name="pegawai_ids[]"]:checked').length;
        const tujuan = form.querySelectorAll('input[name="kelompok[]"]:checked').length;
        const mode = modeAktif();

        if (jumlahDipilih) {
            jumlahDipilih.textContent = `${dipilih} pegawai dipilih`;
        }

        if (tombolTerapkan) {
            let label = 'Terapkan';

            if (dipilih > 0) {
                label = mode === 'lepas' ? 'Lepaskan kelompok' : mode === 'tambah' ? 'Tambahkan' : 'Ganti kelompok';
            }

            tombolTerapkan.textContent = label;
        }
    }

    function perbaruiMode() {
        const perluKelompok = modeAktif() !== 'lepas';

        tujuanKelompok?.classList.toggle('opacity-50', !perluKelompok);

        form.querySelectorAll('input[name="kelompok[]"]').forEach((checkbox) => {
            checkbox.disabled = !perluKelompok;
        });

        perbaruiJumlahDipilih();
    }

    function terapkanFilter() {
        let jumlahTampil = 0;

        barisPegawai.forEach((baris) => {
            const tampil = terlihat(baris);
            baris.classList.toggle('hidden', !tampil);

            if (tampil) {
                jumlahTampil++;
            }
        });

        catatanKosong?.classList.toggle('hidden', jumlahTampil > 0);

        if (pilihTampil) {
            pilihTampil.checked = false;
            pilihTampil.indeterminate = false;
        }

        perbaruiJumlahDipilih();
    }

    cari?.addEventListener('input', () => {
        state.cari = cari.value.trim().toLowerCase();
        terapkanFilter();
    });

    tombolFilter.forEach((tombol) => {
        tombol.addEventListener('click', () => {
            state.filter = tombol.dataset.filterKelompok || 'semua';

            tombolFilter.forEach((item) => {
                item.setAttribute('aria-pressed', item === tombol ? 'true' : 'false');
            });

            terapkanFilter();
        });
    });

    pilihTampil?.addEventListener('change', () => {
        barisPegawai.forEach((baris) => {
            if (baris.classList.contains('hidden')) {
                return;
            }

            const checkbox = baris.querySelector('input[name="pegawai_ids[]"]');

            if (checkbox) {
                checkbox.checked = pilihTampil.checked;
            }
        });

        perbaruiJumlahDipilih();
    });

    form.addEventListener('change', (event) => {
        if (event.target.matches('input[name="pegawai_ids[]"], input[name="kelompok[]"]')) {
            perbaruiJumlahDipilih();
        }
    });

    form.addEventListener('submit', (event) => {
        const dipilih = form.querySelectorAll('input[name="pegawai_ids[]"]:checked').length;
        const tujuan = Array.from(form.querySelectorAll('input[name="kelompok[]"]:checked')).map(
            (checkbox) => checkbox.value,
        );
        const mode = modeAktif();

        if (dipilih === 0) {
            return;
        }

        if (mode === 'lepas') {
            if (!window.confirm(`Semua kelompok ${dipilih} pegawai terpilih akan dilepas. Lanjutkan?`)) {
                event.preventDefault();
            }

            return;
        }

        if (mode !== 'ganti' || tujuan.length === 0) {
            // Mode tambah tidak menghilangkan apa pun; tujuan kosong dibiarkan
            // ditolak validasi server dengan pesan yang jelas.
            return;
        }

        const hilang = new Set();

        form.querySelectorAll('input[name="pegawai_ids[]"]:checked').forEach((checkbox) => {
            const baris = checkbox.closest('[data-baris-pegawai]');

            (baris?.dataset.kelompok || '')
                .split('|')
                .filter((kode) => kode !== '')
                .forEach((kode) => {
                    if (!tujuan.includes(kode)) {
                        hilang.add(kode);
                    }
                });
        });

        if (
            hilang.size > 0 &&
            !window.confirm(`Kelompok ${[...hilang].join(', ')} akan dilepas dari ${dipilih} pegawai terpilih. Lanjutkan?`)
        ) {
            event.preventDefault();
        }
    });

    modeInputs.forEach((radio) => radio.addEventListener('change', perbaruiMode));

    terapkanFilter();
    perbaruiMode();
}

document.querySelectorAll('[data-kelompok-input]').forEach(inisialisasiEditorKelompok);
document.querySelectorAll('[data-form-kelompok]').forEach(inisialisasiPenugasanKelompok);
