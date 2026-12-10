<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBatasAkhirPulangRequest extends FormRequest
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
            'batas_akhir_pulang' => ['nullable', 'date_format:H:i'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'batas_akhir_pulang.date_format' => 'Batas jam terakhir harus berformat HH:MM.',
        ];
    }
}
