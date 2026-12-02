<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interview_sessions', function (Blueprint $table): void {
            $table->decimal('audio_seconds', 10, 2)->default(0)->after('cost');
            $table->decimal('audio_cost', 10, 6)->default(0)->after('audio_seconds');
        });
    }

    public function down(): void
    {
        Schema::table('interview_sessions', function (Blueprint $table): void {
            $table->dropColumn(['audio_seconds', 'audio_cost']);
        });
    }
};
