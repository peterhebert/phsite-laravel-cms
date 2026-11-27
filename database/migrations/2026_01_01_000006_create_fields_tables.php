<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fields', function (Blueprint $table): void {
            $table->id();
            $table->string('handle', 100)->unique();
            $table->string('type', 20);
            $table->json('label');
            $table->json('rules')->nullable();
            $table->boolean('translatable')->default(true);
            $table->boolean('multiple')->default(false);
            $table->foreignId('option_list_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('field_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('field_id')->constrained()->cascadeOnDelete();
            $table->string('owner_type', 30);
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->boolean('required')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['field_id', 'owner_type', 'owner_id']);
            $table->index(['owner_type', 'owner_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_assignments');
        Schema::dropIfExists('fields');
    }
};
