<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('disk', 50)->default('media');
            $table->string('path', 700)->nullable();
            $table->string('directory', 700)->default('');
            $table->boolean('is_external')->default(false);
            $table->string('external_url', 2048)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->decimal('focal_x', 4, 3)->default(0.500);
            $table->decimal('focal_y', 4, 3)->default(0.500);
            $table->json('metadata')->nullable();
            $table->json('fields')->nullable();
            $table->boolean('is_published')->default(true);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['disk', 'path']);
            $table->index('directory', 'media_directory_index');
        });

        Schema::create('media_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->char('locale', 2);
            $table->string('title')->nullable();
            $table->string('subtitle')->nullable();
            $table->text('description')->nullable();
            $table->string('alt_text')->nullable();
            $table->json('fields')->nullable();
            $table->timestamps();

            $table->foreign('locale')->references('code')->on('languages')->restrictOnDelete()->cascadeOnUpdate();
            $table->unique(['media_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_translations');
        Schema::dropIfExists('media');
    }
};
