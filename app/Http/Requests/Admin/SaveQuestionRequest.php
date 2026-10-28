<?php

namespace App\Http\Requests\Admin;

use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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

        $rules = [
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
        $topic = $this->route('topic') ?? $this->route('question')?->topic;
        if ($topic?->isManuallyAuthored()) {
            $rules['type'] = ['required', 'in:multiple_choice,numeric,true_false'];
            $rules['explanation'] = ['required', 'string', 'max:1000'];
            $rules['in_evaluation'] = ['required', 'accepted'];
            $rules['prompt'][] = Rule::unique('questions', 'prompt')->where('topic_id', $topic->id)->ignore($this->route('question')?->id);
            if ($this->input('type') === 'multiple_choice') {
                $rules['choices'] = ['required', 'array', 'list', 'size:4'];
                $rules['choices.*.label'][] = 'distinct:ignore_case';
            } else {
                $rules['choices'] = ['prohibited'];
                $rules['correct_answer'] = $this->input('type') === 'numeric'
                    ? ['required', 'string', 'numeric'] : ['required', 'in:true,false'];
            }
        }

        return $rules;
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
        return count(array_filter($this->input('choices', []), fn (array $choice): bool => ! empty($choice['is_correct']))) === 1;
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
