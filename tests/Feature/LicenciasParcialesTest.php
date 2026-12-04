<?php

use App\Models\AsignacionHorario;
use App\Models\Asistencia;
use App\Models\Horario;
use App\Models\Licencia;
use App\Models\SistemaExterno;
use App\Services\ProcesadorAsistencia as P;
use App\Services\RegistroLicencia;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow('2026-10-26');

    // Lunes de 08:00 a 16:00. El 19/10/2026 es lunes.
    $this->horario = horario(2, '08:00', '16:00');

    AsignacionHorario::factory()->create([
        'pinReloj' => '111', 'horario_id' => $this->horario->id,
        'desde' => '2026-01-01', 'hasta' => '2026-12-31',
    ]);
});

function licenciaParcial(Horario $horario, string $entra, string $sale): Licencia
{
    return Licencia::factory()->porHoras($entra, $sale)->create([
        'pinReloj' => '111', 'fecha' => '2026-10-19', 'horario_id' => $horario->id, 'tipo' => Licencia::TIPO_INSTITUCIONAL,
    ]);
}

/**
 * Anota para el 19/10 con el servicio de alta y devuelve el conteo.
 *
 * @return array{creadas: int, existentes: int, fueraDeVigencia: int, sinHorario: int, diasSinHorario: list<string>, funcionarios: int}
 */
function anotarEl19(?string $entra, ?string $sale): array
{
    $registro = app(RegistroLicencia::class);
    $dia = Carbon::parse('2026-10-19');
    // Hasta el martes, que no tiene horario: sqlite guarda la fecha con hora y
    // un rango de un solo día no encontraría lo ya anotado.
    $hasta = Carbon::parse('2026-10-20');

    return $registro->anotar($registro->horariosDelRango(['111'], $dia, $hasta), $dia, $hasta, [
        'tCompleto' => $entra === null,
        'goceHaberes' => true,
        'motivo' => 'Trámite',
        'lEntra' => $entra,
        'lSale' => $sale,
        'usuario' => 'rrhh',
        'usuarioId' => null,
        'tipo' => Licencia::TIPO_INSTITUCIONAL,
    ]);
}

/**
 * El único bloque del lunes 19/10, procesado.
 *
 * @return array<string, mixed>
 */
function bloqueDel19(): array
{
    $dia = app(P::class)
        ->procesarConTramos('111', Carbon::parse('2026-10-19'), Carbon::parse('2026-10-19'), null)
        ->first();

    return $dia['bloques'][0] + ['estadoDia' => $dia['estado']];
}

function marcarEl19(string ...$horas): void
{
    foreach ($horas as $hora) {
        Asistencia::factory()->create(['pinReloj' => '111', 'fecha' => '2026-10-19', 'hora' => "{$hora}:00"]);
    }
}

test('otra licencia parcial del mismo día entra si no se pisa con la que ya había', function (): void {
    licenciaParcial($this->horario, '12:00', '16:00');

    expect(anotarEl19('08:00', '12:00'))->toMatchArray(['creadas' => 1, 'existentes' => 0]);
    expect(Licencia::where('pinReloj', '111')->count())->toBe(2);
});

test('la que se pisa con una ya anotada no entra', function (?string $entra, ?string $sale): void {
    licenciaParcial($this->horario, '12:00', '16:00');

    expect(anotarEl19($entra, $sale))->toMatchArray(['creadas' => 0, 'existentes' => 1]);
})->with([
    'tramo superpuesto' => ['11:00', '13:00'],
    'horario completo' => [null, null],
]);

test('nada entra sobre una licencia de horario completo', function (): void {
    Licencia::factory()->create([
        'pinReloj' => '111', 'fecha' => '2026-10-19', 'horario_id' => $this->horario->id, 'tipo' => Licencia::TIPO_INSTITUCIONAL,
    ]);

    expect(anotarEl19('08:00', '09:00'))->toMatchArray(['creadas' => 0, 'existentes' => 1]);
});

test('dos licencias pegadas cubren el horario entero sin marcas', function (): void {
    licenciaParcial($this->horario, '12:00', '16:00');
    licenciaParcial($this->horario, '08:00', '12:00');

    $bloque = bloqueDel19();

    expect($bloque['estado'])->toBe(P::CUMPLE)
        ->and($bloque['entradaExigida'])->toBeFalse()
        ->and($bloque['salidaExigida'])->toBeFalse()
        ->and($bloque['licenciado'])->toBe(8 * 3600)
        ->and($bloque['computado'])->toBe($bloque['esperado'])
        ->and($bloque['licencias'])->toHaveCount(2);
});

test('el hueco entre dos licencias que tapan los bordes se acredita si marcó adentro', function (): void {
    licenciaParcial($this->horario, '08:00', '09:00');
    licenciaParcial($this->horario, '14:00', '16:00');
    marcarEl19('09:02', '14:01');

    $bloque = bloqueDel19();

    expect($bloque['estado'])->toBe(P::CUMPLE)
        ->and($bloque['licenciado'])->toBe(3 * 3600)
        ->and($bloque['computado'])->toBe($bloque['esperado']);
});

test('sin marcas en el hueco entre las licencias es falta', function (): void {
    licenciaParcial($this->horario, '08:00', '09:00');
    licenciaParcial($this->horario, '14:00', '16:00');

    $bloque = bloqueDel19();

    expect($bloque['estado'])->toBe(P::FALTA)
        ->and($bloque['computado'])->toBe(3 * 3600)
        ->and($bloque['avisos'])->toContain('No marcó en el tiempo que quedaba entre las licencias.');
});

test('con entrada y salida marcadas, dos licencias en el medio descuentan solo su tiempo', function (): void {
    licenciaParcial($this->horario, '10:00', '11:00');
    licenciaParcial($this->horario, '13:00', '14:00');
    marcarEl19('07:58', '16:03');

    $bloque = bloqueDel19();

    expect($bloque['estado'])->toBe(P::CUMPLE)
        ->and($bloque['entradaExigida'])->toBeTrue()
        ->and($bloque['salidaExigida'])->toBeTrue()
        ->and($bloque['licenciado'])->toBe(2 * 3600)
        ->and($bloque['computado'])->toBe($bloque['esperado']);
});

test('la licencia que arranca dentro de la tolerancia cubre la entrada y el día queda completo', function (string $entra, string $sale, int $licenciado): void {
    licenciaParcial($this->horario, $entra, $sale);
    marcarEl19('16:00');

    $bloque = bloqueDel19();

    expect($bloque['estado'])->toBe(P::CUMPLE)
        ->and($bloque['entradaExigida'])->toBeFalse()
        ->and($bloque['atraso'])->toBe(0)
        ->and($bloque['licenciado'])->toBe($licenciado)
        ->and($bloque['computado'])->toBe($bloque['esperado']);
})->with([
    'arranca en la entrada, 08:00' => ['08:00', '09:00', 3600],
    'arranca 08:01' => ['08:01', '09:00', 59 * 60],
    'arranca 08:05' => ['08:05', '09:05', 3600],
    'arranca 08:08' => ['08:08', '09:05', 57 * 60],
    'arranca en el borde de la tolerancia, 08:10' => ['08:10', '10:00', 110 * 60],
    'termina justo en la entrada, 07:30–08:00' => ['07:30', '08:00', 0],
    'cruza la entrada, 07:30–08:05' => ['07:30', '08:05', 5 * 60],
]);

test('la licencia que arranca después de la tolerancia exige marcar la entrada', function (): void {
    licenciaParcial($this->horario, '08:11', '09:00');
    marcarEl19('16:00');

    $bloque = bloqueDel19();

    expect($bloque['estado'])->toBe(P::ABANDONO)
        ->and($bloque['entradaExigida'])->toBeTrue()
        ->and($bloque['avisos'])->toContain('La licencia no cubre la hora de entrada: la marca era obligatoria.');
});

test('después de la tolerancia, marcando la entrada antes de la licencia el día queda completo', function (): void {
    licenciaParcial($this->horario, '08:11', '09:00');
    marcarEl19('08:05', '16:00');

    $bloque = bloqueDel19();

    expect($bloque['estado'])->toBe(P::CUMPLE)
        ->and($bloque['computado'])->toBe($bloque['esperado']);
});

test('la licencia que termina antes de la entrada no cubre nada', function (): void {
    licenciaParcial($this->horario, '07:30', '07:50');
    marcarEl19('08:20', '16:00');

    $bloque = bloqueDel19();

    expect($bloque['estado'])->toBe(P::ATRASO)
        ->and($bloque['entradaExigida'])->toBeTrue()
        ->and($bloque['atraso'])->toBe(20 * 60)
        ->and($bloque['licenciado'])->toBe(0);
});

test('con la entrada cubierta por la tolerancia, la marca tardía no cuenta como atraso', function (): void {
    licenciaParcial($this->horario, '08:05', '09:05');
    marcarEl19('08:40', '16:00');

    $bloque = bloqueDel19();

    expect($bloque['estado'])->toBe(P::CUMPLE)
        ->and($bloque['entrada'])->toBeNull()
        ->and($bloque['atraso'])->toBe(0);
});

test('la licencia dentro de la tolerancia cubre la entrada, no la salida', function (): void {
    licenciaParcial($this->horario, '08:05', '09:05');

    $bloque = bloqueDel19();

    expect($bloque['estado'])->toBe(P::SIN_SALIDA)
        ->and($bloque['salidaExigida'])->toBeTrue();
});

test('la licencia que arranca en la tolerancia y llega a la salida cubre el horario sin marcas', function (): void {
    licenciaParcial($this->horario, '08:10', '16:00');

    $bloque = bloqueDel19();

    expect($bloque['estado'])->toBe(P::CUMPLE)
        ->and($bloque['entradaExigida'])->toBeFalse()
        ->and($bloque['salidaExigida'])->toBeFalse()
        ->and($bloque['licenciado'])->toBe(7 * 3600 + 50 * 60)
        ->and($bloque['computado'])->toBe($bloque['esperado']);
});

test('la API avisa a Mamoré que la entrada la cubre la licencia que arranca en la tolerancia', function (): void {
    licenciaParcial($this->horario, '08:05', '09:05');
    marcarEl19('16:00');

    $mamore = SistemaExterno::create(['slug' => 'mamore', 'nombre' => 'Mamoré', 'activo' => true]);

    $this->withToken($mamore->createToken('mamore', ['asistencia:read'])->plainTextToken)
        ->getJson('/api/v1/funcionarios/111/asistencia?'.http_build_query([
            'desde' => '2026-10-19',
            'hasta' => '2026-10-19',
            'contratos' => [['desde' => '2026-01-01']],
        ]))
        ->assertSuccessful()
        ->assertJsonPath('data.0.bloques.0.entradaPorLicencia', true)
        ->assertJsonPath('data.0.bloques.0.salidaPorLicencia', false)
        ->assertJsonPath('data.0.bloques.0.estado', P::CUMPLE);
});

test('la API manda todas las licencias del horario, como el reporte impreso', function (): void {
    licenciaParcial($this->horario, '10:00', '11:00');
    licenciaParcial($this->horario, '13:00', '14:00');
    marcarEl19('07:58', '16:03');

    $mamore = SistemaExterno::create(['slug' => 'mamore', 'nombre' => 'Mamoré', 'activo' => true]);

    $respuesta = $this->withToken($mamore->createToken('mamore', ['asistencia:read'])->plainTextToken)
        ->getJson('/api/v1/funcionarios/111/asistencia?'.http_build_query([
            'desde' => '2026-10-19',
            'hasta' => '2026-10-19',
            'contratos' => [['desde' => '2026-01-01']],
        ]))
        ->assertSuccessful();

    expect(array_column($respuesta->json('data.0.bloques.0.licencias'), 'entrada'))->toBe(['10:00', '13:00'])
        ->and(array_column($respuesta->json('data.0.bloques.0.licencias'), 'salida'))->toBe(['11:00', '14:00'])
        ->and($respuesta->json('data.0.bloques.0.licencia.entrada'))->toBe('10:00');
});

test('un horario sin licencias manda la lista vacía', function (): void {
    $mamore = SistemaExterno::create(['slug' => 'mamore', 'nombre' => 'Mamoré', 'activo' => true]);

    $this->withToken($mamore->createToken('mamore', ['asistencia:read'])->plainTextToken)
        ->getJson('/api/v1/funcionarios/111/asistencia?'.http_build_query([
            'desde' => '2026-10-19',
            'hasta' => '2026-10-19',
            'contratos' => [['desde' => '2026-01-01']],
        ]))
        ->assertSuccessful()
        ->assertJsonPath('data.0.bloques.0.licencias', [])
        ->assertJsonPath('data.0.bloques.0.licencia', null);
});

test('el botón de la pantalla Licenciar se traba y dice «Guardando…» mientras envía', function (): void {
    $this->actingAs(superAdmin())
        ->get(route('licencias.create'))
        ->assertOk()
        ->assertSee('x-on:submit="guardando = true"', false)
        ->assertSee('Guardando…');
});

test('lo que se anota desde SisMark nace pendiente y no justifica hasta aprobarse', function (): void {
    $conteo = anotarEl19('08:00', '12:00');

    expect(Licencia::where('pinReloj', '111')->pluck('estado')->all())->toBe([Licencia::PENDIENTE])
        ->and(app(RegistroLicencia::class)->mensaje($conteo))->toContain('pendiente(s) de aprobación')
        ->and(bloqueDel19()['licencias'])->toBe([]);
});
