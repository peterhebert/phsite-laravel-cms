<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('theme', 100)->default('default');
            $table->string('timezone', 100)->default('UTC');
            $table->char('default_locale', 2);
            $table->foreignId('home_content_id')->nullable()->constrained('contents')->nullOnDelete();
            $table->foreignId('default_content_type_id')->nullable()->constrained('content_types')->nullOnDelete();
            $table->unsignedSmallInteger('posts_per_page')->default(10);
            $table->unsignedSmallInteger('thumbs_per_page')->default(30);
            $table->json('image_sizes');
            $table->foreignId('webmaster_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('editor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('title')->nullable();
            $table->json('subtitle')->nullable();
            $table->json('keywords')->nullable();
            $table->json('fields')->nullable();
            $table->timestamps();

            $table->foreign('default_locale')->references('code')->on('languages')->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
    }
};
