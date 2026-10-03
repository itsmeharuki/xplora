<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SubmitEvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $topic = $this->route('topic');
        $evaluation = $topic?->publishedEvaluation();

        return $evaluation !== null
            && ($this->user()?->can('attempt', $evaluation) ?? false);
    }

    /**
     * Answers are untrusted payloads: grading happens on the server.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'answers' => ['required', 'array'],
            'answers.*' => ['nullable'],
            'client_token' => ['nullable', 'uuid'],
        ];
    }
}
