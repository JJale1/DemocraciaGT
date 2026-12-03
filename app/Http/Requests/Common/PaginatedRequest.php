<?php

declare(strict_types=1);

namespace App\Http\Requests\Common;

use App\Support\Pagination;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base de los endpoints paginados: `per_page` con techo explícito para que la app
 * no pueda pedir páginas desmesuradas y `page` siempre positivo.
 */
abstract class PaginatedRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    protected function paginationRules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.Pagination::MAX_PER_PAGE],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    protected function paginationMessages(): array
    {
        return [
            'per_page.integer' => 'El tamaño de página debe ser un número entero.',
            'per_page.min' => 'El tamaño de página debe ser al menos 1.',
            'per_page.max' => 'El tamaño de página no puede superar '.Pagination::MAX_PER_PAGE.'.',
            'page.integer' => 'La página debe ser un número entero.',
            'page.min' => 'La página debe ser al menos 1.',
        ];
    }
}
