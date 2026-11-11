<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `ci` pasa a `pinReloj` en las tablas que guardan el número con el que la
 * persona marca en el reloj: `asistencias`, `licencias`, `asignacion_horarios`
 * y `asignacion_turnos`.
 *
 * El reloj solo acepta números, así que dos personas con la misma cédula y
 * distinto complemento (7609210-1B y 7609210-1M) no se pueden distinguir por
 * la cédula: el número del reloj es otra cosa, y la columna lo dice.
 *
 * `personas.ci` y `actividades.ci` no cambian: la primera es la cédula de la
 * persona y la segunda, lo que se consultó, guardado tal cual por auditoría.
 *
 * Solo cambian nombres: ningún dato se toca. Los índices se renombran para que
 * sigan la convención de Laravel y una migración futura que los nombre por sus
 * columnas los encuentre. `licencias_clave_natural_unique` tiene nombre propio
 * y lo conserva; su columna se renombra con el resto.
 *
 * Los índices van en un segundo `Schema::table`: en SQLite se renombran
 * leyendo los índices actuales, y tienen que verlos ya con la columna nueva.
 */
return new class extends Migration
{
    /**
     * Índices que llevan `ci` en el nombre, por tabla: nombre actual => nuevo.
     *
     * @var array<string, array<string, string>>
     */
    private const INDICES = [
        'asistencias' => [
            'asistencias_ci_fecha_hora_unique' => 'asistencias_pinreloj_fecha_hora_unique',
            'asistencias_ci_index' => 'asistencias_pinreloj_index',
            'asistencias_fecha_ci_index' => 'asistencias_fecha_pinreloj_index',
        ],
        'licencias' => [
            'licencias_ci_index' => 'licencias_pinreloj_index',
        ],
        'asignacion_horarios' => [
            'asignacion_horarios_ci_horario_id_desde_unique' => 'asignacion_horarios_pinreloj_horario_id_desde_unique',
            'asignacion_horarios_ci_index' => 'asignacion_horarios_pinreloj_index',
            'asignacion_horarios_desde_ci_index' => 'asignacion_horarios_desde_pinreloj_index',
        ],
        'asignacion_turnos' => [
            'asignacion_turnos_ci_index' => 'asignacion_turnos_pinreloj_index',
        ],
    ];

    public function up(): void
    {
        foreach (self::INDICES as $tabla => $indices) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->renameColumn('ci', 'pinReloj');
            });

            Schema::table($tabla, function (Blueprint $table) use ($indices): void {
                foreach ($indices as $actual => $nuevo) {
                    $table->renameIndex($actual, $nuevo);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDICES as $tabla => $indices) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->renameColumn('pinReloj', 'ci');
            });

            Schema::table($tabla, function (Blueprint $table) use ($indices): void {
                foreach ($indices as $actual => $nuevo) {
                    $table->renameIndex($nuevo, $actual);
                }
            });
        }
    }
};
