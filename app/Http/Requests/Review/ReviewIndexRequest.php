<?php

declare(strict_types=1);

namespace App\Http\Requests\Review;

use App\Http\Requests\Common\PaginatedRequest;

class ReviewIndexRequest extends PaginatedRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return $this->paginationRules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->paginationMessages();
    }
}
