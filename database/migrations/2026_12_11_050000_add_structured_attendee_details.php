<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->timestampTz('directory_requested_at')->nullable();
            $table->string('directory_request_address',500)->nullable();
        });
        Schema::table('registrations', function (Blueprint $table) {
            $table->string('institution_address_snapshot', 500)->nullable();
        });
        Schema::table('participants', function (Blueprint $table) {
            $table->string('education_level', 32)->nullable();
            $table->string('program', 255)->nullable();
            $table->string('year_level', 32)->nullable();
            $table->index(['education_level','year_level'], 'participants_education_year_idx');
        });
    }
    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropIndex('participants_education_year_idx');
            $table->dropColumn(['education_level','program','year_level']);
        });
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn(['directory_requested_at','directory_request_address']));
        Schema::table('registrations', fn (Blueprint $table) => $table->dropColumn('institution_address_snapshot'));
    }
};
