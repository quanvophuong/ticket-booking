<?php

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
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')
                ->constrained('orders')
                ->cascadeOnDelete();
            $table->foreignId('ticket_id')
                ->constrained('tickets')
                ->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('subtotal', 12, 2);
            $table->timestamps();

            // Chống trùng ticket trong cùng 1 order & tối ưu Eager Loading theo order_id
            $table->unique(['order_id', 'ticket_id'], 'uq_order_items_order_ticket');
            // Composite index thống kê lượt bán theo ticket và thời gian
            $table->index(['ticket_id', 'created_at'], 'idx_order_items_ticket_created');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
