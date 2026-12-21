<?php

namespace App\Services;

use App\Models\File;
use App\Models\User;
use App\Support\FileStorageSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileStorageService
{
    public function list(?string $folderUuid, string $search, int $perPage = 20): array
    {
        $folder = $folderUuid ? $this->findFolderByUuid($folderUuid) : null;
        $search = trim($search);
        $isSearch = $search !== '';

        $query = File::query()
            ->with(['folder'])
            ->withCount('sharedWith')
            ->orderBy('type', 'desc')
            ->orderBy('name');

        if ($isSearch) {
            FileStorageSearch::apply($query, $search);
        } elseif ($folder) {
            $query->where('folder_id', $folder->id);
        } else {
            $query->whereNull('folder_id');
        }

        /** @var LengthAwarePaginator $paginator */
        $paginator = $query->paginate($perPage)->appends([
            'folder_uuid' => $folderUuid,
            'search' => $search !== '' ? $search : null,
        ]);

        return [
            'folder' => $folder ? $this->serialize($folder) : null,
            'breadcrumbs' => $this->breadcrumbs($folder),
            'items' => collect($paginator->items())->map(fn (File $item) => $this->serialize($item))->values()->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    public function findByUuid(string $uuid): File
    {
        return File::query()->withCount('sharedWith')->where('uuid', $uuid)->firstOrFail();
    }

    public function findFolderByUuid(string $uuid): File
    {
        return File::query()->withCount('sharedWith')->where('uuid', $uuid)->where('type', 'folder')->firstOrFail();
    }

    public function createFolder(string $name, ?string $parentUuid, ?string $description, int $ownerId): File
    {
        $parent = $parentUuid ? $this->findFolderByUuid($parentUuid) : null;
        $this->assertUniqueName($name, 'folder', $parent?->id);

        return File::create([
            'name' => $name,
            'original_name' => null,
            'path' => '',
            'type' => 'folder',
            'mime_type' => null,
            'size' => null,
            'folder_id' => $parent?->id,
            'uploaded_by' => $ownerId,
            'description' => $description,
        ]);
    }

    public function storeUpload(UploadedFile $uploaded, ?string $folderUuid, ?string $description, int $ownerId): File
    {
        $folder = $folderUuid ? $this->findFolderByUuid($folderUuid) : null;
        $originalName = $uploaded->getClientOriginalName();
        $displayName = pathinfo($originalName, PATHINFO_FILENAME) ?: $originalName;
        $this->assertUniqueName($displayName, 'file', $folder?->id);

        $mimeType = (string) $uploaded->getMimeType();
        $size = (int) $uploaded->getSize();
        $extension = $uploaded->getClientOriginalExtension();
        $filename = Str::random(40).($extension !== '' ? '.'.$extension : '');

        [$disk, $fileDir] = $this->storageLocation($folder);
        $path = $uploaded->storeAs($fileDir, $filename, $disk);

        $thumbnailPath = null;
        if (str_starts_with($mimeType, 'image/')) {
            try {
                $thumbnailPath = $this->generateThumbnail($uploaded, $fileDir, $disk);
            } catch (\Throwable) {
                $thumbnailPath = null;
            }
        }

        $file = File::create([
            'name' => $displayName,
            'original_name' => $originalName,
            'path' => $path,
            'thumbnail_path' => $thumbnailPath,
            'type' => 'file',
            'mime_type' => $mimeType,
            'size' => $size,
            'folder_id' => $folder?->id,
            'uploaded_by' => $ownerId,
            'description' => $description,
        ]);

        FileStorageSearch::dispatchPdfIndex($file);

        return $file;
    }

    public function update(File $file, string $name, ?string $description): File
    {
        $this->assertUniqueName($name, $file->type, $file->folder_id, $file->id);

        $file->update([
            'name' => $name,
            'description' => $description,
        ]);

        return $file->refresh();
    }

    public function destroy(File $file): void
    {
        DB::transaction(function () use ($file) {
            $this->deleteRecursive($file);
        });
    }

    /**
     * @return array<int, array{name: string, email: string}>
     */
    public function searchShareUsers(string $search, int $limit = 20): array
    {
        $search = trim($search);
        $query = User::query()->orderBy('name');

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($inner) use ($like) {
                $inner->where('name', 'like', $like)->orWhere('email', 'like', $like);
            });
        }

        return $query
            ->limit($limit)
            ->get(['name', 'email'])
            ->map(fn (User $user) => [
                'name' => (string) $user->name,
                'email' => (string) $user->email,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{is_public: bool, public_url: string|null, users: array<int, array{name: string, email: string, can_view: bool, can_upload: bool}>}
     */
    public function shareDetails(File $file): array
    {
        $users = $file->sharedWith()
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'name' => (string) $user->name,
                'email' => (string) $user->email,
                'can_view' => (bool) $user->pivot->can_view,
                'can_upload' => (bool) $user->pivot->can_upload,
            ])
            ->values()
            ->all();

        return [
            'is_public' => (bool) $file->is_public,
            'public_url' => $file->public_share_url,
            'users' => $users,
        ];
    }

    public function setPublic(File $file, bool $isPublic): File
    {
        $file->update(['is_public' => $isPublic]);

        return $file->refresh();
    }

    public function shareWithEmail(File $file, string $email, bool $canView, bool $canUpload, int $grantedBy): void
    {
        $user = $this->findUserByEmail($email);
        $canUpload = $file->isFolder() ? $canUpload : false;

        DB::table('file_user_permissions')->updateOrInsert(
            [
                'file_id' => $file->id,
                'user_id' => $user->id,
            ],
            [
                'can_view' => $canView,
                'can_upload' => $canUpload,
                'granted_by' => $grantedBy,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    public function unshareEmail(File $file, string $email): void
    {
        $user = $this->findUserByEmail($email);

        DB::table('file_user_permissions')
            ->where('file_id', $file->id)
            ->where('user_id', $user->id)
            ->delete();
    }

    public function download(File $file): StreamedResponse
    {
        if ($file->isFolder()) {
            abort(404, 'Cannot download a folder.');
        }

        $downloadName = $file->original_name ?: $file->name;
        $mimeType = $file->mime_type ?: 'application/octet-stream';

        foreach (['digitalocean', 'public'] as $diskName) {
            try {
                $disk = Storage::disk($diskName);
                if (! $file->path || ! $disk->exists($file->path)) {
                    continue;
                }

                $stream = $disk->readStream($file->path);
                if (! $stream) {
                    continue;
                }

                return response()->streamDownload(function () use ($stream) {
                    fpassthru($stream);
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }, $downloadName, [
                    'Content-Type' => $mimeType,
                ]);
            } catch (\Throwable) {
                continue;
            }
        }

        abort(404, 'File not found.');
    }

    /**
     * @return array<string, mixed>
     */
    public function serialize(File $file): array
    {
        $file->loadMissing('folder');

        return [
            'uuid' => $file->uuid,
            'name' => $file->name,
            'original_name' => $file->original_name,
            'type' => $file->type,
            'mime_type' => $file->mime_type,
            'size' => $file->size,
            'formatted_size' => $file->formatted_size,
            'description' => $file->description,
            'folder_uuid' => $file->folder?->uuid,
            'is_public' => (bool) $file->is_public,
            'shared_count' => (int) ($file->shared_with_count ?? $file->sharedWith()->count()),
            'created_at' => optional($file->created_at)?->toIso8601String(),
            'updated_at' => optional($file->updated_at)?->toIso8601String(),
        ];
    }

    /**
     * @return array<int, array{uuid: string|null, name: string}>
     */
    private function breadcrumbs(?File $folder): array
    {
        $crumbs = [];
        $current = $folder;

        while ($current) {
            array_unshift($crumbs, [
                'uuid' => $current->uuid,
                'name' => $current->name,
            ]);
            $current = $current->folder;
        }

        return $crumbs;
    }

    private function assertUniqueName(string $name, string $type, ?int $folderId, ?int $ignoreId = null): void
    {
        $existing = File::query()
            ->where('folder_id', $folderId)
            ->where('type', $type)
            ->where('name', $name)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists();

        if ($existing) {
            throw ValidationException::withMessages([
                'name' => 'A '.$type.' with this name already exists in this location.',
            ]);
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function storageLocation(?File $folder): array
    {
        $assetRoot = trim((string) env('DIGITALOCEAN_SPACES_ROOT_PATH', ''), '/');
        $fileDir = $assetRoot ? $assetRoot.'/file-storage' : 'file-storage';

        if ($folder) {
            $folderPath = $this->folderPath($folder);
            if ($folderPath !== '') {
                $fileDir .= '/'.$folderPath;
            }
        }

        return [$this->assetDisk(), $fileDir];
    }

    private function assetDisk(): string
    {
        $cfg = config('filesystems.disks.digitalocean', []);
        $configured = filled($cfg['key'] ?? null)
            && filled($cfg['secret'] ?? null)
            && filled($cfg['bucket'] ?? null)
            && filled($cfg['endpoint'] ?? null);

        return $configured ? 'digitalocean' : 'public';
    }

    private function folderPath(File $folder): string
    {
        $path = [];
        $current = $folder;

        while ($current && $current->isFolder()) {
            $path[] = $current->id.'_'.Str::slug($current->name);
            $current = $current->folder;
        }

        return implode('/', array_reverse($path));
    }

    private function deleteRecursive(File $file): void
    {
        if ($file->isFolder()) {
            foreach ($file->children()->get() as $child) {
                $this->deleteRecursive($child);
            }
        } else {
            foreach (['digitalocean', 'public'] as $disk) {
                try {
                    if ($file->path && Storage::disk($disk)->exists($file->path)) {
                        Storage::disk($disk)->delete($file->path);
                    }
                } catch (\Throwable) {
                    // Keep going so the database record can still be removed.
                }
            }

            if (! empty($file->thumbnail_path)) {
                foreach (['digitalocean', 'public'] as $disk) {
                    try {
                        if (Storage::disk($disk)->exists($file->thumbnail_path)) {
                            Storage::disk($disk)->delete($file->thumbnail_path);
                        }
                    } catch (\Throwable) {
                        // Ignore missing thumbnails.
                    }
                }
            }
        }

        DB::table('file_user_permissions')->where('file_id', $file->id)->delete();
        $file->delete();
    }

    private function generateThumbnail(UploadedFile $file, string $fileDir, string $disk): ?string
    {
        if (! extension_loaded('gd') && ! extension_loaded('imagick')) {
            return null;
        }

        $imageContent = file_get_contents($file->getRealPath());
        $image = @imagecreatefromstring($imageContent ?: '');
        if (! $image) {
            return null;
        }

        $originalWidth = imagesx($image);
        $originalHeight = imagesy($image);
        $ratio = min(300 / $originalWidth, 300 / $originalHeight);
        $thumbWidth = (int) ($originalWidth * $ratio);
        $thumbHeight = (int) ($originalHeight * $ratio);

        $thumbnail = imagecreatetruecolor($thumbWidth, $thumbHeight);
        imagealphablending($thumbnail, false);
        imagesavealpha($thumbnail, true);
        $transparent = imagecolorallocatealpha($thumbnail, 255, 255, 255, 127);
        imagefilledrectangle($thumbnail, 0, 0, $thumbWidth, $thumbHeight, $transparent);
        imagecopyresampled($thumbnail, $image, 0, 0, 0, 0, $thumbWidth, $thumbHeight, $originalWidth, $originalHeight);

        $thumbnailFilename = 'thumb_'.Str::random(40).'.jpg';
        $thumbnailPath = trim($fileDir, '/').'/thumbnails/'.$thumbnailFilename;
        $tempPath = sys_get_temp_dir().'/'.$thumbnailFilename;
        imagejpeg($thumbnail, $tempPath, 85);
        Storage::disk($disk)->put($thumbnailPath, file_get_contents($tempPath) ?: '');

        imagedestroy($image);
        imagedestroy($thumbnail);
        @unlink($tempPath);

        return $thumbnailPath;
    }

    private function findUserByEmail(string $email): User
    {
        $user = User::query()->whereRaw('LOWER(email) = ?', [strtolower(trim($email))])->first();
        if (! $user) {
            throw ValidationException::withMessages([
                'email' => 'No Infosoft user matches that email.',
            ]);
        }

        return $user;
    }
}
