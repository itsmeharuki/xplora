<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SaveManualActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-content') ?? false;
    }

    /** @return array<string, array<string>> */
    public function rules(): array
    {
        $minimum = $this->route('topic')?->isPublished() ? 10 : 0;

        return [
            'title' => ['required', 'string', 'max:120'],
            'flashcards' => ['present', 'array', 'list', 'min:'.$minimum, 'max:20'],
            'flashcards.*' => ['array:term,definition,hint'],
            'flashcards.*.term' => ['required', 'string', 'max:200', 'distinct:ignore_case'],
            'flashcards.*.definition' => ['required', 'string', 'max:1000'],
            'flashcards.*.hint' => ['nullable', 'string', 'max:500'],
            'matching_game' => ['present', 'array', 'list', 'min:'.$minimum, 'max:20'],
            'matching_game.*' => ['array:item,match'],
            'matching_game.*.item' => ['required', 'string', 'max:300', 'distinct:ignore_case'],
            'matching_game.*.match' => ['required', 'string', 'max:1000', 'distinct:ignore_case'],
        ];
    }
}
