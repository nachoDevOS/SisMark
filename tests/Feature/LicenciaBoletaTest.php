<?php

use App\Models\Licencia;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/*
| Boleta de salida oficial: la misma que imprime Mamoré, con las horas en 24 h.
| El nombre sale de la ficha de Mamoré; cargo y dependencia, del contrato que
| cubría el día de la licencia, y si no hay ninguno, de la ficha.
*/
beforeEach(function (): void {
    config(['services.mamore.url' => 'https://mamore.test/api', 'services.mamore.token' => 'token']);
});

/**
 * Mamoré con la persona 7633685: su ficha —con o sin contrato vigente— y sus
 * contratos. Los contratos van primero: el patrón de la ficha también
 * atraparía `/contracts`.
 *
 * @param  list<array<string, mixed>>  $contratos
 */
function mamoreParaBoleta(bool $conContratoVigente = true, array $contratos = []): void
{
    Http::fake([
        'mamore.test/api/people/ci/7633685/contracts*' => Http::response(['data' => $contratos]),
        'mamore.test/api/people/ci/7633685*' => Http::response(['data' => [
            'ci' => '7633685', 'full_name' => 'IGNACIO MOLINA GUZMAN', 'pin_reloj' => '7633685', 'pin_reloj_origen' => 'ci',
            'contrato' => $conContratoVigente ? [
                'status' => 'firmado', 'start' => '2026-01-05', 'finish' => '2026-12-31',
                'cargo_completo' => 'DESARROLLADOR DE SISTEMAS - (Analista II)',
                'direccion_administrativa' => ['sigla' => 'SDAF', 'nombre' => 'SECRETARÍA DE ADMINISTRACIÓN Y FINANZAS'],
                'unidad_administrativa' => ['nombre' => 'DIRECCIÓN DE SISTEMAS Y TELECOMUNICACIONES'],
            ] : null,
        ]]),
        '*' => Http::response(['data' => []]),
    ]);
}

test('con el contrato ya concluido, la boleta lleva el cargo y la dependencia del contrato de ese día', function (): void {
    // Contrato hasta ayer, licencia de ayer, boleta impresa hoy: la ficha ya no
    // tiene contrato vigente del que leer el cargo.
    Carbon::setTestNow('2026-12-01 10:00');
    mamoreParaBoleta(conContratoVigente: false, contratos: [[
        'id' => 1, 'status' => 'concluido', 'start' => '2026-06-01', 'finish' => '2026-11-30',
        'cargo_completo' => 'TÉCNICO DE SOPORTE - (Técnico II)',
        'job' => ['name' => 'Técnico II'],
        'direccion_administrativa' => ['sigla' => 'SDAF', 'nombre' => 'SECRETARÍA DE ADMINISTRACIÓN Y FINANZAS'],
        'unidad_administrativa' => ['nombre' => 'UNIDAD DE REDES'],
    ]]);

    $licencia = Licencia::factory()->porHoras('12:00', '16:00')->create([
        'tipo' => Licencia::TIPO_PERSONAL, 'pinReloj' => '7633685', 'fecha' => '2026-11-30',
    ]);

    $this->actingAs(superAdmin())
        ->get(route('licencias.boleta', $licencia))
        ->assertOk()
        ->assertSee('TÉCNICO DE SOPORTE - (Técnico II)')
        ->assertSee('SDAF — UNIDAD DE REDES');
});

test('sin el cargo completo de Mamoré, la boleta lleva el ítem del contrato de ese día', function (): void {
    mamoreParaBoleta(conContratoVigente: false, contratos: [[
        'id' => 1, 'status' => 'concluido', 'start' => '2026-06-01', 'finish' => '2026-11-30',
        'job' => ['name' => 'Técnico II'],
        'direccion_administrativa' => ['sigla' => 'SDAF'],
        'unidad_administrativa' => ['nombre' => 'UNIDAD DE REDES'],
    ]]);

    $licencia = Licencia::factory()->create(['tipo' => Licencia::TIPO_PERSONAL, 'pinReloj' => '7633685', 'fecha' => '2026-11-30']);

    $this->actingAs(superAdmin())
        ->get(route('licencias.boleta', $licencia))
        ->assertOk()
        ->assertSee('Técnico II')
        ->assertSee('SDAF — UNIDAD DE REDES');
});

test('imprime la boleta con la hora de salida en 24 h', function (): void {
    mamoreParaBoleta();
    $licencia = Licencia::factory()->porHoras('15:30', '16:00')->create([
        'tipo' => Licencia::TIPO_PERSONAL, 'pinReloj' => '7633685', 'fecha' => '2026-12-01', 'motivo' => 'Trámite personal',
    ]);

    $this->actingAs(superAdmin())
        ->get(route('licencias.boleta', $licencia))
        ->assertOk()
        ->assertSeeInOrder(['BOLETA DE SALIDA OFICIAL', 'cortar aquí', 'BOLETA DE SALIDA OFICIAL'])
        ->assertSee('IGNACIO MOLINA GUZMAN')
        ->assertSee('SDAF — DIRECCIÓN DE SISTEMAS Y TELECOMUNICACIONES')
        ->assertSee('DESARROLLADOR DE SISTEMAS - (Analista II)')
        ->assertSee('Trámite personal')
        ->assertSee('30 min (de 15:30 a 16:00)')
        ->assertSeeInOrder(['HORA DE SALIDA:', '15:30', 'HORA DE LLEGADA:'])
        ->assertDontSee('03:30')
        ->assertSee('1 de diciembre de 2026')
        ->assertSee('<svg', false);
});

test('una licencia de jornada completa de varios días lleva el rango', function (): void {
    mamoreParaBoleta();
    $solicitud = 'SOL-BOLETA';

    foreach (['2026-12-01', '2026-12-02', '2026-12-03'] as $fecha) {
        Licencia::factory()->create(['tipo' => Licencia::TIPO_PERSONAL, 'pinReloj' => '7633685', 'fecha' => $fecha, 'solicitud' => $solicitud]);
    }

    $primera = Licencia::query()->where('solicitud', $solicitud)->orderBy('fecha')->first();

    $this->actingAs(superAdmin())
        ->get(route('licencias.boleta', $primera))
        ->assertOk()
        ->assertSee('Jornada completa')
        ->assertSee('1 de diciembre de 2026')
        ->assertSee('3 de diciembre de 2026');
});

test('una licencia rechazada no tiene boleta ni botón para imprimirla', function (): void {
    mamoreParaBoleta();
    $rechazada = Licencia::factory()->create(['tipo' => Licencia::TIPO_PERSONAL, 'pinReloj' => '7633685', 'estado' => Licencia::RECHAZADO]);

    $this->actingAs(superAdmin());

    $this->get(route('licencias.boleta', $rechazada))->assertForbidden();
    $this->get(route('licencias.show', $rechazada))->assertDontSee(route('licencias.boleta', $rechazada));
});

test('el botón para imprimir la boleta está en la ficha de la solicitud y no en el listado', function (): void {
    mamoreParaBoleta();
    $licencia = Licencia::factory()->create(['tipo' => Licencia::TIPO_PERSONAL, 'pinReloj' => '7633685']);

    $this->actingAs(superAdmin());

    $this->get(route('licencias.show', $licencia))
        ->assertOk()
        ->assertSee(route('licencias.boleta', $licencia));

    $this->get(route('licencias.list'))
        ->assertOk()
        ->assertSee(route('licencias.show', $licencia))
        ->assertDontSee(route('licencias.boleta', $licencia));
});

test('sin permiso para ver licencias no se imprime la boleta', function (): void {
    mamoreParaBoleta();
    $licencia = Licencia::factory()->create(['tipo' => Licencia::TIPO_PERSONAL, 'pinReloj' => '7633685']);

    $this->actingAs(usuarioCon('ViewAny:Licencia'))
        ->get(route('licencias.boleta', $licencia))
        ->assertForbidden();
});
