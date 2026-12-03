<?php

declare(strict_types=1);

namespace App\Http\Requests\Review;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'candidate_id' => [
                'required',
                'integer',
                Rule::exists('candidates', 'id')->whereNull('deleted_at'),
            ],
            'rating' => ['required', 'integer', 'between:1,5'],
            'title' => ['sometimes', 'nullable', 'string', 'max:150'],
            'body' => [
                'required',
                'string',
                'max:5000',
                // La base exige `char_length(btrim(body)) >= 10`: validar el texto
                // recortado evita que un cuerpo de sólo espacios acabe en un 500.
                function (string $attribute, mixed $value, Closure $fail): void {
                    // El cast a string de un array/objeto provocaba un 500 por
                    // "Array to string conversion": primero se valida el tipo.
                    if (! is_string($value)) {
                        return;
                    }

                    if (mb_strlen(trim($value)) < 10) {
                        $fail('La reseña debe tener al menos 10 caracteres útiles.');
                    }
                },
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'candidate_id.required' => 'Debes indicar el candidato que vas a reseñar.',
            'candidate_id.exists' => 'El candidato indicado no existe.',
            'rating.required' => 'La calificación es obligatoria.',
            'rating.between' => 'La calificación debe estar entre 1 y 5.',
            'title.max' => 'El título no puede superar los 150 caracteres.',
            'body.string' => 'La reseña debe ser texto.',
            'body.max' => 'La reseña no puede superar los 5000 caracteres.',
            'body.required' => 'El texto de la reseña es obligatorio.',
            'body.max' => 'La reseña no puede superar los 5000 caracteres.',
        ];
    }
}
