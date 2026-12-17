<?php

namespace App\Http\Requests;

use App\Actions\Wfh\TentukanShiftEfektifAction;
use App\Models\JamKerja;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWfhRequest extends FormRequest
{
    /**
     * Route sudah dilindungi middleware role:admin dan policy konfigurasi.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'wfh_aktif' => [
                'sometimes',
                'boolean',
                /*
                 * Rolling hanya bermakna bila shift JWFH (WFH) dan JK02
                 * (kantor) tersedia. Tanpa keduanya, pegawai WFH bisa
                 * mendapat shift kantor dan ditolak radius saat absen dari
                 * rumah.
                 */
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                        return;
                    }

                    $kurang = [];
                    $shiftWfh = JamKerja::query()
                        ->where('kode', TentukanShiftEfektifAction::KODE_SHIFT_WFH)
                        ->first();

                    if ($shiftWfh === null) {
                        $kurang[] = TentukanShiftEfektifAction::KODE_SHIFT_WFH;
                    } elseif (! $shiftWfh->wfh) {
                        $kurang[] = TentukanShiftEfektifAction::KODE_SHIFT_WFH.' (tandai boleh WFH)';
                    }

                    if (! JamKerja::query()->where('kode', TentukanShiftEfektifAction::KODE_SHIFT_KANTOR)->exists()) {
                        $kurang[] = TentukanShiftEfektifAction::KODE_SHIFT_KANTOR;
                    }

                    if ($kurang !== []) {
                        $fail('Rolling WFH butuh master shift '.implode(', ', $kurang).'. Lengkapi dulu di menu Jam Kerja.');
                    }
                },
            ],
            'wfh_minggu_acuan' => ['required', 'date_format:Y-m-d'],
            'wfh_grup' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (TentukanShiftEfektifAction::parseGrup(is_string($value) ? $value : null) === []) {
                        $fail('Daftar kelompok minimal berisi satu kode.');
                    }
                },
            ],
            'wfh_grup_acara' => [
                'nullable',
                'string',
                'max:100',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $teks = is_string($value) ? trim($value) : '';

                    if ($teks !== '' && TentukanShiftEfektifAction::parseGrup($teks) === []) {
                        $fail('Daftar kelompok acara tidak valid. Gunakan kode huruf/angka tanpa spasi, dipisah koma.');
                    }
                },
            ],
            'wfh_kelompok_acuan' => [
                'required',
                'string',
                Rule::in(TentukanShiftEfektifAction::parseGrup((string) $this->input('wfh_grup'))),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'wfh_aktif.boolean' => 'Status rolling WFH tidak valid.',
            'wfh_minggu_acuan.required' => 'Tanggal acuan minggu wajib diisi.',
            'wfh_minggu_acuan.date_format' => 'Format tanggal acuan harus YYYY-MM-DD.',
            'wfh_kelompok_acuan.required' => 'Kelompok acuan wajib dipilih.',
            'wfh_kelompok_acuan.in' => 'Kelompok acuan harus salah satu dari daftar kelompok.',
            'wfh_grup.required' => 'Daftar kelompok wajib diisi.',
            'wfh_grup.max' => 'Daftar kelompok maksimal 100 karakter.',
        ];
    }
}
