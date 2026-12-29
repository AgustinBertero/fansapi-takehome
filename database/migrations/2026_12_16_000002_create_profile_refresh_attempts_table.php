<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_refresh_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->string('username')->index();
            $table->uuid('job_id')->index();
            $table->unsignedInteger('attempt');
            $table->string('outcome', 32)->index();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedBigInteger('incoming_revision')->nullable();
            $table->unsignedBigInteger('incoming_likes')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedInteger('wait_seconds')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['profile_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_refresh_attempts');
    }
};
