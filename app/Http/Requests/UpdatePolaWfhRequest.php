<?php

namespace App\Http\Requests;

use App\Models\KonfigurasiJamKerja;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi pola hari WFH per kelompok. Hari yang tidak dicentang berarti
 * kelompok tersebut tidak WFH pada hari itu; kelompok tanpa centang sama
 * sekali berarti WFH setiap hari kerja.
 */
class UpdatePolaWfhRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['pola' => (array) $this->input('pola', [])]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'pola' => ['array'],
            'pola.*' => ['array'],
            'pola.*.*' => [Rule::in(KonfigurasiJamKerja::HARI)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pola.array' => 'Format pola hari tidak valid.',
            'pola.*.array' => 'Format pola hari tidak valid.',
            'pola.*.*.in' => 'Ada nama hari yang tidak dikenal.',
        ];
    }
}
