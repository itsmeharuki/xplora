<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SubmitActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $topic = $this->route('topic');
        $activity = $topic?->publishedActivity();

        return $activity !== null
            && $topic->isPublished();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'answers' => ['required', 'array'],
            'answers.*' => ['nullable', 'numeric'],
        ];
    }
}
