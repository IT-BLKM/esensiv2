<?php

use App\Actions\Wfh\CatatHistoriWfhAction;
use App\Models\HariLibur;
use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Pengaturan;
use App\Models\Presensi;
use App\Models\TukinPeriode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
 * Halaman presensi (issue #31) menguji UI + status hari ini. Deteksi wajah
 * dan Leaflet berjalan di browser, jadi yang dikunci di sini adalah markup,
 * status server, dan endpoint dummy #32.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-11-25 09:00:00')); // Rabu, 16:00 WIB
});

/**
 * @return array{User, Pegawai}
 */
function akunHalamanPresensi(): array
{
    $user = User::factory()->create(['role' => 'pegawai']);

    return [$user, Pegawai::factory()->create(['user_id' => $user->id])];
}

function shiftHalamanPresensi(): JamKerja
{
    return JamKerja::factory()->create([
        'kode' => 'JK01',
        'nama' => 'Shift Pagi',
        'awal_masuk' => '07:00:00',
        'jam_masuk' => '07:30:00',
        'akhir_masuk' => '09:30:00',
        'jam_pulang' => '16:00:00',
    ]);
}

function jadwalkanHalamanPresensi(Pegawai $pegawai, JamKerja $shift): void
{
    KonfigurasiJamKerja::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_jam_kerja' => $shift->id,
        'hari' => 'Rabu',
    ]);
}

/**
 * @param  array<string, mixed>  $atribut
 */
function buatPresensiHalamanPresensi(Pegawai $pegawai, array $atribut = []): Presensi
{
    return Presensi::factory()->create(array_merge([
        'id_pegawai' => $pegawai->id,
        'tgl_presensi' => '2026-11-25',
        'status' => 'hadir',
        'jam_masuk' => '07:45:00',
        'jam_keluar' => null,
    ], $atribut));
}

function tombolAbsenNonaktif(string $html): bool
{
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $tombol = (new DOMXPath($dom))->query('//*[@id="tombol-absen"]')->item(0);

    return $tombol instanceof DOMElement && $tombol->hasAttribute('disabled');
}

it('shows the rolling WFH shift for the scheduled group', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $pegawai->kelompokWfh()->create(['kelompok' => 'A', 'mulai' => '2000-01-01']);
    $kantor = JamKerja::factory()->create(['kode' => 'JK02', 'nama' => 'Kantor']);
    JamKerja::factory()->create(['kode' => 'JWFH', 'nama' => 'Work From Home', 'wfh' => true]);
    jadwalkanHalamanPresensi($pegawai, $kantor);

    Pengaturan::simpan('wfh_aktif', '1');
    Pengaturan::simpan('wfh_minggu_acuan', '2026-11-23');
    Pengaturan::simpan('wfh_kelompok_acuan', 'A');
    app(CatatHistoriWfhAction::class)(CarbonImmutable::parse('2000-01-01'));

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('JWFH')
        ->assertSee('data-wfh="1"', false)
        ->assertSee('WFH');
});

it('renders the camera, map, and masuk state for an eligible pegawai', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, shiftHalamanPresensi());

    $response = $this->actingAs($user)->get(route('presensi.index'));

    $response->assertOk()
        ->assertSee('id="halaman-presensi"', false)
        ->assertSee('data-mode="masuk"', false)
        ->assertSee('data-bisa-absen="1"', false)
        ->assertSee('data-auto-kamera="1"', false)
        ->assertSee('data-models-url="'.asset('models').'"', false)
        ->assertSee('data-store-url="'.route('presensi.store').'"', false)
        ->assertSee('id="video-presensi"', false)
        ->assertSee('id="peta-presensi"', false)
        ->assertSee('id="tombol-absen"', false)
        ->assertSee('id="tombol-muat-model"', false)
        ->assertSee('id="wadah-muat-model"', false)
        ->assertSee('Minta izin lokasi')
        ->assertSee('Wajah wajib terdeteksi')
        ->assertSee('Belum absen')
        ->assertSee('Absen Masuk')
        ->assertSee('Shift Pagi')
        ->assertSee('07:30')
        ->assertSee('Foto dan lokasi divalidasi ulang di server sebelum disimpan.');

    $html = $response->getContent();

    expect(strpos($html, 'id="video-presensi"'))->toBeLessThan(strpos($html, 'id="peta-presensi"'))
        ->and(strpos($html, 'id="form-presensi"'))->toBeLessThan(strpos($html, 'id="peta-presensi"'))
        ->and(strpos($html, 'id="teks-radius"'))->toBeLessThan(strpos($html, 'id="peta-presensi"'))
        ->and(substr_count($html, 'id="teks-radius"'))->toBe(1)
        ->and(strpos($html, 'aria-label="Kamera dan absen"'))->toBeLessThan(strpos($html, 'id="peta-presensi"'));

    expect(tombolAbsenNonaktif($response->getContent()))->toBeTrue();
});

it('switches the action to pulang after the pegawai checked in', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, shiftHalamanPresensi());
    buatPresensiHalamanPresensi($pegawai);

    $response = $this->actingAs($user)->get(route('presensi.index'));

    $response->assertOk()
        ->assertSee('data-mode="keluar"', false)
        ->assertSee('Sudah masuk')
        ->assertSee('Absen Pulang')
        ->assertSee('07:45')
        ->assertSee('Jam masuk');

    expect(tombolAbsenNonaktif($response->getContent()))->toBeTrue();
});

it('shows a holiday state and disables absen on a national holiday', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, shiftHalamanPresensi());

    HariLibur::factory()->create([
        'tanggal' => '2026-11-25',
        'nama' => 'Hari libur uji',
    ]);

    $response = $this->actingAs($user)->get(route('presensi.index'));

    $response->assertOk()
        ->assertSee('data-mode="libur-nasional"', false)
        ->assertSee('data-bisa-absen="0"', false)
        ->assertSee('data-auto-kamera="0"', false)
        ->assertSee('hari libur nasional')
        ->assertSee('Absen tidak tersedia');

    expect(tombolAbsenNonaktif($response->getContent()))->toBeTrue();
});

it('disables absen and explains when there is no shift today', function () {
    [$user, $pegawai] = akunHalamanPresensi();

    $response = $this->actingAs($user)->get(route('presensi.index'));

    $response->assertOk()
        ->assertSee('data-mode="tanpa-shift"', false)
        ->assertSee('data-bisa-absen="0"', false)
        ->assertSee('data-auto-kamera="0"', false)
        ->assertSee('Tidak ada shift terjadwal hari ini')
        ->assertSee('Absen tidak tersedia');

    expect(tombolAbsenNonaktif($response->getContent()))->toBeTrue();
});

it('shows approved leave instead of an actionable attendance form', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, shiftHalamanPresensi());
    buatPresensiHalamanPresensi($pegawai, [
        'id_jam_kerja' => null,
        'status' => 'cuti',
        'jam_masuk' => null,
    ]);

    $response = $this->actingAs($user)->get(route('presensi.index'));

    $response->assertOk()
        ->assertSee('data-mode="libur"', false)
        ->assertSee('data-bisa-absen="0"', false)
        ->assertSee('Cuti')
        ->assertSee('tidak perlu melakukan absen')
        ->assertSee('Absen tidak tersedia');

    expect(tombolAbsenNonaktif($response->getContent()))->toBeTrue();
});

it('shows the completed state once jam keluar is recorded', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, shiftHalamanPresensi());
    buatPresensiHalamanPresensi($pegawai, ['jam_keluar' => '16:05:00']);

    $response = $this->actingAs($user)->get(route('presensi.index'));

    $response->assertOk()
        ->assertSee('data-mode="selesai"', false)
        ->assertSee('Presensi selesai')
        ->assertSee('Presensi hari ini sudah lengkap');

    expect(tombolAbsenNonaktif($response->getContent()))->toBeTrue();
});

it('offers a re-checkout when the lateness replacement is still pending', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $shift = shiftHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, $shift);
    buatPresensiHalamanPresensi($pegawai, [
        'id_jam_kerja' => $shift->id,
        'jam_masuk' => '07:50:00',
        'jam_keluar' => '16:00:00',
    ]);

    $response = $this->actingAs($user)->get(route('presensi.index'));

    $response->assertOk()
        ->assertSee('data-mode="selesai"', false)
        ->assertSee('data-pulang-ulang="0"', false)
        ->assertSee('Penggantian belum terpenuhi')
        ->assertSee('Absen Pulang Ulang')
        ->assertSee('href="'.route('presensi.index', ['absen_pulang_ulang' => 1]).'"', false);

    expect(tombolAbsenNonaktif($response->getContent()))->toBeTrue();
});

it('opens the re-checkout mode when requested and the replacement is pending', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $shift = shiftHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, $shift);
    buatPresensiHalamanPresensi($pegawai, [
        'id_jam_kerja' => $shift->id,
        'jam_masuk' => '07:50:00',
        'jam_keluar' => '16:00:00',
    ]);

    $this->actingAs($user)
        ->get(route('presensi.index', ['absen_pulang_ulang' => 1]))
        ->assertOk()
        ->assertSee('data-mode="keluar-ulang"', false)
        ->assertSee('data-bisa-absen="1"', false)
        ->assertSee('data-auto-kamera="1"', false)
        ->assertSee('data-pulang-ulang="1"', false)
        ->assertSee('id="input-jenis" value="keluar"', false)
        ->assertSee('Absen Pulang Ulang')
        ->assertSee('menggantikan absen pulang pukul')
        ->assertSee('16:00')
        ->assertSee('16:20');
});

it('ignores the re-checkout request once the replacement is fulfilled', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $shift = shiftHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, $shift);
    buatPresensiHalamanPresensi($pegawai, [
        'id_jam_kerja' => $shift->id,
        'jam_masuk' => '07:50:00',
        'jam_keluar' => '16:22:00',
    ]);

    $this->actingAs($user)
        ->get(route('presensi.index', ['absen_pulang_ulang' => 1]))
        ->assertOk()
        ->assertSee('data-mode="selesai"', false)
        ->assertSee('Keterlambatan sudah diganti')
        ->assertDontSee('Absen Pulang Ulang');
});

it('does not offer a re-checkout while the payroll period is locked', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $shift = shiftHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, $shift);
    buatPresensiHalamanPresensi($pegawai, [
        'id_jam_kerja' => $shift->id,
        'jam_masuk' => '07:50:00',
        'jam_keluar' => '16:00:00',
    ]);
    TukinPeriode::query()->create(['tahun' => 2026, 'bulan' => 11, 'terkunci' => true]);

    $this->actingAs($user)
        ->get(route('presensi.index', ['absen_pulang_ulang' => 1]))
        ->assertOk()
        ->assertSee('data-mode="selesai"', false)
        ->assertDontSee('Absen Pulang Ulang');
});

it('warns when the account is not linked to pegawai data', function () {
    $user = User::factory()->create(['role' => 'pegawai']);

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('Data pegawai belum tersedia')
        ->assertDontSee('id="halaman-presensi"', false);
});

it('returns a structured validation error from the attendance endpoint', function () {
    [$user] = akunHalamanPresensi();

    $this->actingAs($user)
        ->postJson(route('presensi.store'))
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('type', 'validasi');
});

it('protects the attendance endpoint from guests and admins', function () {
    $this->post(route('presensi.store'))->assertRedirect(route('login'));

    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->post(route('presensi.store'))
        ->assertRedirect('/admin/dashboard')
        ->assertSessionHas('warning', 'Halaman ini hanya untuk akun pegawai atau ketua.');
});

function dlHalamanPresensi(Pegawai $pegawai, string $mode = 'setengah'): Pengajuan
{
    return Pengajuan::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_cuti' => null,
        'tanggal_mulai' => '2026-11-25',
        'tanggal_berakhir' => '2026-11-25',
        'jenis' => 'dl',
        'mode_dl' => $mode,
        'keterangan' => 'Dinas luar',
        'status' => 'approved',
    ]);
}

it('shows half day dinas luar state before and after the single check in', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $shift = shiftHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, $shift);
    $dl = dlHalamanPresensi($pegawai);

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('data-mode="dl-setengah"', false)
        ->assertSee('data-bisa-absen="1"', false)
        ->assertSee('DL setengah hari')
        ->assertSee('Absen Sekali');

    Presensi::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_jam_kerja' => $shift->id,
        'id_pengajuan' => $dl->id,
        'tgl_presensi' => '2026-11-25',
        'jam_masuk' => '10:00:00',
        'jam_keluar' => null,
        'status' => 'hadir',
    ]);

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('data-mode="dl-setengah-selesai"', false)
        ->assertSee('data-bisa-absen="0"', false)
        ->assertSee('DL setengah selesai')
        ->assertSee('Tidak perlu absen pulang');
});

it('shows the replacement window after a late check-in', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $shift = shiftHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, $shift);
    buatPresensiHalamanPresensi($pegawai, [
        'id_jam_kerja' => $shift->id,
        'jam_masuk' => '07:50:00',
        'jam_keluar' => null,
    ]);

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('Absen pulang pengganti')
        ->assertSee('16:20')
        ->assertSee('agar keterlambatan tidak dipotong');
});

it('shows that the replacement is fulfilled after a qualifying checkout', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $shift = shiftHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, $shift);
    buatPresensiHalamanPresensi($pegawai, [
        'id_jam_kerja' => $shift->id,
        'jam_masuk' => '07:50:00',
        'jam_keluar' => '16:22:00',
    ]);

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('Keterlambatan sudah diganti')
        ->assertSee('Potongan TL tidak berlaku');
});

it('shows that lateness over thirty minutes cannot be replaced', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $shift = shiftHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, $shift);
    buatPresensiHalamanPresensi($pegawai, [
        'id_jam_kerja' => $shift->id,
        'jam_masuk' => '08:01:00',
        'jam_keluar' => null,
    ]);

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('Tidak bisa diganti')
        ->assertSee('melebihi batas 30 menit');
});

it('exposes the shift end and confirmation flag for early checkout', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $shift = shiftHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, $shift);
    buatPresensiHalamanPresensi($pegawai, ['id_jam_kerja' => $shift->id]);

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('data-jam-pulang="16:00"', false)
        ->assertSee('data-zona-waktu="Asia/Jakarta"', false)
        ->assertSee('name="konfirmasi_pulang_cepat"', false)
        ->assertSee('id="input-konfirmasi-pulang-cepat"', false);
});

it('renders a prominent overlay for attendance success and failure messages', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, shiftHalamanPresensi());

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('id="overlay-presensi"', false)
        ->assertSee('role="alertdialog"', false)
        ->assertSee('aria-modal="true"', false)
        ->assertSee('id="overlay-presensi-judul"', false)
        ->assertSee('id="overlay-presensi-pesan"', false)
        ->assertSee('id="overlay-presensi-ikon-sukses"', false)
        ->assertSee('id="overlay-presensi-ikon-gagal"', false)
        ->assertSee('id="overlay-presensi-tutup"', false);
});

it('exposes the late checkout limit for the PSW4 confirmation', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $shift = shiftHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, $shift);
    buatPresensiHalamanPresensi($pegawai, ['id_jam_kerja' => $shift->id, 'jam_masuk' => '07:30:00']);

    // Tanpa keterlambatan: batas = 16:00 + 60 menit.
    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('data-batas-awal-pulang="17:00"', false);
});

it('uses the admin last checkout time for the PSW4 confirmation', function () {
    Pengaturan::simpan('batas_akhir_pulang', '21:00');

    [$user, $pegawai] = akunHalamanPresensi();
    $shift = shiftHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, $shift);
    buatPresensiHalamanPresensi($pegawai, ['id_jam_kerja' => $shift->id, 'jam_masuk' => '07:30:00']);

    // Batas admin (21:00) lebih lambat dari batas bawaan (17:00).
    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('data-batas-awal-pulang="21:00"', false);
});

it('warns when checking in after akhir_masuk', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, shiftHalamanPresensi());

    // 03:00 UTC = 10:00 WIB, lewat akhir_masuk 09:30.
    $this->travelTo(CarbonImmutable::parse('2026-11-25 03:00:00'));

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('Batas absen masuk pukul 09:30 sudah lewat; absen akan tercatat terlambat')
        ->assertSee('Absen Masuk (Telat)');
});

it('does not warn before akhir_masuk', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, shiftHalamanPresensi());

    // 01:00 UTC = 08:00 WIB, masih sebelum akhir_masuk 09:30.
    $this->travelTo(CarbonImmutable::parse('2026-11-25 01:00:00'));

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertDontSee('sudah lewat')
        ->assertSee('Absen Masuk')
        ->assertDontSee('Absen Masuk (Telat)');
});

it("exposes the WFH flag of today's shift", function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $shift = shiftHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, $shift);

    // Shift biasa: radius berlaku, tidak ada badge WFH.
    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('data-wfh="0"', false)
        ->assertDontSee('>WFH</span>', false);

    $shift->update(['wfh' => true]);

    // Shift WFH: flag terbaca browser, badge tampil, subtitle berubah.
    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('data-wfh="1"', false)
        ->assertSee('>WFH</span>', false)
        ->assertSee('Shift WFH — lokasi tetap direkam untuk riwayat, radius kantor tidak berlaku.');
});

it('shows the locked mode after check-in when the payroll period is locked', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, shiftHalamanPresensi());
    buatPresensiHalamanPresensi($pegawai); // sudah masuk, belum absen pulang
    TukinPeriode::query()->create(['tahun' => 2026, 'bulan' => 11, 'terkunci' => true]);

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('Periode TUKIN terkunci')
        ->assertSee('data-bisa-absen="0"', false)
        ->assertDontSee('Absen Pulang');
});

it('offers the e-Kinerja portal in the checkout overlay', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $shift = shiftHalamanPresensi();
    jadwalkanHalamanPresensi($pegawai, $shift);

    buatPresensiHalamanPresensi($pegawai, [
        'id_jam_kerja' => $shift->id,
        'jam_masuk' => '07:30:00',
        'jam_keluar' => '16:00:00',
    ]);

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('id="overlay-presensi-ekinerja"', false)
        ->assertSee('href="https://ekinerja-portal-eoffice.kemkes.go.id/index.cj"', false)
        ->assertSee('target="_blank"', false)
        ->assertSee('Ingin membuka portal e-Kinerja sekarang?');
});

it('offers checkout after midnight for an open night shift from yesterday', function () {
    [$user, $pegawai] = akunHalamanPresensi();
    $malam = JamKerja::factory()->create([
        'kode' => 'JMLM',
        'nama' => 'Shift Malam',
        'awal_masuk' => '21:00:00',
        'jam_masuk' => '22:00:00',
        'akhir_masuk' => '23:00:00',
        'jam_pulang' => '06:00:00',
    ]);
    Presensi::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_jam_kerja' => $malam->id,
        'tgl_presensi' => '2026-11-25',
        'jam_masuk' => '22:05:00',
        'jam_keluar' => null,
        'status' => 'hadir',
    ]);

    $this->travelTo(CarbonImmutable::parse('2026-11-26 06:05:00', 'Asia/Jakarta'));

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('data-mode="keluar"', false)
        ->assertSee('data-bisa-absen="1"', false)
        ->assertSee('Absen Pulang');
});
