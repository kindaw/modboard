<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// What the last GitHub push held (key => [title, hash]), so the Modsync page can show what a push would change.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mm_server_settings', function (Blueprint $table) {
            $table->longText('github_manifest')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mm_server_settings', function (Blueprint $table) {
            $table->dropColumn('github_manifest');
        });
    }
};
