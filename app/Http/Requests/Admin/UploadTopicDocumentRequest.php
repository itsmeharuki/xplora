<?php

namespace App\Http\Requests\Admin;

use App\Services\Documents\DocumentTextExtractor;
use App\Services\Documents\TopicDocumentUploads;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use ZipArchive;

class UploadTopicDocumentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->hasFile('document') && is_string($this->input('upload_id'))
            && Str::isUuid($this->input('upload_id'))) {
            $this->files->set('document', app(TopicDocumentUploads::class)->file($this->user()->id, $this->input('upload_id')));
            $this->convertedFiles = null;
        }
    }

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
        $extension = strtolower($this->file('document')?->getClientOriginalExtension() ?? '');
        $type = in_array($extension, ['docx', 'docs'], true) ? 'docx,zip' : $extension;

        return [
            'term_id' => [$this->route('topic') ? 'sometimes' : 'required', 'integer', 'exists:terms,id'],
            'upload_id' => ['nullable', 'uuid'],
            'document' => ['required', 'file', 'mimes:'.(in_array($type, ['pdf', 'docx,zip', 'txt'], true) ? $type : 'pdf,docx,txt'), 'extensions:'.implode(',', DocumentTextExtractor::extensions()), 'max:'.(int) ceil(config('xplora.documents.max_bytes') / 1024)],
        ];
    }

    /** @return list<\Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $file = $this->file('document');
            if ($validator->errors()->has('document') || $file === null
                || ! in_array(strtolower($file->getClientOriginalExtension()), ['docx', 'docs'], true)) {
                return;
            }
            $archive = new ZipArchive;
            if ($archive->open($file->getPathname()) !== true) {
                $validator->errors()->add('document', 'Upload a valid DOCX Word document.');

                return;
            }
            try {
                $entry = $archive->statName('word/document.xml');
                if ($entry === false || $entry['size'] > config('xplora.documents.max_bytes')) {
                    $validator->errors()->add('document', 'Upload a valid DOCX Word document.');
                }
            } finally {
                $archive->close();
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'document.required' => 'Choose a lesson document to upload.',
            'document.mimes' => 'Upload a supported lesson document: '.implode(', ', DocumentTextExtractor::extensions()).'.',
            'document.max' => 'The document must be 5 GB or smaller.',
        ];
    }
}
