<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mm_mods', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->string('key', 128);            // mr:AANobbMI, cf:238222, local:<slug>
            $table->string('src', 8);              // mr, cf, local
            $table->string('remote_id', 64);
            $table->string('slug', 64);
            $table->string('title');
            $table->text('icon')->nullable();
            $table->text('url')->nullable();
            $table->string('version_id', 64);
            $table->string('version');
            $table->string('filename');
            $table->text('file_url')->nullable();
            $table->string('sha1', 40);
            $table->unsignedBigInteger('size')->nullable();
            $table->string('type', 16)->default('release');
            $table->timestamp('released_at')->nullable();
            $table->boolean('manual')->default(false);
            $table->json('deps')->nullable();
            $table->json('opt_deps')->nullable();
            $table->boolean('is_dep')->default(false);
            $table->boolean('pinned')->default(false);
            $table->boolean('disabled')->default(false);
            $table->json('side_provider')->nullable();
            $table->json('side_jar')->nullable();
            $table->string('side_override', 8)->nullable();
            $table->json('notes')->nullable();
            $table->timestamps();

            $table->unique(['server_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mm_mods');
    }
};
