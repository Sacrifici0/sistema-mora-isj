<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acciones', function (Blueprint $table) {
            $table->string('respuesta')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('acciones', function (Blueprint $table) {
            $table->dropColumn('respuesta');
        });
    }
};