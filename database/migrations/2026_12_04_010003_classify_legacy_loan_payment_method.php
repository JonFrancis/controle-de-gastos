<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $legacyMethods = DB::table('payment_methods')->where('name', 'Empréstimo')->where('type', 'debit')->pluck('id');

            foreach ($legacyMethods as $methodId) {
                foreach (['purchases', 'installment_occurrences', 'recurrence_occurrences'] as $table) {
                    DB::table($table)->where('payment_method_id', $methodId)->whereNull('due_date')->update(['due_date' => DB::raw('purchased_at')]);
                }

                foreach (['installments', 'recurrences'] as $table) {
                    DB::table($table)->where('payment_method_id', $methodId)->whereNull('due_date')->update(['due_date' => DB::raw('start_date')]);
                }

                DB::table('payment_methods')->where('id', $methodId)->update(['type' => 'loan']);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Preserve the corrected classification and due dates if rolled back.
    }
};
