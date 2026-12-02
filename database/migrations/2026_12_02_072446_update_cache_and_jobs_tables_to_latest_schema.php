<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['cache', 'cache_locks'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->bigInteger('expiration')->change();
                $table->index('expiration');
            });
        }

        Schema::table('jobs', function (Blueprint $table): void {
            $table->unsignedSmallInteger('attempts')->change();
        });

        Schema::table('failed_jobs', function (Blueprint $table): void {
            $table->string('connection')->change();
            $table->string('queue')->change();
            $table->index(['connection', 'queue', 'failed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('failed_jobs', function (Blueprint $table): void {
            $table->dropIndex(['connection', 'queue', 'failed_at']);
            $table->text('connection')->change();
            $table->text('queue')->change();
        });

        Schema::table('jobs', function (Blueprint $table): void {
            $table->unsignedTinyInteger('attempts')->change();
        });

        foreach (['cache', 'cache_locks'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropIndex(['expiration']);
                $table->integer('expiration')->change();
            });
        }
    }
};
