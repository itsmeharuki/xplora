<?php

namespace App\Http\Requests\Admin;

use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-content') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $types = implode(',', array_column(QuestionType::cases(), 'value'));

        return [
            'type' => ['required', 'in:'.$types],
            'prompt' => ['required', 'string', 'max:1000'],
            'explanation' => ['nullable', 'string', 'max:1000'],
            'points' => ['required', 'integer', 'min:1', 'max:100'],
            'status' => ['required', 'in:'.implode(',', array_column(ContentStatus::cases(), 'value'))],
            'correct_answer' => ['required_without:choices', 'nullable', 'string', 'max:500'],
            'choices' => ['sometimes', 'array', 'min:2', 'max:8'],
            'choices.*.label' => ['required', 'string', 'max:200'],
            'choices.*.value' => ['nullable', 'string', 'max:200'],
            'choices.*.is_correct' => ['sometimes', 'boolean'],
            'in_evaluation' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'choices.min' => 'Add at least two choices.',
            'correct_answer.required_without' => 'Provide the correct answer.',
        ];
    }

    /**
     * Question ids that must contain a single correct choice.
     */
    public function hasCorrectChoice(): bool
    {
        foreach ($this->input('choices', []) as $choice) {
            if (! empty($choice['is_correct'])) {
                return true;
            }
        }

        return false;
    }

    public function correctChoiceIndex(): int
    {
        foreach ($this->input('choices', []) as $index => $choice) {
            if (! empty($choice['is_correct'])) {
                return (int) $index;
            }
        }

        return -1;
    }
}
