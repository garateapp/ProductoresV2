<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SEQUENCE_KEY = 'inventory.person_delivery_return.referencia';

    public function up(): void
    {
        Schema::table('inventory_person_delivery_returns', function (Blueprint $table): void {
            $table->unsignedBigInteger('numero_referencia')
                ->nullable()
                ->after('codigo');
        });

        DB::transaction(function (): void {
            $next = 0;

            DB::table('inventory_person_delivery_returns')
                ->orderBy('id')
                ->chunkById(200, function ($rows) use (&$next): void {
                    foreach ($rows as $row) {
                        $next++;
                        DB::table('inventory_person_delivery_returns')
                            ->where('id', $row->id)
                            ->update(['numero_referencia' => $next]);
                    }
                });

            if (DB::table('inventory_number_sequences')->where('key', self::SEQUENCE_KEY)->exists()) {
                DB::table('inventory_number_sequences')
                    ->where('key', self::SEQUENCE_KEY)
                    ->update(['value' => $next, 'updated_at' => now()]);

                return;
            }

            DB::table('inventory_number_sequences')->insert([
                'key' => self::SEQUENCE_KEY,
                'value' => $next,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Schema::table('inventory_person_delivery_returns', function (Blueprint $table): void {
            $table->unique('numero_referencia', 'uq_inv_person_return_numero_referencia');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_person_delivery_returns', function (Blueprint $table): void {
            $table->dropUnique('uq_inv_person_return_numero_referencia');
            $table->dropColumn('numero_referencia');
        });

        DB::table('inventory_number_sequences')
            ->where('key', self::SEQUENCE_KEY)
            ->delete();
    }
};
