<?php

namespace App\Http\Requests;

use App\Actions\Wfh\TentukanShiftEfektifAction;
use App\Actions\Wfh\TugaskanKelompokWfhMassalAction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Permintaan penugasan kelompok WFH massal dari halaman Konfigurasi (#187).
 * Mode menentukan apakah kelompok lama ditambah, diganti, atau dilepas.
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
     * ('') menjadi null sebelum validasi; kembalikan ke array supaya aturan `in`
     * dan tipe array di action tetap konsisten.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'kelompok' => (array) $this->input('kelompok', []),
            'mode' => $this->input('mode', TugaskanKelompokWfhMassalAction::MODE_GANTI),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $mode = (string) $this->input('mode');

        return [
            'pegawai_ids' => ['required', 'array', 'min:1'],
            'pegawai_ids.*' => ['integer', 'exists:pegawai,id'],
            'mode' => ['required', Rule::in(TugaskanKelompokWfhMassalAction::mode())],
            'kelompok' => [
                'array',
                Rule::requiredIf($mode !== TugaskanKelompokWfhMassalAction::MODE_LEPAS),
            ],
            'kelompok.*' => ['string', Rule::in(app(TentukanShiftEfektifAction::class)->semuaGrup())],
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
            'mode.required' => 'Tindakan penugasan wajib dipilih.',
            'mode.in' => 'Tindakan penugasan tidak dikenal.',
            'kelompok.required' => 'Pilih minimal satu kelompok tujuan, atau gunakan tindakan "Lepas semua kelompok".',
            'kelompok.*.in' => 'Ada kelompok tujuan yang tidak dikenal.',
        ];
    }
}
