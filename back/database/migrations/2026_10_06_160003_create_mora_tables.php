<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rangos_mora', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tributo_id')->nullable()->constrained('tributos')->nullOnDelete();
            $table->string('nombre');
            $table->integer('dia_desde');
            $table->integer('dia_hasta')->nullable();
            $table->integer('nivel');
            $table->text('observacion')->nullable();
            $table->boolean('activo')->default(true);
            $table->integer('version')->default(1);
            $table->date('fecha_desde')->nullable();
            $table->date('fecha_hasta')->nullable();
            $table->timestamps();
            
            $table->index(['tributo_id', 'activo']);
        });

        Schema::create('historial_mora', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deuda_id')->constrained('deudas')->cascadeOnDelete();
            $table->foreignId('rango_mora_id')->constrained('rangos_mora');
            $table->dateTime('fecha_desde');
            $table->dateTime('fecha_hasta')->nullable();
            $table->integer('dias_mora');
            $table->string('motivo')->nullable();
            $table->timestamps();
            
            $table->index('deuda_id');
        });

        Schema::table('deudas', function (Blueprint $table) {
            $table->foreignId('rango_mora_id')
                ->nullable()
                ->after('dias_mora')
                ->constrained('rangos_mora')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('deudas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rango_mora_id');
        });

        Schema::dropIfExists('historial_mora');
        Schema::dropIfExists('rangos_mora');
    }
};
