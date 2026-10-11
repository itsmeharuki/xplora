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
            && $topic->isPublished()
            && ($this->user()?->can('view', $topic) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'answers' => ['required', 'array'],
            // Rounds can be arithmetic (number), true/false or multiple choice
            // (text), so any scalar is accepted. Grading validates the value.
            'answers.*' => [
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_scalar($value)) {
                        $fail('Each answer must be a number or some text.');
                    }
                },
            ],
        ];
    }
}
