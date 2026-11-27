<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_types', function (Blueprint $table): void {
            $table->id();
            $table->string('handle', 50)->unique();
            $table->json('label');
            $table->string('template', 100);
            $table->boolean('is_index')->default(false);
            $table->foreignId('parent_type_id')->nullable()->constrained('content_types')->nullOnDelete();
            $table->boolean('show_on_home')->default(true);
            $table->boolean('in_feed')->default(true);
            $table->boolean('children_in_menu')->default(true);
            $table->boolean('has_blocks')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_types');
    }
};
