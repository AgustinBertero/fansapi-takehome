<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->string('username')->unique();
            $table->unsignedBigInteger('upstream_id')->nullable();
            $table->string('name')->nullable();
            $table->string('display_name')->nullable();
            $table->string('avatar_url', 2048)->nullable();
            $table->text('about')->nullable();

            // Last accepted (valid) upstream values. A failed/malformed refresh never overwrites these.
            $table->unsignedBigInteger('likes')->nullable();
            $table->unsignedBigInteger('revision')->nullable();
            $table->json('payload')->nullable();

            // Last attempt metadata is kept separate from the last successful refresh and failure details.
            $table->timestamp('last_attempt_at')->nullable();
            $table->string('last_attempt_status', 32)->nullable();
            $table->text('last_attempt_error')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->unsignedInteger('failure_count')->default(0);

            $table->timestamp('next_refresh_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
