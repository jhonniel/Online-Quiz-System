<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExternalApiKey;
use App\Models\User;
use App\Services\FileStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExternalFileStorageController extends Controller
{
    public function __construct(private readonly FileStorageService $fileStorage)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'folder_uuid' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $payload = $this->fileStorage->list(
            $validated['folder_uuid'] ?? null,
            (string) ($validated['search'] ?? '')
        );

        return response()->json([
            'success' => true,
            'data' => $payload,
        ]);
    }

    public function show(string $uuid): JsonResponse
    {
        $file = $this->fileStorage->findByUuid($uuid);

        return response()->json([
            'success' => true,
            'data' => $this->fileStorage->serialize($file),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:5242880'],
            'folder_uuid' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'file.max' => 'The file size must not exceed 5GB.',
        ]);

        $file = $this->fileStorage->storeUpload(
            $request->file('file'),
            $validated['folder_uuid'] ?? null,
            $validated['description'] ?? null,
            $this->ownerId($request)
        );

        return response()->json([
            'success' => true,
            'message' => 'File uploaded successfully.',
            'data' => $this->fileStorage->serialize($file),
        ], 201);
    }

    public function storeFolder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'folder_uuid' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $folder = $this->fileStorage->createFolder(
            $validated['name'],
            $validated['folder_uuid'] ?? null,
            $validated['description'] ?? null,
            $this->ownerId($request)
        );

        return response()->json([
            'success' => true,
            'message' => 'Folder created successfully.',
            'data' => $this->fileStorage->serialize($folder),
        ], 201);
    }

    public function update(Request $request, string $uuid): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $file = $this->fileStorage->update(
            $this->fileStorage->findByUuid($uuid),
            $validated['name'],
            $validated['description'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => ucfirst($file->type).' updated successfully.',
            'data' => $this->fileStorage->serialize($file),
        ]);
    }

    public function destroy(string $uuid): JsonResponse
    {
        $file = $this->fileStorage->findByUuid($uuid);
        $type = $file->type;
        $this->fileStorage->destroy($file);

        return response()->json([
            'success' => true,
            'message' => ucfirst($type).' deleted successfully.',
        ]);
    }

    public function download(string $uuid): StreamedResponse
    {
        return $this->fileStorage->download($this->fileStorage->findByUuid($uuid));
    }

    public function shareUsers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'users' => $this->fileStorage->searchShareUsers((string) ($validated['search'] ?? '')),
            ],
        ]);
    }

    public function shareDetails(string $uuid): JsonResponse
    {
        $file = $this->fileStorage->findByUuid($uuid);

        return response()->json([
            'success' => true,
            'data' => $this->fileStorage->shareDetails($file),
        ]);
    }

    public function updatePublic(Request $request, string $uuid): JsonResponse
    {
        $validated = $request->validate([
            'is_public' => ['required', 'boolean'],
        ]);

        $file = $this->fileStorage->setPublic(
            $this->fileStorage->findByUuid($uuid),
            (bool) $validated['is_public']
        );

        return response()->json([
            'success' => true,
            'message' => $file->is_public
                ? 'Public link enabled. Anyone with the link can view without logging in.'
                : 'Public link disabled.',
            'data' => $this->fileStorage->shareDetails($file),
        ]);
    }

    public function share(Request $request, string $uuid): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:191'],
            'can_view' => ['sometimes', 'boolean'],
            'can_upload' => ['sometimes', 'boolean'],
        ]);

        $file = $this->fileStorage->findByUuid($uuid);
        $this->fileStorage->shareWithEmail(
            $file,
            $validated['email'],
            (bool) ($validated['can_view'] ?? true),
            (bool) ($validated['can_upload'] ?? false),
            $this->ownerId($request)
        );

        return response()->json([
            'success' => true,
            'message' => ucfirst($file->type).' shared successfully.',
            'data' => $this->fileStorage->shareDetails($file->refresh()),
        ]);
    }

    public function unshare(Request $request, string $uuid): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:191'],
        ]);

        $file = $this->fileStorage->findByUuid($uuid);
        $this->fileStorage->unshareEmail($file, $validated['email']);

        return response()->json([
            'success' => true,
            'message' => 'Sharing permission removed successfully.',
            'data' => $this->fileStorage->shareDetails($file->refresh()),
        ]);
    }

    private function ownerId(Request $request): int
    {
        $apiKey = $request->attributes->get('external_api_key');
        if ($apiKey instanceof ExternalApiKey && $apiKey->created_by) {
            return (int) $apiKey->created_by;
        }

        $adminId = User::query()->where('role', 'admin')->orderBy('id')->value('id');
        if ($adminId) {
            return (int) $adminId;
        }

        throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
            'success' => false,
            'message' => 'No owner account is available for File Storage API uploads.',
        ], 503));
    }
}
