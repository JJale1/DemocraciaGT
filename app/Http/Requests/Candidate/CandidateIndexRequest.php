<?php

declare(strict_types=1);

namespace App\Http\Requests\Candidate;

use App\Enums\CandidateOffice;
use App\Http\Requests\Common\PaginatedRequest;
use Illuminate\Validation\Rule;

class CandidateIndexRequest extends PaginatedRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'department_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->whereNull('deleted_at'),
            ],
            'office' => ['sometimes', 'nullable', Rule::enum(CandidateOffice::class)],
            'party_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('political_parties', 'id')->whereNull('deleted_at'),
            ],
            'period' => ['sometimes', 'nullable', 'string', 'regex:/^\d{4}-\d{4}$/'],
            ...$this->paginationRules(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'search.max' => 'La búsqueda no puede superar los 100 caracteres.',
            'department_id.exists' => 'El departamento indicado no existe.',
            'office.enum' => 'El cargo indicado no es válido.',
            'party_id.exists' => 'El partido indicado no existe.',
            'period.regex' => 'El período debe tener el formato AAAA-AAAA.',
            ...$this->paginationMessages(),
        ];
    }
}
