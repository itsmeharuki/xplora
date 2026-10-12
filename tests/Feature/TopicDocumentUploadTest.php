<?php

namespace Tests\Feature;

use App\Jobs\ImportTopicDocument;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCurriculum;
use Tests\TestCase;
use ZipArchive;

class TopicDocumentUploadTest extends TestCase
{
    use BuildsCurriculum;
    use RefreshDatabase;

    public function test_docs_word_documents_are_accepted_and_unrelated_zip_files_are_rejected(): void
    {
        Storage::fake('local');
        Bus::fake([ImportTopicDocument::class]);
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->contentAdmin()->create());
        $path = Storage::disk('local')->path('word.docs');
        $archive = new ZipArchive;
        $archive->open($path, ZipArchive::CREATE);
        $archive->addFromString('word/document.xml', '<document>Readable Word lesson about addition.</document>');
        $archive->close();
        $this->post('/admin/topics', ['term_id' => $term->id, 'document' => new UploadedFile($path, 'Lesson.docs', test: true)])
            ->assertRedirect()->assertSessionHasNoErrors();
        Bus::assertDispatchedTimes(ImportTopicDocument::class, 1);
        $other = Storage::disk('local')->path('other.docs');
        $archive->open($other, ZipArchive::CREATE);
        $archive->addFromString('unrelated.txt', 'Not a Word document.');
        $archive->close();
        $this->post('/admin/topics', ['term_id' => $term->id, 'document' => new UploadedFile($other, 'Other.docs', test: true)])
            ->assertSessionHasErrors('document');
        $this->assertDatabaseCount('topics', 1);
    }

    public function test_private_chunks_are_assembled_and_imported_once_without_a_large_request(): void
    {
        Storage::fake('local');
        Bus::fake([ImportTopicDocument::class]);
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->contentAdmin()->create());
        $text = 'Linear equations: subtract 2 from both sides.';
        $id = $this->postJson('/admin/topic-document-uploads', ['name' => 'Lesson.txt', 'extension' => 'txt', 'size' => strlen($text)])
            ->assertCreated()->json('id');
        $this->postJson('/admin/topics', ['term_id' => $term->id, 'upload_id' => $id])->assertUnprocessable()->assertJsonValidationErrors('document');
        $first = substr($text, 0, 20);
        $this->postJson('/admin/topic-document-uploads/'.$id, ['offset' => 0, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', $first)])
            ->assertOk()->assertJsonPath('offset', 20)->assertJsonPath('complete', false);
        $this->postJson('/admin/topic-document-uploads/'.$id, ['offset' => 0, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', $first)])
            ->assertOk()->assertJsonPath('offset', 20);
        $this->postJson('/admin/topic-document-uploads/'.$id, ['offset' => 0, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', 'different')])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->postJson('/admin/topic-document-uploads/'.$id, ['offset' => 20, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', substr($text, 20))])
            ->assertOk()->assertJsonPath('complete', true);
        $this->post('/admin/topics', ['term_id' => $term->id, 'upload_id' => $id])->assertRedirect()->assertSessionHas('success');
        $topic = Topic::sole();
        $this->assertSame($text, Storage::disk('local')->get($topic->document['path']));
        Bus::assertDispatchedTimes(ImportTopicDocument::class, 1);
        $this->postJson('/admin/topics', ['term_id' => $term->id, 'upload_id' => $id])->assertNotFound();
    }

    public function test_five_gigabytes_is_allowed_and_larger_files_are_rejected(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->contentAdmin()->create());
        $this->postJson('/admin/topic-document-uploads', ['name' => 'Large.txt', 'extension' => 'txt', 'size' => 5368709120])->assertCreated();
        $this->postJson('/admin/topic-document-uploads', ['name' => 'Large.txt', 'extension' => 'txt', 'size' => 5368709121])
            ->assertUnprocessable()->assertJsonValidationErrors('size');
    }

    public function test_uploads_require_content_access_and_are_isolated_between_admins(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $this->postJson('/admin/topic-document-uploads', ['name' => 'Lesson.txt', 'extension' => 'txt', 'size' => 20])->assertForbidden();
        $this->actingAs(User::factory()->contentAdmin()->create());
        $id = $this->postJson('/admin/topic-document-uploads', ['name' => 'Lesson.txt', 'extension' => 'txt', 'size' => 20])->assertCreated()->json('id');
        $this->actingAs(User::factory()->contentAdmin()->create());
        $this->postJson('/admin/topic-document-uploads/'.$id, ['offset' => 0, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', 'private lesson')])->assertNotFound();
        $this->deleteJson('/admin/topic-document-uploads/../../outside')->assertNotFound();
    }

    public function test_chunk_limits_and_completed_content_type_are_enforced(): void
    {
        Storage::fake('local');
        Bus::fake([ImportTopicDocument::class]);
        $term = $this->makeTerm();
        $this->actingAs(User::factory()->contentAdmin()->create());
        $id = $this->postJson('/admin/topic-document-uploads', ['name' => 'Lesson.docx', 'extension' => 'docx', 'size' => 4])->assertCreated()->json('id');
        $this->postJson('/admin/topic-document-uploads/'.$id, ['offset' => 0, 'chunk' => UploadedFile::fake()->create('chunk.bin', 1025)])
            ->assertUnprocessable()->assertJsonValidationErrors('chunk');
        $this->postJson('/admin/topic-document-uploads/'.$id, ['offset' => 0, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', 'text')])->assertOk();
        $this->postJson('/admin/topics', ['term_id' => $term->id, 'upload_id' => $id])->assertUnprocessable()->assertJsonValidationErrors('document');
        Bus::assertNotDispatched(ImportTopicDocument::class);
        $this->assertDatabaseCount('topics', 0);
    }

    public function test_expired_uploads_are_removed_and_cannot_be_finished(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->contentAdmin()->create());
        $id = $this->postJson('/admin/topic-document-uploads', ['name' => 'Lesson.txt', 'extension' => 'txt', 'size' => 20])->assertCreated()->json('id');
        $this->travel(25)->hours();
        $this->postJson('/admin/topic-document-uploads/'.$id, ['offset' => 0, 'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', 'lesson')])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
        Storage::disk('local')->assertMissing('topic-uploads/'.auth()->id().'/'.$id.'/metadata.json');
        $this->travelBack();
    }

    public function test_scheduled_cleanup_removes_expired_uploads_and_preserves_active_uploads(): void
    {
        Storage::fake('local');
        $admin = User::factory()->contentAdmin()->create();
        $this->actingAs($admin);
        $old = $this->postJson('/admin/topic-document-uploads', ['name' => 'Old.txt', 'extension' => 'txt', 'size' => 20])->assertCreated()->json('id');
        $this->travel(25)->hours();
        $active = $this->postJson('/admin/topic-document-uploads', ['name' => 'Active.txt', 'extension' => 'txt', 'size' => 20])->assertCreated()->json('id');
        $this->artisan('documents:prune-uploads')->assertSuccessful();
        Storage::disk('local')->assertMissing('topic-uploads/'.$admin->id.'/'.$old.'/metadata.json');
        Storage::disk('local')->assertExists('topic-uploads/'.$admin->id.'/'.$active.'/metadata.json');
        $this->travelBack();
    }
}
