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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('idempotency_key', 100)
                ->nullable()
                ->unique('uq_orders_idempotency_key');
            $table->decimal('total_amount', 12, 2);
            $table->enum('status', ['pending', 'paid', 'cancelled', 'expired'])
                ->default('pending');
            $table->timestamps();

            // Composite index phục vụ truy vấn lịch sử đơn hàng theo user, trạng thái và thời gian tạo
            $table->index(['user_id', 'status', 'created_at'], 'idx_orders_user_status_created');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
