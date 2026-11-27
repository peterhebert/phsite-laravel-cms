<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_id')->constrained()->cascadeOnDelete();
            $table->char('locale', 2);
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->string('slug');
            $table->string('path', 700);
            $table->text('meta_description')->nullable();
            $table->string('status', 20)->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->json('fields')->nullable();
            $table->json('content_blocks')->nullable();
            $table->mediumText('search_text')->nullable();
            $table->timestamps();

            $table->foreign('locale')->references('code')->on('languages')->restrictOnDelete()->cascadeOnUpdate();
            $table->unique(['content_id', 'locale']);
            $table->unique(['locale', 'path']);
            $table->index(['locale', 'status', 'published_at']);
            $table->index(['locale', 'slug']);
            $table->index('expires_at');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE content_translations ADD FULLTEXT content_translations_search_ft (title, subtitle, meta_description, search_text)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_translations');
    }
};
