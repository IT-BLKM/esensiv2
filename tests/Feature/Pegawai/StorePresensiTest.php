<?php

use App\Actions\Wfh\CatatHistoriWfhAction;
use App\Models\HariLibur;
use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\LokasiKantor;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Pengaturan;
use App\Models\PenggantianKeterlambatan;
use App\Models\Presensi;
use App\Models\TukinPeriode;
use App\Models\User;
use App\Models\WfhHari;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

/*
 * StorePresensiAction (issue #32) — server tidak mempercayai klien.
 * Empat skenario wajib QA: dalam radius, luar radius, dobel klik, tanpa shift.
 * Semua diuji lewat endpoint POST /presensi supaya FormRequest + Action +
 * response JSON ikut terbukti.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:45:00', 'Asia/Jakarta'));
    Storage::fake('local');
    config([
        'presensi.latitude' => '-2.91380858459444',
        'presensi.longitude' => '104.69505610526285',
        'presensi.radius' => 2500,
        'presensi.zona_waktu' => 'Asia/Jakarta',
    ]);

    // Lokasi kantor dibaca dari tabel, bukan config; samakan dengan config uji.
    LokasiKantor::query()->delete();
    LokasiKantor::factory()->create([
        'nama' => 'Kantor Uji',
        'latitude' => '-2.91380858459444',
        'longitude' => '104.69505610526285',
        'radius' => 2500,
    ]);
});

function koordinatDalamPresensi(): string
{
    return '-2.913900,104.695100';
}

function koordinatLuarPresensi(): string
{
    return '-2.980000,104.750000';
}

function fotoPresensiUji(): string
{
    return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
}

function aturRollingWfhStore(string $minggu = '2026-11-23', string $acuan = 'A'): void
{
    Pengaturan::simpan('wfh_aktif', '1');
    Pengaturan::simpan('wfh_minggu_acuan', $minggu);
    Pengaturan::simpan('wfh_kelompok_acuan', $acuan);
    app(CatatHistoriWfhAction::class)(CarbonImmutable::parse('2000-01-01'));
}

/**
 * @return array{User, Pegawai}
 */
function akunStorePresensi(): array
{
    $user = User::factory()->create(['role' => 'pegawai']);

    return [$user, Pegawai::factory()->create(['user_id' => $user->id])];
}

function shiftStorePresensi(): JamKerja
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

function jadwalkanStorePresensi(Pegawai $pegawai, JamKerja $shift, string $hari = 'Rabu'): void
{
    KonfigurasiJamKerja::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_jam_kerja' => $shift->id,
        'hari' => $hari,
    ]);
}

/**
 * @return array<string, string>
 */
function payloadStorePresensi(
    string $jenis = 'masuk',
    ?string $koordinat = null,
    ?string $foto = null,
): array {
    return [
        'jenis' => $jenis,
        'foto' => $foto ?? fotoPresensiUji(),
        'koordinat' => $koordinat ?? koordinatDalamPresensi(),
        'akurasi' => '12',
    ];
}

it('stores the masuk row and a private photo when inside the radius', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertCreated()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('type', 'masuk')
        ->assertJsonPath('data.jam_masuk', '07:45');

    $presensi = Presensi::query()->sole();

    expect($presensi->id_pegawai)->toBe($pegawai->id)
        ->and($presensi->tgl_presensi)->toBe('2026-11-25')
        ->and($presensi->jam_masuk)->toBe('07:45:00')
        ->and($presensi->jam_keluar)->toBeNull()
        ->and($presensi->status)->toBe('hadir')
        ->and($presensi->id_jam_kerja)->not->toBeNull()
        ->and($presensi->shift_jam_masuk)->toBe('07:30:00')
        ->and($presensi->shift_jam_pulang)->toBe('16:00:00')
        ->and($presensi->koordinat_masuk)->toBe(koordinatDalamPresensi())
        ->and($presensi->foto_masuk)->toStartWith('presensi/')
        ->and($presensi->foto_masuk)->not->toContain($pegawai->nip);

    Storage::disk('local')->assertExists($presensi->foto_masuk);
});

it('records checkout after midnight for a night shift', function () {
    [$user, $pegawai] = akunStorePresensi();

    $shift = JamKerja::factory()->create([
        'kode' => 'JMLM',
        'nama' => 'Shift Malam',
        'awal_masuk' => '21:00:00',
        'jam_masuk' => '22:00:00',
        'akhir_masuk' => '23:00:00',
        'jam_pulang' => '06:00:00',
    ]);
    jadwalkanStorePresensi($pegawai, $shift, 'Rabu');

    $this->travelTo(CarbonImmutable::parse('2026-11-25 22:05:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-26 06:05:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))->assertOk();

    $presensi = Presensi::query()->sole();

    expect($presensi->tgl_presensi)->toBe('2026-11-25')
        ->and($presensi->jam_keluar)->toBe('06:05:00');
});

it('rejects a location outside the radius without creating a row or file', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi(koordinat: koordinatLuarPresensi()))
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('type', 'radius');

    expect(Presensi::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('accepts a location outside the radius for a WFH shift', function () {
    [$user, $pegawai] = akunStorePresensi();
    $shift = shiftStorePresensi();
    $shift->update(['wfh' => true]);
    jadwalkanStorePresensi($pegawai, $shift);

    // Koordinat sama persis dengan skenario luar radius di atas.
    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi(koordinat: koordinatLuarPresensi()))
        ->assertCreated()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('type', 'masuk');

    // Koordinat tetap direkam untuk riwayat, hanya validasi yang dilewati.
    expect(Presensi::query()->sole()->koordinat_masuk)->toBe(koordinatLuarPresensi())
        ->and(Storage::disk('local')->allFiles())->not->toBe([]);
});

it('uses the rolling WFH shift and skips the radius for the scheduled group', function () {
    [$user, $pegawai] = akunStorePresensi();
    $pegawai->kelompokWfh()->create(['kelompok' => 'A', 'mulai' => '2000-01-01']);
    $kantor = JamKerja::factory()->create(['kode' => 'JK02', 'nama' => 'Kantor']);
    $wfh = JamKerja::factory()->create(['kode' => 'JWFH', 'nama' => 'Work From Home', 'wfh' => true]);
    jadwalkanStorePresensi($pegawai, $kantor);

    aturRollingWfhStore();

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi(koordinat: koordinatLuarPresensi()))
        ->assertCreated()
        ->assertJsonPath('status', 'success');

    expect(Presensi::query()->sole()->id_jam_kerja)->toBe($wfh->id);
});

it('uses the shift recorded at check-in when checking out after a WFH setting change', function () {
    [$user, $pegawai] = akunStorePresensi();
    $pegawai->kelompokWfh()->create(['kelompok' => 'A', 'mulai' => '2000-01-01']);
    $kantor = JamKerja::factory()->create(['kode' => 'JK02', 'nama' => 'Kantor', 'jam_pulang' => '15:30:00']);
    $wfh = JamKerja::factory()->create([
        'kode' => 'JWFH',
        'nama' => 'Work From Home',
        'wfh' => true,
        'jam_pulang' => '16:00:00',
    ]);
    jadwalkanStorePresensi($pegawai, $kantor);

    aturRollingWfhStore();

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi(koordinat: koordinatLuarPresensi()))
        ->assertCreated();

    expect(Presensi::query()->sole()->id_jam_kerja)->toBe($wfh->id);

    // Admin mematikan rolling WFH di tengah hari; shift pulang harus tetap
    // mengikuti baris yang tercatat saat masuk.
    Pengaturan::simpan('wfh_aktif', '0');
    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:30:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar', koordinat: koordinatLuarPresensi()))
        ->assertOk()
        ->assertJsonPath('type', 'keluar');

    expect(Presensi::query()->sole()->jam_keluar)->toBe('16:30:00');
});

it('keeps the radius check for the group that is not WFH', function () {
    [$user, $pegawai] = akunStorePresensi();
    $pegawai->kelompokWfh()->create(['kelompok' => 'B', 'mulai' => '2000-01-01']);
    $kantor = JamKerja::factory()->create(['kode' => 'JK02', 'nama' => 'Kantor']);
    jadwalkanStorePresensi($pegawai, $kantor);

    aturRollingWfhStore();

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi(koordinat: koordinatLuarPresensi()))
        ->assertStatus(422)
        ->assertJsonPath('type', 'radius');

    expect(Presensi::query()->count())->toBe(0);
});

it('uses the radius saved by the admin instead of the config fallback', function () {
    LokasiKantor::query()->update(['radius' => 1]);

    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertStatus(422)
        ->assertJsonPath('type', 'radius');

    expect(Presensi::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('rejects presensi on a national holiday', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    HariLibur::factory()->create([
        'tanggal' => '2026-11-25',
        'nama' => 'Hari libur uji',
    ]);

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertStatus(422)
        ->assertJsonPath('type', 'hari_libur');

    expect(Presensi::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('treats a double click on masuk as already checked in', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertCreated();

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertStatus(409)
        ->assertJsonPath('type', 'sudah_masuk');

    expect(Presensi::query()->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1);
});

it('rejects masuk without a configured shift using a jadwal error', function () {
    [$user] = akunStorePresensi();

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('type', 'jadwal');

    expect(Presensi::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('records keluar after masuk in the same row with a private photo', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:10:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('type', 'keluar')
        ->assertJsonPath('data.jam_keluar', '16:10');

    $presensi = Presensi::query()->sole();

    expect($presensi->jam_masuk)->toBe('07:45:00')
        ->and($presensi->jam_keluar)->toBe('16:10:00')
        ->and($presensi->foto_keluar)->toStartWith('presensi/');

    Storage::disk('local')->assertExists($presensi->foto_masuk);
    Storage::disk('local')->assertExists($presensi->foto_keluar);
});

it('rejects keluar before masuk and a second keluar', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertStatus(409)
        ->assertJsonPath('type', 'belum_masuk');

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('masuk'))
        ->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:10:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertOk();

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertStatus(409)
        ->assertJsonPath('type', 'sudah_keluar');

    expect(Presensi::query()->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(2);
});

it('rejects an invalid photo payload without storing anything', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi(foto: 'data:image/png;base64,%%%%'))
        ->assertStatus(422)
        ->assertJsonPath('type', 'foto');

    expect(Presensi::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('returns structured validation errors for a malformed request', function () {
    [$user] = akunStorePresensi();

    $this->actingAs($user)
        ->postJson(route('presensi.store'), [])
        ->assertStatus(422)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('type', 'validasi')
        ->assertJsonValidationErrors(['jenis', 'foto', 'koordinat']);
});

it('refuses to overwrite an approved leave row', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    Presensi::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_jam_kerja' => null,
        'tgl_presensi' => '2026-11-25',
        'jam_masuk' => null,
        'jam_keluar' => null,
        'foto_masuk' => null,
        'foto_keluar' => null,
        'koordinat_masuk' => null,
        'koordinat_keluar' => null,
        'status' => 'cuti',
    ]);

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertStatus(409)
        ->assertJsonPath('type', 'status');

    expect(Presensi::query()->sole()->status)->toBe('cuti')
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('uses the office timezone to decide the attendance date', function () {
    // 18:30 UTC = 01:30 WIB keesokan harinya (Kamis).
    $this->travelTo(CarbonImmutable::parse('2026-11-25 18:30:00', 'UTC'));

    [$user, $pegawai] = akunStorePresensi();
    $shift = shiftStorePresensi();
    $shift->update([
        'awal_masuk' => '00:00:00',
        'jam_masuk' => '01:00:00',
        'akhir_masuk' => '23:59:00',
        'jam_pulang' => '23:59:00',
    ]);
    jadwalkanStorePresensi($pegawai, $shift, 'Kamis');

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertCreated();

    expect(Presensi::query()->sole()->tgl_presensi)->toBe('2026-11-26');
});

it('rejects attendance when the account has no pegawai data', function () {
    $user = User::factory()->create(['role' => 'pegawai']);

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertStatus(422)
        ->assertJsonPath('type', 'pegawai');
});

function buatDlSetengahStorePresensi(Pegawai $pegawai, string $mode = 'setengah'): Pengajuan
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

it('rejects a check in before awal_masuk', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->travelTo(CarbonImmutable::parse('2026-11-25 06:59:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertStatus(422)
        ->assertJsonPath('type', 'waktu');

    expect(Presensi::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('accepts a check in after akhir_masuk as a late arrival', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->travelTo(CarbonImmutable::parse('2026-11-25 09:31:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertCreated();

    expect(Presensi::query()->sole()->jam_masuk)->toBe('09:31:00');
});

it('allows the checkout flow after a late check in', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->travelTo(CarbonImmutable::parse('2026-11-25 09:31:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:05:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertOk();

    expect(Presensi::query()->sole()->jam_keluar)->toBe('16:05:00');
});

it('accepts a late check in until akhir_masuk', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->travelTo(CarbonImmutable::parse('2026-11-25 08:15:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertCreated();

    expect(Presensi::query()->sole()->jam_masuk)->toBe('08:15:00');
});

it('rejects a check out before jam_pulang', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('masuk'))
        ->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 15:59:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertStatus(422)
        ->assertJsonPath('type', 'waktu');

    expect(Presensi::query()->sole()->jam_keluar)->toBeNull()
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1);
});

it('allows one check in for half day dinas luar and no checkout', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());
    $dl = buatDlSetengahStorePresensi($pegawai);

    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('masuk'))
        ->assertCreated();

    $presensi = Presensi::query()->sole();

    expect($presensi->status)->toBe('hadir')
        ->and($presensi->id_pengajuan)->toBe($dl->id)
        ->and($presensi->jam_masuk)->toBe('10:00:00')
        ->and($presensi->jam_keluar)->toBeNull();

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertStatus(409)
        ->assertJsonPath('type', 'dl_setengah');
});

it('allows half day dinas luar check in before the normal attendance window', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());
    buatDlSetengahStorePresensi($pegawai);

    $this->travelTo(CarbonImmutable::parse('2026-11-25 06:00:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('masuk'))
        ->assertCreated();

    expect(Presensi::query()->sole()->jam_masuk)->toBe('06:00:00');
});

it('rejects half day dinas luar check in after jam_pulang', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());
    buatDlSetengahStorePresensi($pegawai);

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:01:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('masuk'))
        ->assertStatus(422)
        ->assertJsonPath('type', 'waktu');

    expect(Presensi::query()->count())->toBe(0);
});

it('refuses attendance when a full day dinas luar row already exists', function () {
    [$user, $pegawai] = akunStorePresensi();
    $shift = shiftStorePresensi();
    jadwalkanStorePresensi($pegawai, $shift);
    $dl = buatDlSetengahStorePresensi($pegawai, 'full');

    Presensi::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_jam_kerja' => $shift->id,
        'id_pengajuan' => $dl->id,
        'tgl_presensi' => '2026-11-25',
        'jam_masuk' => null,
        'jam_keluar' => null,
        'foto_masuk' => null,
        'foto_keluar' => null,
        'koordinat_masuk' => null,
        'koordinat_keluar' => null,
        'status' => 'dl',
    ]);

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('masuk'))
        ->assertStatus(409)
        ->assertJsonPath('type', 'status');

    expect(Presensi::query()->count())->toBe(1);
});

it('records a fulfilled replacement snapshot when checkout is inside the window', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:50:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:22:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))->assertOk();

    $ganti = PenggantianKeterlambatan::query()->sole();

    expect($ganti->menit_terlambat)->toBe(20)
        ->and($ganti->target_pulang)->toBe('16:20:00')
        ->and($ganti->batas_pulang)->toBe('16:25:00')
        ->and($ganti->menit_diganti)->toBe(22)
        ->and($ganti->bisa_diganti)->toBeTrue()
        ->and($ganti->terpenuhi)->toBeTrue();
});

it('replaces the checkout while the lateness replacement is still pending', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:00:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertOk()
        ->assertJsonPath('diganti', false);

    $fotoLama = Presensi::query()->sole()->foto_keluar;

    expect(Presensi::query()->sole()->jam_keluar)->toBe('16:00:00')
        ->and(PenggantianKeterlambatan::query()->sole()->terpenuhi)->toBeFalse();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:20:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('type', 'keluar')
        ->assertJsonPath('diganti', true)
        ->assertJsonPath('message', 'Absen pulang ulang tercatat pukul 16:20 dan menggantikan absen pulang sebelumnya.')
        ->assertJsonPath('data.jam_keluar', '16:20');

    $presensi = Presensi::query()->sole();
    $ganti = PenggantianKeterlambatan::query()->sole();

    expect($presensi->jam_keluar)->toBe('16:20:00')
        ->and($presensi->foto_keluar)->not->toBe($fotoLama)
        ->and(Storage::disk('local')->exists($fotoLama))->toBeFalse()
        ->and(Storage::disk('local')->exists($presensi->foto_keluar))->toBeTrue()
        ->and($presensi->koordinat_keluar)->toBe(koordinatDalamPresensi())
        ->and($ganti->jam_selesai)->toBe('16:20:00')
        ->and($ganti->menit_diganti)->toBe(20)
        ->and($ganti->terpenuhi)->toBeTrue();
});

it('allows repeated checkout replacements until the lateness replacement is fulfilled', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:00:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))->assertOk();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:10:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertOk()
        ->assertJsonPath('diganti', true);

    expect(Presensi::query()->sole()->jam_keluar)->toBe('16:10:00')
        ->and(PenggantianKeterlambatan::query()->sole()->terpenuhi)->toBeFalse();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:20:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertOk()
        ->assertJsonPath('diganti', true);

    $ganti = PenggantianKeterlambatan::query()->sole();

    expect(Presensi::query()->sole()->jam_keluar)->toBe('16:20:00')
        ->and($ganti->jam_selesai)->toBe('16:20:00')
        ->and($ganti->terpenuhi)->toBeTrue();
});

it('replaces the checkout for a legacy row without a replacement snapshot', function () {
    [$user, $pegawai] = akunStorePresensi();
    $shift = shiftStorePresensi();
    jadwalkanStorePresensi($pegawai, $shift);

    Presensi::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_jam_kerja' => $shift->id,
        'shift_jam_masuk' => $shift->jam_masuk,
        'shift_jam_pulang' => $shift->jam_pulang,
        'tgl_presensi' => '2026-11-25',
        'jam_masuk' => '07:50:00',
        'jam_keluar' => '16:00:00',
        'foto_keluar' => null,
        'status' => 'hadir',
    ]);

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:20:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertOk()
        ->assertJsonPath('diganti', true);

    $ganti = PenggantianKeterlambatan::query()->sole();

    expect(Presensi::query()->sole()->jam_keluar)->toBe('16:20:00')
        ->and($ganti->jam_selesai)->toBe('16:20:00')
        ->and($ganti->terpenuhi)->toBeTrue();
});

it('replaces the checkout outside the radius for a WFH employee', function () {
    [$user, $pegawai] = akunStorePresensi();
    $pegawai->kelompokWfh()->create(['kelompok' => 'A', 'mulai' => '2000-01-01']);
    $kantor = JamKerja::factory()->create([
        'kode' => 'JK02',
        'nama' => 'Kantor',
        'awal_masuk' => '07:00:00',
        'jam_masuk' => '07:30:00',
        'akhir_masuk' => '09:30:00',
        'jam_pulang' => '16:00:00',
    ]);
    JamKerja::factory()->create([
        'kode' => 'JWFH',
        'nama' => 'Work From Home',
        'awal_masuk' => '07:00:00',
        'jam_masuk' => '07:30:00',
        'akhir_masuk' => '09:30:00',
        'jam_pulang' => '16:00:00',
        'wfh' => true,
    ]);
    jadwalkanStorePresensi($pegawai, $kantor);
    aturRollingWfhStore();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:50:00', 'Asia/Jakarta'));
    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi(koordinat: koordinatLuarPresensi()))
        ->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:00:00', 'Asia/Jakarta'));
    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar', koordinat: koordinatLuarPresensi()))
        ->assertOk();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:20:00', 'Asia/Jakarta'));
    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar', koordinat: koordinatLuarPresensi()))
        ->assertOk()
        ->assertJsonPath('diganti', true);

    expect(Presensi::query()->sole()->jam_keluar)->toBe('16:20:00')
        ->and(PenggantianKeterlambatan::query()->sole()->terpenuhi)->toBeTrue();
});

it('keeps rejecting a second checkout when there is no lateness to replace', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:30:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:00:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))->assertOk();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:10:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertStatus(409)
        ->assertJsonPath('type', 'sudah_keluar');

    expect(Presensi::query()->sole()->jam_keluar)->toBe('16:00:00')
        ->and(Storage::disk('local')->allFiles())->toHaveCount(2);
});

it('keeps rejecting a second checkout when the lateness replacement is already fulfilled', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:50:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:25:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))->assertOk();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:35:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertStatus(409)
        ->assertJsonPath('type', 'sudah_keluar');

    expect(Presensi::query()->sole()->jam_keluar)->toBe('16:25:00')
        ->and(PenggantianKeterlambatan::query()->sole()->terpenuhi)->toBeTrue()
        ->and(Storage::disk('local')->allFiles())->toHaveCount(2);
});

it('keeps the previous checkout when the replacement is outside the radius', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:00:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))->assertOk();

    $fotoLama = Presensi::query()->sole()->foto_keluar;

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:20:00', 'Asia/Jakarta'));
    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar', koordinat: koordinatLuarPresensi()))
        ->assertStatus(422)
        ->assertJsonPath('type', 'radius');

    $presensi = Presensi::query()->sole();

    expect($presensi->jam_keluar)->toBe('16:00:00')
        ->and($presensi->foto_keluar)->toBe($fotoLama)
        ->and(Storage::disk('local')->exists($fotoLama))->toBeTrue()
        ->and(PenggantianKeterlambatan::query()->sole()->terpenuhi)->toBeFalse();
});

it('rejects a checkout replacement when the payroll period is locked', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:00:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))->assertOk();

    $fotoLama = Presensi::query()->sole()->foto_keluar;

    TukinPeriode::updateOrCreate(
        ['tahun' => 2026, 'bulan' => 11],
        ['terkunci' => true],
    );

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:20:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertStatus(409)
        ->assertJsonPath('type', 'periode_terkunci');

    $presensi = Presensi::query()->sole();

    expect($presensi->jam_keluar)->toBe('16:00:00')
        ->and($presensi->foto_keluar)->toBe($fotoLama)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(2);
});

it('requires early checkout confirmation when replacing before the shift ends', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 15:30:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), [
        ...payloadStorePresensi('keluar'),
        'konfirmasi_pulang_cepat' => '1',
    ])->assertOk();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 15:45:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertStatus(422)
        ->assertJsonPath('type', 'waktu');

    expect(Presensi::query()->sole()->jam_keluar)->toBe('15:30:00');

    $this->actingAs($user)->postJson(route('presensi.store'), [
        ...payloadStorePresensi('keluar'),
        'konfirmasi_pulang_cepat' => '1',
    ])->assertOk();

    expect(Presensi::query()->sole()->jam_keluar)->toBe('15:45:00');
});

it('records an unfulfilled snapshot when checkout misses the replacement window', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:50:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:19:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))->assertOk();

    $ganti = PenggantianKeterlambatan::query()->sole();

    expect($ganti->terpenuhi)->toBeFalse()
        ->and($ganti->menit_diganti)->toBe(19)
        ->and($ganti->catatan)->toContain('belum mencapai target');
});

it('marks lateness over thirty minutes as not replaceable', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->travelTo(CarbonImmutable::parse('2026-11-25 08:01:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:31:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))->assertOk();

    $ganti = PenggantianKeterlambatan::query()->sole();

    expect($ganti->menit_terlambat)->toBe(31)
        ->and($ganti->bisa_diganti)->toBeFalse()
        ->and($ganti->target_pulang)->toBeNull()
        ->and($ganti->batas_pulang)->toBeNull()
        ->and($ganti->terpenuhi)->toBeFalse();
});

it('uses friday shift end for the replacement window', function () {
    [$user, $pegawai] = akunStorePresensi();
    $shift = shiftStorePresensi();
    $shift->update(['jam_pulang' => '16:30:00']);
    jadwalkanStorePresensi($pegawai, $shift, 'Jumat');

    $this->travelTo(CarbonImmutable::parse('2026-11-27 07:50:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-27 16:50:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi('keluar'))->assertOk();

    $ganti = PenggantianKeterlambatan::query()->sole();

    expect($ganti->target_pulang)->toBe('16:50:00')
        ->and($ganti->batas_pulang)->toBe('16:55:00')
        ->and($ganti->terpenuhi)->toBeTrue();
});

it('allows an early checkout after the pegawai confirms the warning', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 15:30:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), [
            ...payloadStorePresensi('keluar'),
            'konfirmasi_pulang_cepat' => '1',
        ])
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('type', 'keluar')
        ->assertJsonPath('data.jam_keluar', '15:30');

    expect(Presensi::query()->sole()->jam_keluar)->toBe('15:30:00');
});

it('keeps half day dinas luar out of early checkout even with confirmation', function () {
    [$user, $pegawai] = akunStorePresensi();
    jadwalkanStorePresensi($pegawai, shiftStorePresensi());
    buatDlSetengahStorePresensi($pegawai);

    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));
    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('masuk'))
        ->assertCreated();

    $this->travelTo(CarbonImmutable::parse('2026-11-25 12:00:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), [
            ...payloadStorePresensi('keluar'),
            'konfirmasi_pulang_cepat' => '1',
        ])
        ->assertStatus(409)
        ->assertJsonPath('type', 'dl_setengah');

    expect(Presensi::query()->sole()->jam_keluar)->toBeNull();
});

it('accepts wfh attendance outside the radius even when the wfh shift is missing', function () {
    [$user, $pegawai] = akunStorePresensi();
    $pegawai->kelompokWfh()->create(['kelompok' => 'A', 'mulai' => '2000-01-01']);
    $kantor = JamKerja::factory()->create(['kode' => 'JK02', 'nama' => 'Kantor']);
    jadwalkanStorePresensi($pegawai, $kantor);
    aturRollingWfhStore();

    // JWFH sengaja tidak dibuat: keputusan WFH tetap berlaku untuk radius.
    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi(koordinat: koordinatLuarPresensi()))
        ->assertCreated()
        ->assertJsonPath('status', 'success');
});

it('accepts an early clock-in when the wfh shift opens later', function () {
    [$user, $pegawai] = akunStorePresensi();
    $pagi = JamKerja::factory()->create([
        'kode' => 'PAGI',
        'nama' => 'Shift Pagi',
        'awal_masuk' => '05:30:00',
        'jam_masuk' => '06:00:00',
        'akhir_masuk' => '07:00:00',
        'jam_pulang' => '14:00:00',
    ]);
    JamKerja::factory()->create(['kode' => 'JK02', 'nama' => 'Kantor']);
    JamKerja::factory()->create([
        'kode' => 'JWFH',
        'nama' => 'Work From Home',
        'awal_masuk' => '07:00:00',
        'jam_masuk' => '07:30:00',
        'akhir_masuk' => '09:30:00',
        'jam_pulang' => '16:30:00',
        'wfh' => true,
    ]);
    $pegawai->kelompokWfh()->create(['kelompok' => 'A', 'mulai' => '2000-01-01']);
    jadwalkanStorePresensi($pegawai, $pagi);
    aturRollingWfhStore();

    // 05:45 sudah boleh absen di shift asli, walau JWFH baru buka 07:00.
    $this->travelTo(CarbonImmutable::parse('2026-11-25 05:45:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi())
        ->assertCreated();

    expect(Presensi::query()->sole()->jamKerja?->kode)->toBe('PAGI');
});

it('records checkout after midnight for a wfh night shift', function () {
    [$user, $pegawai] = akunStorePresensi();
    $malam = JamKerja::factory()->create([
        'kode' => 'JMLM',
        'nama' => 'Shift Malam',
        'awal_masuk' => '21:00:00',
        'jam_masuk' => '22:00:00',
        'akhir_masuk' => '23:00:00',
        'jam_pulang' => '06:00:00',
    ]);
    JamKerja::factory()->create(['kode' => 'JK02', 'nama' => 'Kantor']);
    JamKerja::factory()->create(['kode' => 'JWFH', 'nama' => 'Work From Home', 'wfh' => true]);
    $pegawai->kelompokWfh()->create(['kelompok' => 'A', 'mulai' => '2000-01-01']);
    jadwalkanStorePresensi($pegawai, $malam, 'Rabu');
    jadwalkanStorePresensi($pegawai, $malam, 'Kamis');
    WfhHari::query()->create(['kelompok' => 'A', 'hari' => 'Rabu']);
    WfhHari::query()->create(['kelompok' => 'B', 'hari' => 'Rabu']);
    aturRollingWfhStore();

    // Di luar radius: WFH hari Rabu membolehkan absen dari rumah.
    $this->travelTo(CarbonImmutable::parse('2026-11-25 22:05:00', 'Asia/Jakarta'));
    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi(koordinat: koordinatLuarPresensi()))->assertCreated();

    // Shift malam tidak diganti JWFH, jadi absen pulang setelah tengah malam
    // tetap menemukan baris kemarin.
    expect(Presensi::query()->sole()->jamKerja?->kode)->toBe('JMLM');

    // Kamis bukan hari pola, tetapi keputusan WFH mengikuti tanggal presensi
    // (Rabu), jadi absen pulang dari rumah tetap diterima.
    $this->travelTo(CarbonImmutable::parse('2026-11-26 06:05:00', 'Asia/Jakarta'));
    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar', koordinat: koordinatLuarPresensi()))
        ->assertOk();

    expect(Presensi::query()->sole()->jam_keluar)->toBe('06:05:00');
});

it('lets a wfh employee check out at the weekday closing time', function () {
    [$user, $pegawai] = akunStorePresensi();
    $jk01 = shiftStorePresensi();
    JamKerja::factory()->create([
        'kode' => 'JWFH',
        'nama' => 'Work From Home',
        'awal_masuk' => '07:00:00',
        'jam_masuk' => '07:30:00',
        'akhir_masuk' => '09:30:00',
        'jam_pulang' => '16:30:00',
        'wfh' => true,
    ]);
    $pegawai->kelompokWfh()->create(['kelompok' => 'A', 'mulai' => '2000-01-01']);
    jadwalkanStorePresensi($pegawai, $jk01);
    WfhHari::query()->create(['kelompok' => 'A', 'hari' => 'Rabu']);
    aturRollingWfhStore();

    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    // Rabu 16:05: jam pulang WFH mengikuti JK01 (16:00), bukan JWFH (16:30).
    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:05:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertOk();
});

it('keeps the closing time recorded at check-in when the master shift changes', function () {
    [$user, $pegawai] = akunStorePresensi();
    $jk01 = shiftStorePresensi();
    $jwfH = JamKerja::factory()->create([
        'kode' => 'JWFH',
        'nama' => 'Work From Home',
        'awal_masuk' => '07:00:00',
        'jam_masuk' => '07:30:00',
        'akhir_masuk' => '09:30:00',
        'jam_pulang' => '16:30:00',
        'wfh' => true,
    ]);
    $pegawai->kelompokWfh()->create(['kelompok' => 'A', 'mulai' => '2000-01-01']);
    jadwalkanStorePresensi($pegawai, $jk01);
    WfhHari::query()->create(['kelompok' => 'A', 'hari' => 'Rabu']);
    aturRollingWfhStore();

    $this->actingAs($user)->postJson(route('presensi.store'), payloadStorePresensi())->assertCreated();

    // Master JWFH diubah setelah pegawai absen masuk: jam yang tercatat
    // (16:00 dari JK01) tetap dipakai, pegawai tidak terkunci sampai 17:00.
    $jwfH->update(['jam_pulang' => '17:00:00']);
    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:05:00', 'Asia/Jakarta'));

    $this->actingAs($user)
        ->postJson(route('presensi.store'), payloadStorePresensi('keluar'))
        ->assertOk();
});
