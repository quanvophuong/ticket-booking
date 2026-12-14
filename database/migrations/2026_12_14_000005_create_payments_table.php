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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')
                ->constrained('orders')
                ->cascadeOnDelete();
            $table->string('payment_method', 50);
            $table->string('transaction_ref', 100)
                ->nullable()
                ->unique('uq_payments_transaction_ref');
            $table->decimal('amount', 12, 2);
            $table->enum('status', ['pending', 'completed', 'failed', 'refunded'])
                ->default('pending');
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();

            // Composite indexes cho tra cứu thanh toán theo đơn hàng và đối soát theo trạng thái/thời gian
            $table->index(['order_id', 'status'], 'idx_payments_order_status');
            $table->index(['status', 'paid_at'], 'idx_payments_status_paid_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
