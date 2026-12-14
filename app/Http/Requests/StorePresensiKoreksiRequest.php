<?php

namespace App\Http\Requests;

use App\Models\JamKerja;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Validasi tambah presensi manual. Baris hadir wajib punya shift; jam boleh
 * kosong (mis. hanya absen masuk) dan dinormalisasi ke H:i:s.
 */
class StorePresensiKoreksiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'id_pegawai' => ['required', 'integer', 'exists:pegawai,id'],
            'id_jam_kerja' => ['nullable', 'integer', 'exists:jam_kerja,id', 'required_if:status,hadir'],
            'tgl_presensi' => ['required', 'date', $this->aturanUnik()],
            'jam_masuk' => ['nullable', 'date_format:H:i:s'],
            'jam_keluar' => ['nullable', 'date_format:H:i:s'],
            'status' => ['required', Rule::in(['hadir', 'cuti', 'sakit', 'dl'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_pegawai.required' => 'Pegawai wajib dipilih.',
            'id_pegawai.exists' => 'Pegawai tidak ditemukan.',
            'id_jam_kerja.required_if' => 'Shift wajib dipilih untuk status hadir.',
            'id_jam_kerja.exists' => 'Shift tidak ditemukan.',
            'tgl_presensi.required' => 'Tanggal presensi wajib diisi.',
            'tgl_presensi.unique' => 'Pegawai ini sudah punya presensi pada tanggal tersebut.',
            'jam_masuk.date_format' => 'Jam masuk harus berformat HH:MM atau HH:MM:SS.',
            'jam_keluar.date_format' => 'Jam keluar harus berformat HH:MM atau HH:MM:SS.',
            'status.in' => 'Status presensi tidak dikenal.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $masuk = $this->input('jam_masuk');
                $keluar = $this->input('jam_keluar');

                if ($this->input('status') !== 'hadir'
                    || ! is_string($masuk) || $masuk === ''
                    || ! is_string($keluar) || $keluar === '') {
                    return;
                }

                $shift = JamKerja::query()->find($this->input('id_jam_kerja'));
                $lintasHari = $shift instanceof JamKerja && $shift->jam_pulang <= $shift->jam_masuk;

                // Shift malam: pulang setelah tengah malam memang lebih kecil
                // dari jam masuk, jadi aturan urutan jam tidak berlaku.
                if (! $lintasHari && $keluar < $masuk) {
                    $validator->errors()->add(
                        'jam_keluar',
                        'Jam keluar tidak boleh lebih awal dari jam masuk, kecuali shift melewati tengah malam.',
                    );
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'jam_masuk' => $this->normalisasiJam($this->input('jam_masuk')),
            'jam_keluar' => $this->normalisasiJam($this->input('jam_keluar')),
        ]);
    }

    protected function aturanUnik(): Unique
    {
        return Rule::unique('presensi', 'tgl_presensi')
            ->where(fn ($query) => $query->where('id_pegawai', $this->input('id_pegawai')));
    }

    private function normalisasiJam(mixed $nilai): ?string
    {
        if (! is_string($nilai) || $nilai === '') {
            return null;
        }

        return strlen($nilai) === 5 ? $nilai.':00' : $nilai;
    }
}
