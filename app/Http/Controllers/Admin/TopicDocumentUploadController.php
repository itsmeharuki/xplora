<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Documents\DocumentTextExtractor;
use App\Services\Documents\TopicDocumentUploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TopicDocumentUploadController extends Controller
{
    public function store(Request $request, TopicDocumentUploads $uploads): JsonResponse
    {
        $this->authorize('manage-content');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'not_regex:~[/\\\\]~'],
            'size' => ['required', 'integer', 'min:1', 'max:'.config('xplora.documents.max_bytes')],
            'extension' => ['required', Rule::in(DocumentTextExtractor::extensions())],
        ]);
        abort_unless(strtolower(pathinfo($data['name'], PATHINFO_EXTENSION)) === $data['extension'], 422);

        return response()->json($uploads->start($request->user()->id, $data['name'], (int) $data['size']), 201);
    }

    public function update(Request $request, string $upload, TopicDocumentUploads $uploads): JsonResponse
    {
        $this->authorize('manage-content');
        $data = $request->validate([
            'offset' => ['required', 'integer', 'min:0', 'max:'.config('xplora.documents.max_bytes')],
            'chunk' => ['required', 'file', 'max:'.(int) ceil(config('xplora.documents.chunk_bytes') / 1024)],
        ]);

        return response()->json($uploads->append($request->user()->id, $upload, (int) $data['offset'], $request->file('chunk')));
    }

    public function destroy(Request $request, string $upload, TopicDocumentUploads $uploads): JsonResponse
    {
        $this->authorize('manage-content');
        $uploads->discard($request->user()->id, $upload);

        return response()->json(['deleted' => true]);
    }
}
