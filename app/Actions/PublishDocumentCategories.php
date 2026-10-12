<?php

namespace App\Actions;

use App\Enums\ContentStatus;
use App\Models\Topic;
use Illuminate\Support\Facades\DB;

class PublishDocumentCategories
{
    public function handle(Topic $topic): bool
    {
        $sourceId = $topic->document['source_topic_id'] ?? $topic->id;

        return DB::transaction(function () use ($topic, $sourceId): bool {
            $source = Topic::whereKey($sourceId)->lockForUpdate()->first();
            if ($source === null || ! ($source->document['auto_publish'] ?? false)
                || ($source->document['path'] ?? null) !== ($topic->document['path'] ?? null)) {
                return false;
            }
            $categories = Topic::where('document->source_topic_id', $sourceId)
                ->where('document->path', $source->document['path'])->where('status', '!=', ContentStatus::Archived->value)->orderBy('id')->lockForUpdate()->get();
            if ($categories->isEmpty()) {
                return false;
            }
            foreach ($categories as $category) {
                if (! in_array($category->status, [ContentStatus::Draft, ContentStatus::Published], true) || ($category->document['status'] ?? null) !== 'ready'
                    || $category->lesson === null || ! $category->lesson->sections()->exists()) {
                    return false;
                }
                $hash = GenerateTopicEvaluation::sourceHash($category);
                $quiz = $category->evaluations()->whereIn('generator', ['ai', 'source'])->where('source_hash', $hash)->first();
                $game = $category->activities()->where('configuration->source_hash', $hash)->first();
                if ($quiz === null || $quiz->questions()->count() < GenerateTopicEvaluation::requiredQuestionCount($category)
                    || $game === null || $game->rounds() === []) {
                    return false;
                }
            }
            foreach ($categories as $category) {
                $hash = GenerateTopicEvaluation::sourceHash($category);
                $category->lesson->update(['status' => ContentStatus::Published]);
                $category->evaluations()->where('source_hash', $hash)->update(['status' => ContentStatus::Published]);
                $category->activities()->where('configuration->source_hash', $hash)->update(['status' => ContentStatus::Published]);
                $category->update(['status' => ContentStatus::Published, 'document' => [...$category->document, 'auto_publish' => false, 'published_at' => now()->toIso8601String()]]);
            }

            return true;
        });
    }
}
