<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_tickets') || Schema::hasColumn('chat_tickets', 'ai_support_active')) {
            return;
        }

        Schema::table('chat_tickets', function (Blueprint $table) {
            $table->boolean('ai_support_active')->default(true)->after('status');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('chat_tickets') || ! Schema::hasColumn('chat_tickets', 'ai_support_active')) {
            return;
        }

        Schema::table('chat_tickets', function (Blueprint $table) {
            $table->dropColumn('ai_support_active');
        });
    }
};
