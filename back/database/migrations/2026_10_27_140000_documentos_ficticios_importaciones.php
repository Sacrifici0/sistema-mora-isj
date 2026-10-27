<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('importaciones_institucionales', function (Blueprint $table) {
            $table->boolean('documentos_ficticios')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('importaciones_institucionales', fn (Blueprint $table) => $table->dropColumn('documentos_ficticios'));
    }
};
