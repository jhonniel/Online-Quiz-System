<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('external_api_keys')) {
            return;
        }

        Schema::table('external_api_keys', function (Blueprint $table) {
            if (! Schema::hasColumn('external_api_keys', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('name')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('external_api_keys')) {
            return;
        }

        Schema::table('external_api_keys', function (Blueprint $table) {
            if (Schema::hasColumn('external_api_keys', 'created_by')) {
                $table->dropConstrainedForeignId('created_by');
            }
        });
    }
};
