<?php

namespace App\Http\Requests;

use App\Actions\Wfh\TentukanShiftEfektifAction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Permintaan penugasan kelompok WFH massal dari halaman Konfigurasi (#187).
 * Dipakai admin untuk memindahkan banyak pegawai ke kelompok A/B atau
 * mengosongkan kelompoknya dalam satu kali aksi.
 */
class UpdateKelompokWfhMassalRequest extends FormRequest
{
    /**
     * Route sudah dilindungi middleware role:admin dan policy konfigurasi.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Middleware ConvertEmptyStringsToNull mengubah pilihan "Kosongkan kelompok"
     * ('') menjadi null sebelum validasi; kembalikan ke '' supaya aturan `in`
     * dan tipe string di action tetap konsisten.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['kelompok' => (array) $this->input('kelompok', [])]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'pegawai_ids' => ['required', 'array', 'min:1'],
            'pegawai_ids.*' => ['integer', 'exists:pegawai,id'],
            'kelompok' => ['present', 'array'],
            'kelompok.*' => ['string', Rule::in(app(TentukanShiftEfektifAction::class)->daftarGrup())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pegawai_ids.required' => 'Pilih minimal satu pegawai yang akan dikelompokkan.',
            'pegawai_ids.min' => 'Pilih minimal satu pegawai yang akan dikelompokkan.',
            'pegawai_ids.*.exists' => 'Ada pegawai yang tidak ditemukan di daftar.',
            'kelompok.present' => 'Tujuan kelompok wajib dipilih.',
            'kelompok.*.in' => 'Ada kelompok tujuan yang tidak dikenal.',
        ];
    }
}
