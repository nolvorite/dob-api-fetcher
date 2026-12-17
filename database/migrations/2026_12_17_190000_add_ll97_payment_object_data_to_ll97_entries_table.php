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
        Schema::table('ll97_entries', function (Blueprint $table) {
            // JSON of localLaw97PaymentObject from DOB NOW's GetLocalLaw97Payment.
            $table->mediumText('ll97_payment_object_data')->nullable()->after('article_320_selections');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ll97_entries', function (Blueprint $table) {
            $table->dropColumn('ll97_payment_object_data');
        });
    }
};
