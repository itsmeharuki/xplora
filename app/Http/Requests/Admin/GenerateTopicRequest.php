<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;

class GenerateTopicRequest extends UploadTopicDocumentRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('manage-content') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->hasFile('document') || $this->filled('upload_id')) {
            return parent::rules();
        }

        return [
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'title' => ['required', 'string', 'max:120'],
            'short_description' => ['required', 'string', 'max:500'],
            'authoring_mode' => ['sometimes', 'required', 'in:ai,manual'],
        ];
    }
}
