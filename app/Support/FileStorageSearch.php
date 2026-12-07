<?php

namespace App\Support;

use App\Jobs\IndexFileStoragePdfText;
use App\Models\File;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * File Storage browse search: folder names, filenames, descriptions, and PDF text.
 */
final class FileStorageSearch
{
    public const MAX_PDF_BYTES = 25 * 1024 * 1024; // 25MB parse cap

    public const MAX_STORED_CHARS = 200000;

    public static function apply(Builder $query, string $search): Builder
    {
        $term = trim($search);
        if ($term === '') {
            return $query;
        }

        $like = '%'.self::escapeLike($term).'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('name', 'like', $like)
                ->orWhere('original_name', 'like', $like)
                ->orWhere('description', 'like', $like)
                ->orWhere('search_text', 'like', $like);
        });
    }

    /**
     * Restrict a global search query to items the user owns, can view via share, or that sit in accessible folders.
     */
    public static function scopeVisibleToUser(Builder $query, int $userId): Builder
    {
        $folderIds = self::accessibleFolderIdsForUser($userId);

        return $query->where(function (Builder $q) use ($userId, $folderIds) {
            $q->where('uploaded_by', $userId)
                ->orWhereHas('sharedWith', function (Builder $sq) use ($userId) {
                    $sq->where('user_id', $userId)->where('can_view', true);
                });

            if ($folderIds !== []) {
                $q->orWhereIn('folder_id', $folderIds)
                    ->orWhereIn('id', $folderIds);
            }
        });
    }

    /**
     * @return list<int>
     */
    public static function accessibleFolderIdsForUser(int $userId): array
    {
        $seed = File::query()
            ->where('type', 'folder')
            ->where(function (Builder $q) use ($userId) {
                $q->where('uploaded_by', $userId)
                    ->orWhereHas('sharedWith', function (Builder $sq) use ($userId) {
                        $sq->where('user_id', $userId)->where('can_view', true);
                    });
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $all = [];
        $queue = $seed;
        while ($queue !== []) {
            $batch = array_values(array_diff($queue, $all));
            if ($batch === []) {
                break;
            }
            foreach ($batch as $id) {
                $all[] = $id;
            }
            $queue = File::query()
                ->where('type', 'folder')
                ->whereIn('folder_id', $batch)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return $all;
    }

    public static function dispatchPdfIndex(File $file): void
    {
        if ($file->type !== 'file' || ! self::isPdf($file)) {
            return;
        }

        try {
            IndexFileStoragePdfText::dispatch($file->id);
        } catch (\Throwable $e) {
            // Queue may be sync/unavailable — index inline as fallback.
            self::indexFile($file);
            Log::warning('File Storage PDF index dispatch failed; ran inline', [
                'file_id' => $file->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    public static function isPdf(File $file): bool
    {
        $mime = strtolower((string) ($file->mime_type ?? ''));
        if ($mime === 'application/pdf' || str_contains($mime, 'pdf')) {
            return true;
        }

        $name = strtolower((string) ($file->original_name ?: $file->name));

        return str_ends_with($name, '.pdf');
    }

    /**
     * Extract and persist searchable text for a PDF file (best-effort).
     */
    public static function indexFile(File $file): void
    {
        if ($file->type !== 'file' || ! self::isPdf($file) || blank($file->path)) {
            return;
        }

        try {
            $text = self::extractPdfTextFromStorage((string) $file->path, (int) ($file->size ?? 0));
            if ($text === null || $text === '') {
                return;
            }

            $file->forceFill([
                'search_text' => self::normalizeStoredText($text),
            ])->saveQuietly();
        } catch (\Throwable $e) {
            Log::warning('File Storage PDF text index failed', [
                'file_id' => $file->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public static function extractPdfTextFromStorage(string $path, int $size = 0): ?string
    {
        if ($size > 0 && $size > self::MAX_PDF_BYTES) {
            return null;
        }

        $bytes = null;
        foreach (['digitalocean', 'public'] as $disk) {
            try {
                if (Storage::disk($disk)->exists($path)) {
                    $bytes = Storage::disk($disk)->get($path);
                    break;
                }
            } catch (\Throwable) {
                // try next disk
            }
        }

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        if (strlen($bytes) > self::MAX_PDF_BYTES) {
            return null;
        }

        return self::extractPdfTextFromBytes($bytes);
    }

    public static function extractPdfTextFromBytes(string $bytes): ?string
    {
        if (! class_exists(\Smalot\PdfParser\Parser::class)) {
            return self::extractPdfTextFallback($bytes);
        }

        try {
            $parser = new \Smalot\PdfParser\Parser;
            $pdf = $parser->parseContent($bytes);
            $text = trim((string) $pdf->getText());

            return $text !== '' ? $text : self::extractPdfTextFallback($bytes);
        } catch (\Throwable) {
            return self::extractPdfTextFallback($bytes);
        }
    }

    /**
     * Lightweight fallback when the parser package is unavailable or fails.
     */
    private static function extractPdfTextFallback(string $bytes): ?string
    {
        $chunks = [];
        if (preg_match_all('/\\((?:\\\\.|[^\\\\)]){2,}\\)/', $bytes, $matches)) {
            foreach ($matches[0] as $match) {
                $inner = substr($match, 1, -1);
                $inner = str_replace(
                    ['\\\\', '\\(', '\\)', '\\n', '\\r', '\\t'],
                    ['\\', '(', ')', "\n", "\r", "\t"],
                    $inner
                );
                $inner = preg_replace('/[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F]/', '', $inner) ?? $inner;
                $inner = trim($inner);
                if ($inner !== '' && preg_match('/[A-Za-z0-9]/', $inner)) {
                    $chunks[] = $inner;
                }
            }
        }

        $text = trim(implode(' ', $chunks));

        return $text !== '' ? $text : null;
    }

    public static function normalizeStoredText(string $text): string
    {
        $text = preg_replace('/\\s+/u', ' ', $text) ?? $text;
        $text = trim($text);

        if (mb_strlen($text) > self::MAX_STORED_CHARS) {
            $text = mb_substr($text, 0, self::MAX_STORED_CHARS);
        }

        return $text;
    }
}
