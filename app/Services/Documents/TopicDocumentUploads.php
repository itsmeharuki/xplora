<?php

namespace App\Services\Documents;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class TopicDocumentUploads
{
    /** @return array{id: string, chunk_bytes: int} */
    public function start(int $userId, string $name, int $size): array
    {
        $id = (string) Str::uuid();
        $disk = Storage::disk('local');
        $directory = $this->directory($userId, $id);
        if (! $disk->put($directory.'/metadata.json', json_encode([
            'name' => $name, 'size' => $size, 'created_at' => now()->timestamp,
        ], JSON_THROW_ON_ERROR)) || ! $disk->put($directory.'/document', '')) {
            throw new RuntimeException('The upload could not be started.');
        }

        return ['id' => $id, 'chunk_bytes' => (int) config('xplora.documents.chunk_bytes')];
    }

    /** @return array{offset: int, complete: bool} */
    public function append(int $userId, string $id, int $offset, UploadedFile $chunk): array
    {
        return Cache::lock('document-upload:'.$userId.':'.$id, 60)->block(5, function () use ($userId, $id, $offset, $chunk): array {
            $metadata = $this->metadata($userId, $id);
            $path = Storage::disk('local')->path($this->directory($userId, $id).'/document');
            abort_unless(is_file($path), 404);
            $output = fopen($path, 'c+b');
            if ($output === false) {
                throw new RuntimeException('The upload could not be opened.');
            }
            try {
                $size = fstat($output)['size'];
                $bytes = $chunk->getSize();
                if ($offset < $size && $offset + $bytes <= $size) {
                    fseek($output, $offset);
                    if (hash_equals(hash('sha256', fread($output, $bytes)), hash_file('sha256', $chunk->getPathname()))) {
                        return ['offset' => $size, 'complete' => $size === $metadata['size']];
                    }
                }
                if ($offset !== $size || $bytes < 1 || $size + $bytes > $metadata['size']) {
                    throw ValidationException::withMessages(['document' => 'The upload chunk does not match the expected position or file size. Please retry the upload.']);
                }
                fseek($output, $size);
                $input = fopen($chunk->getPathname(), 'rb');
                try {
                    $written = stream_copy_to_stream($input, $output);
                } finally {
                    fclose($input);
                }
                if ($written !== $bytes) {
                    ftruncate($output, $size);
                    throw new RuntimeException('The upload chunk could not be saved.');
                }
                $size += $bytes;

                return ['offset' => $size, 'complete' => $size === $metadata['size']];
            } finally {
                fclose($output);
            }
        });
    }

    public function file(int $userId, string $id): UploadedFile
    {
        $metadata = $this->metadata($userId, $id);
        $path = Storage::disk('local')->path($this->directory($userId, $id).'/document');
        clearstatcache(true, $path);
        if (! is_file($path) || filesize($path) !== $metadata['size']) {
            throw ValidationException::withMessages(['document' => 'The document upload is incomplete. Please finish uploading before creating the lesson.']);
        }

        return new UploadedFile($path, $metadata['name'], test: true);
    }

    public function discard(int $userId, string $id): void
    {
        Storage::disk('local')->deleteDirectory($this->directory($userId, $id));
    }

    public function prune(): int
    {
        $disk = Storage::disk('local');
        $count = 0;
        foreach ($disk->directories('topic-uploads') as $owner) {
            if (! ctype_digit(basename($owner))) {
                continue;
            }
            foreach ($disk->directories($owner) as $directory) {
                $id = basename($directory);
                if (! Str::isUuid($id)) {
                    continue;
                }
                $path = $directory.'/metadata.json';
                if ($disk->exists($path)) {
                    $metadata = json_decode($disk->get($path), true);
                    if (is_int($metadata['created_at'] ?? null) && $metadata['created_at'] < now()->subDay()->timestamp) {
                        $this->discard((int) basename($owner), $id);
                        $count++;
                    }
                }
            }
        }

        return $count;
    }

    /** @return array{name: string, size: int, created_at: int} */
    private function metadata(int $userId, string $id): array
    {
        $disk = Storage::disk('local');
        $path = $this->directory($userId, $id).'/metadata.json';
        abort_unless($disk->exists($path), 404);
        $metadata = json_decode($disk->get($path), true, flags: JSON_THROW_ON_ERROR);
        if ($metadata['created_at'] < now()->subDay()->timestamp) {
            $this->discard($userId, $id);
            throw ValidationException::withMessages(['document' => 'This upload expired. Please upload the document again.']);
        }

        return $metadata;
    }

    private function directory(int $userId, string $id): string
    {
        abort_unless(Str::isUuid($id), 404);

        return 'topic-uploads/'.$userId.'/'.$id;
    }
}
