<?php

namespace App\Http\Requests\Admin;

use App\Enums\ContentStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class SaveTopicRequest extends FormRequest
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
        return [
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'title' => ['required', 'string', 'max:120'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'learning_objective' => ['nullable', 'string', 'max:500'],
            'estimated_minutes' => ['required', 'integer', 'min:1', 'max:240'],
            'order' => ['required', 'integer', 'min:0', 'max:1000'],
            'status' => ['required', 'in:'.implode(',', array_column(ContentStatus::cases(), 'value'))],
        ];
    }

    public function slug(): string
    {
        return Str::slug($this->validated('title'));
    }
}
