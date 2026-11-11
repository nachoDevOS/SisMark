<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `personas.pinReloj` pasa a `pinSia`.
 *
 * Es el PIN que traía el sistema de escritorio viejo (SIA): en 74 personas no
 * coincide con el número con el que marcan, y ninguna consulta cruza
 * marcaciones, horarios ni licencias con él —todo va por `ci`—. Solo se
 * muestra. Se le cambia el nombre para liberar `pinReloj`, que pasa a ser el
 * nombre del número del reloj en las tablas que hoy lo guardan como `ci`.
 *
 * Solo cambia el nombre: los datos quedan intactos y no hay índice sobre la
 * columna.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personas', function (Blueprint $table): void {
            $table->renameColumn('pinReloj', 'pinSia');
        });
    }

    public function down(): void
    {
        Schema::table('personas', function (Blueprint $table): void {
            $table->renameColumn('pinSia', 'pinReloj');
        });
    }
};
