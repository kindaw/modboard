<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mm_server_state', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('server_id')->unique();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->json('applied')->nullable();          // filename => {key, sha1, size, version, title}
            $table->json('scan')->nullable();             // [{name, size, sha1}]
            $table->timestamp('scanned_at')->nullable();
            $table->json('remove_on_apply')->nullable();  // [filename]
            $table->json('ignored')->nullable();          // [sha1]
            $table->timestamp('applied_at')->nullable();
            $table->json('history')->nullable();          // last N applies
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mm_server_state');
    }
};
