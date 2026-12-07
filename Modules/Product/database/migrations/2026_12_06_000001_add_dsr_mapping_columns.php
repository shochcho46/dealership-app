<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Link a payment-collection credit row back to the DSR collection it came from
        Schema::table('vendor_accounts', function (Blueprint $table) {
            $table->foreignId('dsr_collection_id')->nullable()->after('order_id')
                ->constrained('dsr_collections')->nullOnDelete();
        });

        // Existing DSR rows stay 0 (legacy, not mappable); new rows are set to 1 by the model
        Schema::table('dsr_collections', function (Blueprint $table) {
            $table->boolean('is_mappable')->default(false)->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('vendor_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dsr_collection_id');
        });

        Schema::table('dsr_collections', function (Blueprint $table) {
            $table->dropColumn('is_mappable');
        });
    }
};
