<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_person_delivery_returns', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 50)->unique();
            $table->foreignId('movement_id')->nullable()->constrained('inventory_movements')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->unsignedBigInteger('destination_location_id');
            $table->foreign('destination_location_id', 'fk_inv_person_return_dest_location')
                ->references('id')->on('inventory_locations');
            $table->foreignId('person_id')->nullable()->constrained('personal')->nullOnDelete();
            $table->string('person_name', 150)->nullable();
            $table->string('person_position', 150)->nullable();
            $table->string('person_area', 150)->nullable();
            $table->dateTime('returned_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['returned_at', 'destination_location_id'], 'idx_inv_person_return_date_dest');
            $table->index('person_id', 'idx_inv_person_return_person');
        });

        Schema::create('inventory_person_delivery_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('person_delivery_return_id');
            $table->foreign('person_delivery_return_id', 'fk_inv_person_return_item_return')
                ->references('id')
                ->on('inventory_person_delivery_returns')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('person_delivery_item_id')->nullable();
            $table->foreign('person_delivery_item_id', 'fk_inv_person_return_item_delivery_item')
                ->references('id')
                ->on('inventory_person_delivery_items')
                ->nullOnDelete();
            $table->foreignId('material_id')->constrained('inventory_materials');
            $table->decimal('cantidad', 18, 4);
            $table->timestamps();

            $table->index(['material_id', 'person_delivery_return_id'], 'idx_inv_person_return_item_material');
            $table->index('person_delivery_item_id', 'idx_inv_person_return_item_source');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_person_delivery_return_items');
        Schema::dropIfExists('inventory_person_delivery_returns');
    }
};
