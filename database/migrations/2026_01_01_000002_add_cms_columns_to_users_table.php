<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 20)->default('editor')->after('password')->index();
            $table->char('locale', 2)->nullable()->after('role');
            $table->string('timezone', 100)->default('UTC')->after('locale');
            $table->json('fields')->nullable()->after('timezone');
            $table->timestamp('invited_at')->nullable()->after('fields');
            $table->foreign('locale')->references('code')->on('languages')->nullOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['locale']);
            $table->dropIndex(['role']);
            $table->dropColumn(['role', 'locale', 'timezone', 'fields', 'invited_at']);
        });
    }
};
