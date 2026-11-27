<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_redirects', function (Blueprint $table): void {
            $table->id();
            $table->char('locale', 2);
            $table->string('from_path', 700);
            $table->foreignId('content_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->foreign('locale')->references('code')->on('languages')->cascadeOnDelete()->cascadeOnUpdate();
            $table->unique(['locale', 'from_path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_redirects');
    }
};
