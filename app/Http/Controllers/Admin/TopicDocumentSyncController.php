<?php

namespace App\Http\Controllers\Admin;

use App\Actions\SyncTopicDocument;
use App\Http\Controllers\Controller;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TopicDocumentSyncController extends Controller
{
    public function show(Topic $topic, SyncTopicDocument $sync): JsonResponse
    {
        $this->authorize('manage-content');

        return response()->json($sync->status($topic));
    }

    public function store(Request $request, Topic $topic, SyncTopicDocument $sync): JsonResponse
    {
        $this->authorize('manage-content');

        return response()->json($sync->step($topic, $request->user()));
    }
}
