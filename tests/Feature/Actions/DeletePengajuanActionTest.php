<?php

use App\Actions\Pengajuan\DeletePengajuanAction;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
 * Hapus pengajuan harus membaca ulang status di dalam transaksi: model yang
 * sudah basi tidak boleh menghapus pengajuan yang baru saja diputuskan
 * request lain (race delete vs approve).
 */
it('deletes a pending pengajuan', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => Pegawai::factory()->create()->id,
        'status' => 'pending',
    ]);

    expect(app(DeletePengajuanAction::class)($admin, $pengajuan))->toBeTrue()
        ->and(Pengajuan::query()->find($pengajuan->id))->toBeNull();
});

it('refuses to delete an approved pengajuan even from a stale pending model', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => Pegawai::factory()->create()->id,
        'status' => 'pending',
    ]);

    // Model basi: masih menganggap statusnya pending.
    $basi = Pengajuan::query()->findOrFail($pengajuan->id);
    $pengajuan->update(['status' => 'approved']);

    expect(fn () => app(DeletePengajuanAction::class)($admin, $basi))
        ->toThrow(AuthorizationException::class)
        ->and(Pengajuan::query()->find($pengajuan->id))->not->toBeNull();
});
