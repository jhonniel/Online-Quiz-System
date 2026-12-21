<?php

namespace Tests\Feature;

use App\Models\ExternalApiKey;
use App\Models\File;
use App\Models\Setting;
use App\Models\User;
use App\Support\ExternalApiAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExternalFileStorageApiTest extends TestCase
{
    use RefreshDatabase;

    private string $plainKey;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'filesystems.disks.digitalocean.key' => 'testing-key',
            'filesystems.disks.digitalocean.secret' => 'testing-secret',
            'filesystems.disks.digitalocean.bucket' => 'testing-bucket',
            'filesystems.disks.digitalocean.endpoint' => 'https://testing.example',
        ]);
        Storage::fake('digitalocean');

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();

        $this->plainKey = 'oqs_'.Str::random(48);
        ExternalApiKey::query()->create([
            'name' => 'File Storage Integration',
            'created_by' => $this->admin->id,
            'key_prefix' => substr($this->plainKey, 0, 12),
            'key_hash' => hash('sha256', $this->plainKey),
            'is_active' => true,
        ]);
    }

    public function test_file_storage_crud_is_denied_until_admin_grants_access(): void
    {
        Setting::set('external_api_enabled', 'enabled', 'text');

        $this->withApiKey()
            ->getJson('/api/file-storage')
            ->assertForbidden()
            ->assertJsonPath('code', 'API_ACCESS_NOT_GRANTED');
    }

    public function test_granted_external_system_can_crud_file_storage_with_uuids(): void
    {
        Setting::set('external_api_enabled', 'enabled', 'text');
        Setting::set(ExternalApiAccess::SETTING_KEY, $this->fileStorageRouteKeys(), 'json');

        $folderResponse = $this->withApiKey()
            ->postJson('/api/file-storage/folders', [
                'name' => 'Contracts',
                'description' => 'Shared folder',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Contracts')
            ->assertJsonMissingPath('data.id');

        $folderUuid = $folderResponse->json('data.uuid');
        $this->assertNotEmpty($folderUuid);

        $uploadResponse = $this->withApiKey()
            ->post('/api/file-storage', [
                'folder_uuid' => $folderUuid,
                'description' => 'Signed copy',
                'file' => UploadedFile::fake()->create('agreement.pdf', 20, 'application/pdf'),
            ], [
                'X-API-Key' => $this->plainKey,
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.original_name', 'agreement.pdf')
            ->assertJsonMissingPath('data.id');

        $fileUuid = $uploadResponse->json('data.uuid');

        $this->withApiKey()
            ->getJson('/api/file-storage?folder_uuid='.$folderUuid)
            ->assertOk()
            ->assertJsonPath('data.items.0.uuid', $fileUuid)
            ->assertJsonMissingPath('data.items.0.id');

        $this->withApiKey()
            ->putJson('/api/file-storage/'.$fileUuid, [
                'name' => 'agreement-final',
                'description' => 'Updated',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'agreement-final');

        $this->withApiKey()
            ->get('/api/file-storage/'.$fileUuid.'/download')
            ->assertOk();

        $this->withApiKey()
            ->deleteJson('/api/file-storage/'.$fileUuid)
            ->assertOk();

        $this->assertNull(File::query()->where('uuid', $fileUuid)->first());

        $this->withApiKey()
            ->deleteJson('/api/file-storage/'.$folderUuid)
            ->assertOk();
    }

    public function test_granted_external_system_can_share_and_publish_file_storage_items(): void
    {
        Setting::set('external_api_enabled', 'enabled', 'text');
        Setting::set(ExternalApiAccess::SETTING_KEY, $this->fileStorageRouteKeys(), 'json');

        $colleague = User::factory()->create([
            'name' => 'Daniel Reyes',
            'email' => 'daniel@infosoft.ph',
        ]);

        $folderUuid = $this->withApiKey()
            ->postJson('/api/file-storage/folders', ['name' => 'Shared specs'])
            ->assertCreated()
            ->json('data.uuid');

        $this->withApiKey()
            ->getJson('/api/file-storage/users?search=daniel')
            ->assertOk()
            ->assertJsonPath('data.users.0.email', 'daniel@infosoft.ph')
            ->assertJsonMissingPath('data.users.0.id');

        $this->withApiKey()
            ->putJson('/api/file-storage/'.$folderUuid.'/public', ['is_public' => true])
            ->assertOk()
            ->assertJsonPath('data.is_public', true)
            ->assertJsonPath('data.public_url', url('/shared/files/'.$folderUuid));

        $this->withApiKey()
            ->postJson('/api/file-storage/'.$folderUuid.'/share', [
                'email' => 'Daniel@infosoft.ph',
                'can_view' => true,
                'can_upload' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.users.0.email', 'daniel@infosoft.ph')
            ->assertJsonPath('data.users.0.can_upload', true)
            ->assertJsonMissingPath('data.users.0.id');

        $this->withApiKey()
            ->getJson('/api/file-storage/'.$folderUuid)
            ->assertOk()
            ->assertJsonPath('data.shared_count', 1)
            ->assertJsonMissingPath('data.id');

        $this->assertDatabaseHas('file_user_permissions', [
            'user_id' => $colleague->id,
            'can_view' => 1,
            'can_upload' => 1,
        ]);

        $this->withApiKey()
            ->deleteJson('/api/file-storage/'.$folderUuid.'/share?email=daniel@infosoft.ph')
            ->assertOk()
            ->assertJsonPath('data.users', []);

        $this->withApiKey()
            ->putJson('/api/file-storage/'.$folderUuid.'/public', ['is_public' => false])
            ->assertOk()
            ->assertJsonPath('data.is_public', false);

        $this->withApiKey()
            ->postJson('/api/file-storage/'.$folderUuid.'/share', [
                'email' => 'missing@infosoft.ph',
            ])
            ->assertStatus(422);
    }

    public function test_share_routes_are_denied_until_admin_grants_access(): void
    {
        Setting::set('external_api_enabled', 'enabled', 'text');
        Setting::set(ExternalApiAccess::SETTING_KEY, [
            'GET api/file-storage',
            'POST api/file-storage/folders',
        ], 'json');

        $folderUuid = $this->withApiKey()
            ->postJson('/api/file-storage/folders', ['name' => 'Private'])
            ->assertCreated()
            ->json('data.uuid');

        $this->withApiKey()
            ->getJson('/api/file-storage/'.$folderUuid.'/share')
            ->assertForbidden()
            ->assertJsonPath('code', 'API_ACCESS_NOT_GRANTED');
    }

    public function test_monitoring_ping_still_works_without_file_storage_grant(): void
    {
        Setting::set('external_api_enabled', 'enabled', 'text');

        $this->withApiKey()
            ->getJson('/api/monitoring/ping')
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    /**
     * @return array<int, string>
     */
    private function fileStorageRouteKeys(): array
    {
        return [
            'GET api/file-storage',
            'POST api/file-storage',
            'POST api/file-storage/folders',
            'GET api/file-storage/{uuid}',
            'PUT api/file-storage/{uuid}',
            'DELETE api/file-storage/{uuid}',
            'GET api/file-storage/{uuid}/download',
            'GET api/file-storage/users',
            'GET api/file-storage/{uuid}/share',
            'PUT api/file-storage/{uuid}/public',
            'POST api/file-storage/{uuid}/share',
            'DELETE api/file-storage/{uuid}/share',
        ];
    }

    private function withApiKey()
    {
        return $this->withHeaders([
            'X-API-Key' => $this->plainKey,
            'Accept' => 'application/json',
        ]);
    }
}
