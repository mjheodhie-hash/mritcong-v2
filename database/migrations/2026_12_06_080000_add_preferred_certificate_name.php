<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void { Schema::table('evaluation_submissions',fn(Blueprint $table)=>$table->string('preferred_certificate_name',255)->nullable()); }
    public function down(): void { Schema::table('evaluation_submissions',fn(Blueprint $table)=>$table->dropColumn('preferred_certificate_name')); }
};
