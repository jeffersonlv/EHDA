<?php

namespace App\Http\Requests\Products;

use App\Models\Segment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SegmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $current = $this->route('segment');

        return [
            'name' => [
                'required',
                'string',
                'max:80',
                Rule::unique('segments', 'name')
                    ->where('company_id', $this->user()->company_id)
                    ->ignore($current instanceof Segment ? $current->getKey() : null),
            ],
        ];
    }
}
