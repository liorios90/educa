<?php

namespace App\Http\Requests;

use App\Enums\Apariencia;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAparienciaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'apariencia' => ['required', Rule::enum(Apariencia::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'apariencia.required' => 'Elige una apariencia.',
            'apariencia.enum' => 'Elige claro, oscuro o la apariencia del sistema.',
        ];
    }
}
