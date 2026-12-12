<?php

namespace App\Http\Requests\Community;

use App\Domain\Community\Models\ReviewReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', Rule::in(ReviewReport::REASONS)],
            'details' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
