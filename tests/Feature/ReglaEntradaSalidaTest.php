<?php

use App\Models\AsignacionHorario;
use App\Models\Asistencia;
use App\Models\Horario;
use App\Models\Persona;
use App\Services\ProcesadorAsistencia as P;
use Illuminate\Support\Carbon;

/*
| Qué marca queda como entrada y cuál como salida, con un horario de 08:00 a
| 16:00 que acepta la entrada de 07:00 a 10:00 (tolerancia hasta 08:10) y la
| salida de 15:45 a 22:00 (sin salida anticipada desde las 16:00).
|
| La entrada es la **primera** marca de su ventana y la salida la **última** de
| la suya. Todos los casos caen el miércoles 11/11/2026.
*/

beforeEach(function (): void {
    $hora = fn (string $hms): Carbon => Carbon::parse("1899-12-30 {$hms}");

    $horario = Horario::factory()->create([
        'dia' => '4',
        'nombreHorario' => 'MIE: 08:00 - 16:00',
        'hEntrada' => $hora('08:00'),
        'hTolerancia' => $hora('08:10'),
        'eMinima' => $hora('07:00'),
        'eMaxima' => $hora('10:00'),
        'hSalida' => $hora('16:00'),
        'sTolerancia' => $hora('16:00'),
        'sMinima' => $hora('15:45'),
        'sMaxima' => $hora('22:00'),
    ]);

    AsignacionHorario::factory()->create([
        'pinReloj' => '222', 'horario_id' => $horario->id,
        'desde' => '2026-11-01', 'hasta' => '2026-11-30',
    ]);
});

/**
 * Marca cada hora el 11/11 y devuelve el bloque procesado de ese día.
 *
 * @param  list<string>  $horas
 * @return array{estado: string, entrada: string, salida: string, atraso: int, anticipo: int}
 */
function procesarMiercoles(array $horas): array
{
    foreach ($horas as $hora) {
        Asistencia::factory()->create(['pinReloj' => '222', 'fecha' => '2026-11-11', 'hora' => $hora]);
    }

    $dia = app(P::class)
        ->procesarConTramos('222', Carbon::parse('2026-11-11'), Carbon::parse('2026-11-11'), null)
        ->first();
    $bloque = $dia['bloques'][0];

    return [
        'estado' => $dia['estado'],
        'entrada' => P::hora($bloque['entrada']),
        'salida' => P::hora($bloque['salida']),
        'atraso' => intdiv($bloque['atraso'], 60),
        'anticipo' => $bloque['anticipo'],
    ];
}

test('la entrada es la primera marca de la ventana de entrada', function (array $marcas, string $entrada, string $estado, int $atraso): void {
    $resultado = procesarMiercoles([...$marcas, '16:05:00']);

    expect($resultado['entrada'])->toBe($entrada)
        ->and($resultado['salida'])->toBe('16:05:00')
        ->and($resultado['estado'])->toBe($estado)
        ->and($resultado['atraso'])->toBe($atraso);
})->with([
    '1 · 07:45' => [['07:45:00'], '07:45:00', P::CUMPLE, 0],
    '2 · 07:45, 08:05, 08:16, 09:00' => [['07:45:00', '08:05:00', '08:16:00', '09:00:00'], '07:45:00', P::CUMPLE, 0],
    '3 · 08:05' => [['08:05:00'], '08:05:00', P::CUMPLE, 0],
    '4 · 08:10:59' => [['08:10:59'], '08:10:59', P::CUMPLE, 0],
    '5 · 08:11:00' => [['08:11:00'], '08:11:00', P::ATRASO, 11],
    '6 · 08:16' => [['08:16:00'], '08:16:00', P::ATRASO, 16],
    '7 · 06:50, 08:20' => [['06:50:00', '08:20:00'], '08:20:00', P::ATRASO, 20],
    '8 · 06:59:20, 07:01:03' => [['06:59:20', '07:01:03'], '07:01:03', P::CUMPLE, 0],
    '9 · 10:30' => [['10:30:00'], '—', P::SIN_ENTRADA, 0],
]);

test('sin ninguna marca el día es falta', function (): void {
    expect(procesarMiercoles([])['estado'])->toBe(P::FALTA);
});

test('la salida es la última marca de la ventana de salida', function (array $marcas, string $salida, string $estado, int $anticipo): void {
    $resultado = procesarMiercoles(['07:50:00', ...$marcas]);

    expect($resultado['entrada'])->toBe('07:50:00')
        ->and($resultado['salida'])->toBe($salida)
        ->and($resultado['estado'])->toBe($estado)
        ->and($resultado['anticipo'])->toBe($anticipo);
})->with([
    'A · 16:05' => [['16:05:00'], '16:05:00', P::CUMPLE, 0],
    'B · 16:00:01, 16:59, 21:00' => [['16:00:01', '16:59:00', '21:00:00'], '21:00:00', P::CUMPLE, 0],
    'C · 15:50' => [['15:50:00'], '15:50:00', P::CUMPLE, 600],
    'D · 15:50, 16:05' => [['15:50:00', '16:05:00'], '16:05:00', P::CUMPLE, 0],
    'E · 15:30' => [['15:30:00'], '—', P::ABANDONO, 0],
    'F · 15:30, 15:46' => [['15:30:00', '15:46:00'], '15:46:00', P::CUMPLE, 840],
    'G · 15:44:30, 15:45:10' => [['15:44:30', '15:45:10'], '15:45:10', P::CUMPLE, 890],
    'H · 15:50, 22:30' => [['15:50:00', '22:30:00'], '15:50:00', P::CUMPLE, 600],
    'I · 22:30' => [['22:30:00'], '—', P::SIN_SALIDA, 0],
    'J · sin marcas a la tarde' => [[], '—', P::SIN_SALIDA, 0],
]);

test('de un día con muchas marcas al reporte entran solo una entrada y una salida', function (): void {
    Persona::factory()->create(['ci' => '222']);

    foreach (['06:50:00', '07:45:00', '08:05:00', '08:16:00', '09:00:00', '10:30:00', '12:30:00', '15:30:00', '15:50:00', '16:00:01', '16:59:00', '21:00:00', '22:30:00'] as $hora) {
        Asistencia::factory()->create(['pinReloj' => '222', 'fecha' => '2026-11-11', 'hora' => $hora]);
    }

    $this->actingAs(superAdmin())
        ->get(route('reportes.marcaciones.procesado.generar', ['persona' => '222', 'desde' => '2026-11-11', 'hasta' => '2026-11-11']))
        ->assertOk()
        ->assertSeeInOrder(['11/11/2026', 'MIE: 08:00 - 16:00', '07:45:00', '21:00:00'])
        ->assertDontSee('06:50:00')
        ->assertDontSee('08:05:00')
        ->assertDontSee('15:50:00')
        ->assertDontSee('16:00:01')
        ->assertDontSee('22:30:00');
});
