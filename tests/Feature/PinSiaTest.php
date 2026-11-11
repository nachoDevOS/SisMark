<?php

use App\Models\Persona;
use Illuminate\Support\Facades\Http;

/*
| `personas.pinSia` es el PIN del sistema viejo (SIA) y solo se muestra: las
| pantallas lo leen de esa columna.
*/
beforeEach(function (): void {
    config(['services.mamore.url' => 'https://mamore.test/api', 'services.mamore.token' => 'token']);

    // Sin ficha en Mamoré: la pantalla arma la suya con la base local.
    Http::fake(['*' => Http::response(['message' => 'Persona no encontrada.'], 404)]);
});

test('la ficha del funcionario sigue mostrando el PIN viejo', function (): void {
    $persona = Persona::factory()->create(['ci' => '7609210', 'pinSia' => '1632']);

    $this->actingAs(superAdmin())
        ->get(route('funcionarios.show', ['persona' => $persona->ci]))
        ->assertOk()
        ->assertSee('1632');
});

test('la lista de funcionarios del SIA sigue mostrando el PIN viejo', function (): void {
    Persona::factory()->create(['ci' => '7609210', 'pinSia' => '1632']);

    $this->actingAs(superAdmin())
        ->get(route('funcionarios.list', ['fuente' => 'sia']))
        ->assertOk()
        ->assertSee('1632');
});

test('el reporte procesado con la ficha local sigue mostrando el PIN viejo', function (): void {
    Persona::factory()->create(['ci' => '7609210', 'pinSia' => '1632']);

    $this->actingAs(superAdmin())
        ->get(route('reportes.marcaciones.procesado.generar', [
            'persona' => '7609210', 'desde' => '2026-11-02', 'hasta' => '2026-11-06',
        ]))
        ->assertOk()
        ->assertSee('PIN reloj 1632');
});

test('el buscador del reporte sigue mostrando el PIN viejo junto al nombre', function (): void {
    // Sin Mamoré configurado el buscador lee la base local, que es donde vive el PIN viejo.
    config(['services.mamore.url' => null, 'services.mamore.token' => null]);

    Persona::factory()->create(['ci' => '7609210', 'pinSia' => '1632', 'paterno' => 'ABREGO']);

    $this->actingAs(superAdmin())
        ->getJson(route('reportes.marcaciones.funcionarios', ['q' => 'ABREGO']))
        ->assertOk()
        ->assertJsonFragment(['id' => '7609210'])
        ->assertSee('(PIN 1632)');
});
