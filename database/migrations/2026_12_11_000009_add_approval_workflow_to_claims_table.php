<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Add-only: new optional columns. Existing claims keep all their data.
// Run with: php artisan migrate   (do NOT use migrate:fresh)
//
// Claims that were already approved before this update are marked "legacy_approved" so they stay
// fully approved (and stay in the Excel export) without needing a director signature.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->date('trip_end_date')->nullable()->after('trip_date');

            // Claimant: declaration + drawn signature (private file path), per claim.
            $table->timestamp('declared_at')->nullable();
            $table->string('claimant_signature')->nullable();

            // Director: signature drawn in front of the admin (or a signed PDF uploaded as fallback).
            $table->timestamp('director_signed_at')->nullable();
            $table->string('director_signature')->nullable();
            $table->string('sign_method', 20)->nullable();        // drawn | uploaded
            $table->string('sign_session', 36)->nullable()->index(); // claims signed in one sitting share this id
            $table->foreignId('signed_by')->nullable()->constrained('users')->nullOnDelete(); // admin who ran the session
            $table->string('signed_form_path')->nullable();       // fallback: signed PDF uploaded by the admin

            $table->boolean('legacy_approved')->default(false);
        });

        DB::table('claims')->where('status', 'approved')->update(['legacy_approved' => true]);
    }

    public function down(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->dropForeign(['signed_by']);
            $table->dropIndex(['sign_session']);
            $table->dropColumn([
                'trip_end_date', 'declared_at', 'claimant_signature',
                'director_signed_at', 'director_signature', 'sign_method', 'sign_session',
                'signed_by', 'signed_form_path', 'legacy_approved',
            ]);
        });
    }
};
