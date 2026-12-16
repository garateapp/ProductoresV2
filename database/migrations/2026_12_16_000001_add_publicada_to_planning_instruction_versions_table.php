<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planning_instruction_versions', function (Blueprint $table) {
            $table->boolean('publicada')->default(false)->after('is_comparison_baseline');
            $table->timestamp('publicada_en')->nullable()->after('publicada');
            $table->foreignId('publicada_por')->nullable()->constrained('users')->nullOnDelete()->after('publicada_en');
        });
    }

    public function down(): void
    {
        Schema::table('planning_instruction_versions', function (Blueprint $table) {
            $table->dropColumn(['publicada', 'publicada_en', 'publicada_por']);
        });
    }
};
