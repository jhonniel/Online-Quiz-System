<?php

namespace App\Console\Commands;

use App\Models\File;
use App\Support\FileStorageSearch;
use Illuminate\Console\Command;

class IndexFileStoragePdfTextCommand extends Command
{
    protected $signature = 'files:index-pdf-text
                            {--force : Re-index PDFs that already have search_text}
                            {--limit=0 : Max files to process (0 = all)}';

    protected $description = 'Extract searchable text from File Storage PDFs into search_text';

    public function handle(): int
    {
        $force = (bool) $this->option('force');
        $limit = max(0, (int) $this->option('limit'));

        $query = File::query()
            ->where('type', 'file')
            ->where(function ($q) {
                $q->where('mime_type', 'like', '%pdf%')
                    ->orWhere('original_name', 'like', '%.pdf')
                    ->orWhere('name', 'like', '%.pdf');
            })
            ->orderBy('id');

        if (! $force) {
            $query->where(function ($q) {
                $q->whereNull('search_text')->orWhere('search_text', '');
            });
        }

        if ($limit > 0) {
            $query->limit($limit);
        }

        $files = $query->get();
        if ($files->isEmpty()) {
            $this->info('No PDF files need indexing.');

            return self::SUCCESS;
        }

        $this->info('Indexing '.$files->count().' PDF file(s)…');
        $bar = $this->output->createProgressBar($files->count());
        $bar->start();

        $indexed = 0;
        foreach ($files as $file) {
            $before = (string) ($file->search_text ?? '');
            FileStorageSearch::indexFile($file);
            $file->refresh();
            if ((string) ($file->search_text ?? '') !== '' && (string) $file->search_text !== $before) {
                $indexed++;
            } elseif ($force && (string) ($file->search_text ?? '') !== '') {
                $indexed++;
            }
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info("Done. Indexed or refreshed text for {$indexed} file(s).");

        return self::SUCCESS;
    }
}
