<?php

use Illuminate\Support\Facades\Schema;

test('todas las migraciones levantan la base de cero', function (): void {
    expect(Schema::hasTable('turnos'))->toBeTrue()
        ->and(Schema::hasTable('horario_turno'))->toBeFalse()
        ->and(Schema::hasTable('horario_turno_respaldo'))->toBeFalse()
        ->and(Schema::hasColumn('horarios', 'turno_id'))->toBeTrue()
        ->and(collect(Schema::getColumns('horarios'))->firstWhere('name', 'idHorario')['nullable'])->toBeTrue()
        ->and(collect(Schema::getColumns('asignacion_horarios'))->firstWhere('name', 'idHorario')['nullable'])->toBeTrue()
        ->and(collect(Schema::getIndexes('asignacion_horarios'))->contains(fn (array $indice): bool => $indice['unique'] && $indice['columns'] === ['pinReloj', 'horario_id', 'desde']))->toBeTrue()
        ->and(Schema::hasColumns('users', ['cambiar_password', 'activo']))->toBeTrue()
        ->and(Schema::hasTable('asignacion_turnos'))->toBeTrue()
        ->and(Schema::hasColumns('asignacion_horarios', ['asignacion_turno_id', 'desde', 'hasta']))->toBeTrue()
        ->and(Schema::hasColumns('configuraciones', ['vigente_desde', 'vigente_hasta', 'motivo']))->toBeTrue()
        ->and(Schema::hasColumn('horarios', 'sugerido'))->toBeFalse()
        ->and(Schema::hasColumn('personas', 'pinSia'))->toBeTrue();
});

test('el número del reloj se llama pinReloj en las tablas que lo guardan, con sus índices', function (string $tabla, array $indices): void {
    $nombres = collect(Schema::getIndexes($tabla))->pluck('name');

    expect(Schema::hasColumn($tabla, 'pinReloj'))->toBeTrue()
        ->and(Schema::hasColumn($tabla, 'ci'))->toBeFalse()
        ->and($nombres->intersect($indices)->values()->all())->toEqualCanonicalizing($indices)
        ->and($nombres->filter(fn (string $nombre): bool => str_contains($nombre, '_ci_'))->all())->toBe([]);
})->with([
    'asistencias' => ['asistencias', ['asistencias_pinreloj_fecha_hora_unique', 'asistencias_pinreloj_index', 'asistencias_fecha_pinreloj_index']],
    'licencias' => ['licencias', ['licencias_pinreloj_index', 'licencias_clave_natural_unique']],
    'asignacion_horarios' => ['asignacion_horarios', ['asignacion_horarios_pinreloj_horario_id_desde_unique', 'asignacion_horarios_pinreloj_index', 'asignacion_horarios_desde_pinreloj_index']],
    'asignacion_turnos' => ['asignacion_turnos', ['asignacion_turnos_pinreloj_index']],
]);

test('la cédula sigue llamándose ci en personas y en la actividad', function (): void {
    expect(Schema::hasColumn('personas', 'ci'))->toBeTrue()
        ->and(Schema::hasColumn('actividades', 'ci'))->toBeTrue();
});
