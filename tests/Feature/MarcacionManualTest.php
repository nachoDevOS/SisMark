<?php

use App\Models\Asistencia;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/*
| La marcación manual se carga con el número de reloj (`pin_reloj`) que Mamoré
| le dio a la persona, no con el carnet: con complemento son distintos.
*/
beforeEach(function (): void {
    config(['services.mamore.url' => 'https://mamore.test/api', 'services.mamore.token' => 'token']);
});

/**
 * Mamoré con dos personas: una sin complemento (su número es el carnet) y una
 * con número generado. Va aparte del `beforeEach` porque el primer `fake` que
 * coincide es el que responde, y una prueba necesita a Mamoré caído.
 */
function mamoreConDosPersonas(): void
{
    Http::fake([
        'mamore.test/api/people/ci/7633685*' => Http::response(['data' => [
            'ci' => '7633685', 'full_name' => 'IGNACIO MOLINA GUZMAN', 'pin_reloj' => '7633685', 'pin_reloj_origen' => 'ci',
        ]]),
        'mamore.test/api/people/ci/760921002*' => Http::response(['data' => [
            'ci' => '7609210', 'extension' => '1B', 'full_ci' => '7609210-1B', 'issued' => 'BN', 'full_name' => 'JORGE ABREGO',
            'pin_reloj' => '760921002', 'pin_reloj_origen' => 'generado',
        ]]),
        '*' => Http::response(['message' => 'No encontrado'], 404),
    ]);
}

/**
 * @return array<string, string>
 */
function marcacionManual(string $pin, string $observacion = 'Papeleta de salida firmada por el jefe'): array
{
    return ['ci' => $pin, 'fecha' => '2026-10-15', 'hora' => '08:00', 'observacion' => $observacion];
}

test('el motivo de la marcación manual pide al menos 15 caracteres', function (): void {
    mamoreConDosPersonas();
    $this->actingAs(superAdmin())
        ->post(route('marcaciones.store'), marcacionManual('7633685', 'Muy corto'))
        ->assertSessionHasErrors('observacion');

    expect(Asistencia::query()->count())->toBe(0);
});

test('la marcación manual guarda quién la cargó y su motivo', function (): void {
    mamoreConDosPersonas();
    $usuario = superAdmin();

    $this->actingAs($usuario)
        ->post(route('marcaciones.store'), marcacionManual('7633685'))
        ->assertSessionHasNoErrors();

    $marcacion = Asistencia::query()->sole();

    expect($marcacion->tipo)->toBe(Asistencia::TIPO_MANUAL)
        ->and($marcacion->registerUser_id)->toBe($usuario->id);
});

test('el listado muestra autor y motivo solo en las marcaciones manuales', function (): void {
    mamoreConDosPersonas();
    $autor = User::factory()->create(['name' => 'Ana Cargadora']);

    $this->actingAs($autor);
    Asistencia::factory()->create([
        'tipo' => Asistencia::TIPO_MANUAL,
        'observacion' => 'Equipo caído toda la mañana',
    ]);
    Asistencia::factory()->create([
        'tipo' => Asistencia::TIPO_RELOJ,
        'observacion' => 'Nota que no debe verse',
    ]);

    $this->actingAs(superAdmin())
        ->get(route('marcaciones.list'))
        ->assertOk()
        ->assertSee('Ana Cargadora')
        ->assertSee('Equipo caído toda la mañana')
        ->assertDontSee('Nota que no debe verse');
});

test('acepta el número de reloj que generó Mamoré para un carnet con complemento', function (): void {
    mamoreConDosPersonas();
    $this->actingAs(superAdmin())
        ->post(route('marcaciones.store'), marcacionManual('760921002'))
        ->assertSessionHasNoErrors();

    expect(Asistencia::query()->sole()->pinReloj)->toBe('760921002');
});

test('no acepta el carnet aunque esté en la base local del SIA', function (): void {
    mamoreConDosPersonas();
    Persona::factory()->create(['ci' => '7609210']);

    $this->actingAs(superAdmin())
        ->post(route('marcaciones.store'), marcacionManual('7609210'))
        ->assertSessionHasErrors(['ci' => 'No existe en Mamoré un funcionario con ese número de reloj.']);

    expect(Asistencia::query()->count())->toBe(0);
});

test('el número de reloj lleva solo dígitos', function (): void {
    mamoreConDosPersonas();
    $this->actingAs(superAdmin())
        ->post(route('marcaciones.store'), marcacionManual('7609210-1B'))
        ->assertSessionHasErrors(['ci' => 'El número de reloj lleva solo dígitos.']);

    expect(Asistencia::query()->count())->toBe(0);
});

test('el modal averigua a quién corresponde un número de reloj sin mirar contratos', function (): void {
    mamoreConDosPersonas();

    $this->actingAs(superAdmin())
        ->getJson(route('marcaciones.funcionario', ['pin' => '760921002']))
        ->assertSuccessful()
        ->assertExactJson(['nombre' => 'JORGE ABREGO', 'pin' => '760921002', 'carnet' => '7609210-1B BN', 'cargo' => null, 'foto' => null]);

    Http::assertNotSent(fn ($pedido): bool => str_contains($pedido->url(), '/contracts'));
});

test('el modal avisa cuando el número de reloj no existe en Mamoré', function (): void {
    mamoreConDosPersonas();

    $this->actingAs(superAdmin())
        ->getJson(route('marcaciones.funcionario', ['pin' => '7609210']))
        ->assertNotFound()
        ->assertJsonPath('error', 'No existe en Mamoré un funcionario con ese número de reloj.');
});

test('el modal no consulta a Mamoré por un número con letras', function (): void {
    Http::fake();

    $this->actingAs(superAdmin())
        ->getJson(route('marcaciones.funcionario', ['pin' => '7609210-1B']))
        ->assertUnprocessable();

    Http::assertNothingSent();
});

test('el modal avisa cuando Mamoré no responde', function (): void {
    Http::fake(['*' => Http::response([], 500)]);

    $this->actingAs(superAdmin())
        ->getJson(route('marcaciones.funcionario', ['pin' => '7633685']))
        ->assertStatus(502);
});

test('averiguar a quién corresponde un número de reloj pide el permiso de cargar marcaciones', function (): void {
    mamoreConDosPersonas();

    $this->actingAs(User::factory()->create())
        ->getJson(route('marcaciones.funcionario', ['pin' => '7633685']))
        ->assertForbidden();
});

test('la pantalla de marcaciones trae la consulta de a quién corresponde el número', function (): void {
    $this->actingAs(superAdmin())
        ->get(route('marcaciones.index'))
        ->assertSuccessful()
        ->assertSee('marcaciones\/ajax\/funcionario', false);
});

test('si Mamoré no responde no guarda la marcación', function (): void {
    Http::fake(['*' => Http::response([], 500)]);

    $this->actingAs(superAdmin())
        ->post(route('marcaciones.store'), marcacionManual('7633685'))
        ->assertSessionHasErrors('ci');

    expect(Asistencia::query()->count())->toBe(0);
});
