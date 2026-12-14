<?php

namespace App\Http\Requests;

use App\Actions\Wfh\TentukanShiftEfektifAction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreJadwalWfhRequest extends FormRequest
{
    public function __construct(
        private readonly TentukanShiftEfektifAction $tentukanShift,
    ) {}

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
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'kelompok' => ['required', 'string', Rule::in($this->tentukanShift->daftarGrup())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tanggal.required' => 'Tanggal WFH wajib diisi.',
            'tanggal.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'kelompok.required' => 'Kelompok WFH wajib dipilih.',
            'kelompok.in' => 'Kelompok WFH harus salah satu dari daftar kelompok.',
        ];
    }
}
