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
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('venue')->nullable();
            $table->dateTime('event_date')->nullable();
            $table->decimal('price', 12, 2);
            $table->unsignedInteger('total_stock');
            $table->unsignedInteger('available_stock');
            $table->dateTime('sale_start_at');
            $table->dateTime('sale_end_at')->nullable();
            $table->enum('status', ['draft', 'published', 'sold_out', 'cancelled'])
                ->default('draft');
            $table->timestamps();

            // Composite index cho filter status + sale_start_at và Cursor Pagination (tie-breaker id)
            $table->index(['status', 'sale_start_at', 'id'], 'idx_tickets_status_sale_start_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
