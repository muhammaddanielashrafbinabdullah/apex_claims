<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Add-only. Every claim gets a random 6-digit claim number (unique), instead of a running number.
// Existing claims are given a random number too, so all lists look the same.
// Run with: php artisan migrate   (do NOT use migrate:fresh)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->string('claim_no', 6)->nullable()->unique()->after('id');
        });

        $used = [];
        foreach (DB::table('claims')->orderBy('id')->pluck('id') as $id) {
            do {
                $no = (string) random_int(100000, 999999);
            } while (isset($used[$no]));
            $used[$no] = true;

            DB::table('claims')->where('id', $id)->update(['claim_no' => $no]);
        }
    }

    public function down(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->dropUnique(['claim_no']);
            $table->dropColumn('claim_no');
        });
    }
};
