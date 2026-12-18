<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Settlement of money a vendor overpaid after a return on a paid invoice.
     * type: 1 = cash refund, 2 = adjusted to other invoice(s), 3 = adjusted to old due.
     */
    public function up(): void
    {
        Schema::create('vendor_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->onDelete('cascade');
            $table->foreignId('order_id')->constrained('orders')->onDelete('cascade');
            $table->unsignedTinyInteger('type');
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->onDelete('set null');
            $table->decimal('amount', 10, 2);
            $table->date('refund_date');
            $table->json('target_order_ids')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('deposite_by')->nullable()->constrained('admins')->onDelete('set null');
            $table->foreignId('created_by')->nullable()->constrained('admins')->onDelete('set null');
            $table->timestamps();
        });

        Schema::table('vendor_accounts', function (Blueprint $table) {
            $table->foreignId('vendor_refund_id')->nullable()->after('dsr_collection_id')
                ->constrained('vendor_refunds')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('vendor_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vendor_refund_id');
        });

        Schema::dropIfExists('vendor_refunds');
    }
};
