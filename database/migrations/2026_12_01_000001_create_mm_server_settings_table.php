<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mm_server_settings', function (Blueprint $table) {
            $table->id();
            // Pelican's servers.id is an unsigned int (increments), so no foreignId() here.
            $table->unsignedInteger('server_id')->unique();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->boolean('enabled')->nullable(); // admin override; null = follow the egg
            $table->string('loader', 16)->nullable();
            $table->string('mc', 32)->nullable();
            $table->string('loader_version', 64)->nullable();
            $table->string('pack_token', 64)->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mm_server_settings');
    }
};
