<?php

namespace App\Http\Requests;

use App\Actions\Wfh\TentukanShiftEfektifAction;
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
            'wfh_aktif' => ['sometimes', 'boolean'],
            'wfh_minggu_acuan' => ['required', 'date_format:Y-m-d'],
            'wfh_kelompok_acuan' => ['required', Rule::in(TentukanShiftEfektifAction::KELOMPOK)],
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
            'wfh_kelompok_acuan.in' => 'Kelompok acuan harus A atau B.',
        ];
    }
}
