<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Plugin-wide settings (the CurseForge API key). Values are encrypted by the model.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mm_settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mm_settings');
    }
};
