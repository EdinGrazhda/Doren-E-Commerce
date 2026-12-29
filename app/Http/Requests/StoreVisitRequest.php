<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreVisitRequest extends FormRequest
{
    /** Only the shop's own pages may report a visit. Old browsers do not send this header. */
    public function authorize(): bool
    {
        return in_array($this->header('Sec-Fetch-Site', 'same-origin'), ['same-origin', 'none'], true);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'path' => ['required', 'string', 'max:191'],
            'entry' => ['required', 'boolean'],
            'referrer' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
