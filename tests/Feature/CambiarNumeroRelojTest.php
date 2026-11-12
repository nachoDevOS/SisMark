<?php

use App\Models\Actividad;
use App\Models\AsignacionHorario;
use App\Models\AsignacionTurno;
use App\Models\Asistencia;
use App\Models\Licencia;

/*
| Pasar el historial de un número de reloj a otro: quien en Mamoré recibió un
| número generado (7609210-1B → 760921002) tiene todo guardado con su carnet.
*/

/**
 * Una persona con historial completo guardado con 7609210.
 */
function historialConElCarnet(): void
{
    Asistencia::factory()->count(3)->sequence(
        ['hora' => '08:00:00'], ['hora' => '12:00:00'], ['hora' => '18:00:00'],
    )->create(['pinReloj' => '7609210', 'fecha' => '2026-11-03']);
    Licencia::factory()->create(['pinReloj' => '7609210', 'tipo' => Licencia::TIPO_PERSONAL]);
    AsignacionHorario::factory()->create(['pinReloj' => '7609210']);
    AsignacionTurno::factory()->create(['pinReloj' => '7609210']);
}

test('en seco muestra cuánto movería y no mueve nada', function (): void {
    historialConElCarnet();

    $this->artisan('sismark:cambiar-numero-reloj', ['viejo' => '7609210', 'nuevo' => '760921002'])
        ->expectsOutputToContain('Prueba en seco')
        ->assertSuccessful();

    expect(Asistencia::where('pinReloj', '7609210')->count())->toBe(3)
        ->and(Asistencia::where('pinReloj', '760921002')->count())->toBe(0);
});

test('con --ejecutar pasa las cuatro tablas al número nuevo y lo deja anotado', function (): void {
    historialConElCarnet();
    $otraPersona = Asistencia::factory()->create(['pinReloj' => '7633685']);

    $this->artisan('sismark:cambiar-numero-reloj', ['viejo' => '7609210', 'nuevo' => '760921002', '--ejecutar' => true])
        ->assertSuccessful();

    expect(Asistencia::where('pinReloj', '760921002')->count())->toBe(3)
        ->and(Licencia::where('pinReloj', '760921002')->count())->toBe(1)
        ->and(AsignacionHorario::where('pinReloj', '760921002')->count())->toBe(1)
        ->and(AsignacionTurno::where('pinReloj', '760921002')->count())->toBe(1)
        ->and(Asistencia::where('pinReloj', '7609210')->count())->toBe(0)
        // Lo de otro número no se toca.
        ->and($otraPersona->fresh()->pinReloj)->toBe('7633685');

    $registro = Actividad::where('descripcion', 'Cambió el número de reloj 7609210 por 760921002')->first();

    expect($registro)->not->toBeNull()
        ->and($registro->ci)->toBe('760921002');
});

test('también mueve lo borrado', function (): void {
    $borrada = Licencia::factory()->create(['pinReloj' => '7609210', 'tipo' => Licencia::TIPO_PERSONAL]);
    $borrada->delete();

    $this->artisan('sismark:cambiar-numero-reloj', ['viejo' => '7609210', 'nuevo' => '760921002', '--ejecutar' => true])
        ->assertSuccessful();

    expect(Licencia::withTrashed()->find($borrada->id)->pinReloj)->toBe('760921002');
});

test('si el número nuevo ya tiene la misma marcación no mueve nada', function (): void {
    historialConElCarnet();
    // Ya marcó con el número nuevo a la misma fecha y hora.
    Asistencia::factory()->create(['pinReloj' => '760921002', 'fecha' => '2026-11-03', 'hora' => '08:00:00']);

    $this->artisan('sismark:cambiar-numero-reloj', ['viejo' => '7609210', 'nuevo' => '760921002', '--ejecutar' => true])
        ->expectsOutputToContain('No se movió nada')
        ->assertFailed();

    expect(Asistencia::where('pinReloj', '7609210')->count())->toBe(3)
        ->and(Licencia::where('pinReloj', '7609210')->count())->toBe(1);
});

test('solo acepta números y que sean distintos', function (string $viejo, string $nuevo): void {
    $this->artisan('sismark:cambiar-numero-reloj', ['viejo' => $viejo, 'nuevo' => $nuevo])
        ->assertFailed();
})->with([
    'con letras' => ['7609210-1B', '760921002'],
    'el mismo' => ['7609210', '7609210'],
]);
