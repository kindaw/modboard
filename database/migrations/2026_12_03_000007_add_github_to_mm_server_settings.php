<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// GitHub sync: one private repo per server. The token is encrypted by the model cast.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mm_server_settings', function (Blueprint $table) {
            $table->string('github_repo', 140)->nullable();   // owner/name
            $table->string('github_branch', 100)->nullable();
            $table->text('github_token')->nullable();
            $table->timestamp('github_pushed_at')->nullable();
            $table->string('github_pushed_sha', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mm_server_settings', function (Blueprint $table) {
            $table->dropColumn(['github_repo', 'github_branch', 'github_token', 'github_pushed_at', 'github_pushed_sha']);
        });
    }
};
