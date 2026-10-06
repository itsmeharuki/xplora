<?php

namespace App\Http\Requests\Admin;

use App\Enums\ContentStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveLessonRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:120'],
            'introduction' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', 'in:'.implode(',', array_column(ContentStatus::cases(), 'value'))],
            'sections' => ['sometimes', 'array', 'max:30'],
            'sections.*.title' => ['nullable', 'string', 'max:120'],
            'sections.*.body' => ['required', 'string', 'max:5000'],
            'video_title' => ['nullable', 'string', 'max:120'],
            'video_url' => ['nullable', 'url', 'max:300'],
            'video_duration_seconds' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'auto_video' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sections.*.body.required' => 'Every section needs content.',
            'video_url.url' => 'Enter a valid video URL (for example a YouTube link).',
        ];
    }
}
