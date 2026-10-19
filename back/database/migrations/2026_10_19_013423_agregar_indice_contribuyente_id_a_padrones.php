<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('padrones', function (Blueprint $table) {
            $table->index('contribuyente_id');
        });
    }

    public function down(): void
    {
        Schema::table('padrones', function (Blueprint $table) {
            $table->dropIndex(['contribuyente_id']);
        });
    }
};