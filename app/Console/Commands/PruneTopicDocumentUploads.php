<?php

namespace App\Console\Commands;

use App\Services\Documents\TopicDocumentUploads;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('documents:prune-uploads')]
#[Description('Remove unfinished lesson uploads older than one day')]
class PruneTopicDocumentUploads extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(TopicDocumentUploads $uploads): int
    {
        $this->info('Removed '.$uploads->prune().' expired document uploads.');

        return self::SUCCESS;
    }
}
