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
        Schema::create('ll97_entries', function (Blueprint $table) {
            $table->id();

            // Not part of the DOB NOW import; kept to help manage entries in the interface.
            $table->string('address')->nullable();

            $table->string('filer_role')->default("Owner's Representative (also provide Owner Information)");
            $table->string('bbl', 10);
            // Comma-separated BINs, stored exactly as given (must match the payment exactly).
            $table->string('bins');
            $table->string('owner_type'); // Corporation | Non-Profit Organization Owned and Operated
            $table->string('owner_email');
            $table->string('article')->default('Article 320');
            $table->unsignedSmallInteger('calendar_year');
            $table->string('is_compliance_report_fee')->default('Yes');
            $table->string('compliance_report_type')->default('Annual building emissions report (28-320.3.7; RCNY 103-14(b)');
            $table->string('article_320_selections')->default('None');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ll97_entries');
    }
};
