<?php

namespace Tests\Unit;

use App\Support\ExternalApiAccess;
use Tests\TestCase;

class ExternalApiAccessTest extends TestCase
{
    public function test_file_storage_uris_are_grant_controlled(): void
    {
        $this->assertTrue(ExternalApiAccess::isGrantControlledUri('api/file-storage'));
        $this->assertTrue(ExternalApiAccess::isGrantControlledUri('api/file-storage/{uuid}'));
        $this->assertFalse(ExternalApiAccess::isGrantControlledUri('api/monitoring/ping'));
        $this->assertTrue(ExternalApiAccess::isFileStorageRouteKey('POST api/file-storage/folders'));
    }
}
