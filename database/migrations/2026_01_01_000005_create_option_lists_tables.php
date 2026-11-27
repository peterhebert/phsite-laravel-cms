<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('option_lists', function (Blueprint $table): void {
            $table->id();
            $table->string('handle', 100)->unique();
            $table->json('label');
            $table->timestamps();
        });

        Schema::create('option_list_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('option_list_id')->constrained()->cascadeOnDelete();
            $table->string('value', 100);
            $table->json('label');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['option_list_id', 'value']);
            $table->index(['option_list_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('option_list_items');
        Schema::dropIfExists('option_lists');
    }
};
