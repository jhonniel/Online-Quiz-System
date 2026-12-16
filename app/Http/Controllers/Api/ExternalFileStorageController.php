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
