<?php

namespace App\Http\Requests\Admin;

use App\Services\Documents\DocumentTextExtractor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UploadTopicDocumentRequest extends FormRequest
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
        return [
            'term_id' => [$this->route('topic') ? 'sometimes' : 'required', 'integer', 'exists:terms,id'],
            'document' => ['required', 'file', 'mimes:'.implode(',', DocumentTextExtractor::extensions()), 'extensions:'.implode(',', DocumentTextExtractor::extensions()), 'max:10240'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'document.required' => 'Choose a lesson document to upload.',
            'document.mimes' => 'Upload a supported lesson document: '.implode(', ', DocumentTextExtractor::extensions()).'.',
            'document.max' => 'The document must be 10 MB or smaller.',
        ];
    }
}
