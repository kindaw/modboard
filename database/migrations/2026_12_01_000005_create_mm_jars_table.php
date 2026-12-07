<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mm_jars', function (Blueprint $table) {
            $table->string('sha1', 40)->primary();
            $table->unsignedBigInteger('size');
            $table->string('path');               // relative to storage/app: modboard/cache/<sha1>.jar
            $table->text('source_url')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mm_jars');
    }
};
