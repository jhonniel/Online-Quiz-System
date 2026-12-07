<?php

namespace App\Jobs;

use App\Models\File;
use App\Support\FileStorageSearch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class IndexFileStoragePdfText implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public int $fileId)
    {
    }

    public function handle(): void
    {
        $file = File::query()->find($this->fileId);
        if (! $file) {
            return;
        }

        FileStorageSearch::indexFile($file);
    }
}
