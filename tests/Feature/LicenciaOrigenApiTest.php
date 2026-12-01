<?php

use App\Models\Licencia;
use App\Models\SistemaExterno;
use App\Services\AsignadorTurnos;
use Illuminate\Support\Carbon;

/*
| Mamoré solo ofrece imprimir y dar de baja las licencias que el funcionario
| pidió desde su perfil. Para eso la API dice de dónde viene cada una, y la baja
| rechaza las que cargó Recursos Humanos, aunque sigan pendientes.
*/

beforeEach(function (): void {
    Carbon::setTestNow('2026-10-15');

    $mamore = SistemaExterno::create(['slug' => 'mamore', 'nombre' => 'Mamoré', 'activo' => true]);
    $this->withToken($mamore->createToken('mamore', ['licencias:read', 'licencias:write'])->plainTextToken);

    app(AsignadorTurnos::class)->asignar('111', turnoLunesAViernes(), Carbon::parse('2026-10-01'), Carbon::parse('2026-12-31'));
});

/**
 * Una licencia pendiente cargada por Recursos Humanos en SisMark.
 */
function licenciaDeRecursosHumanos(): Licencia
{
    return Licencia::factory()->create([
        'pinReloj' => '111', 'fecha' => '2026-10-22', 'estado' => Licencia::PENDIENTE,
        'origen' => Licencia::ORIGEN_PROPIO, 'tipo' => Licencia::TIPO_INSTITUCIONAL,
    ]);
}

test('el listado dice de dónde viene cada licencia', function (): void {
    $this->postJson('/api/v1/funcionarios/111/licencias', [
        'desde' => '2026-10-21', 'hasta' => '2026-10-21', 'motivo' => 'Cita médica', 'tCompleto' => true,
    ])->assertCreated();
    $deRecursosHumanos = licenciaDeRecursosHumanos();

    $origenes = collect($this->getJson('/api/v1/funcionarios/111/licencias?desde=2026-10-01&hasta=2026-10-31')
        ->assertOk()
        ->json('data'))
        ->pluck('origen', 'id');

    expect($origenes[$deRecursosHumanos->id])->toBe(Licencia::ORIGEN_PROPIO)
        ->and($origenes->filter(fn (string $origen): bool => $origen === Licencia::ORIGEN_MAMORE))->toHaveCount(1);
});

test('el detalle también dice de dónde viene', function (): void {
    $licencia = licenciaDeRecursosHumanos();

    $this->getJson("/api/v1/funcionarios/111/licencias/{$licencia->id}")
        ->assertOk()
        ->assertJsonPath('licencia.origen', Licencia::ORIGEN_PROPIO);
});

test('una licencia de Recursos Humanos no se da de baja desde Mamoré aunque siga pendiente', function (): void {
    $licencia = licenciaDeRecursosHumanos();

    $this->deleteJson("/api/v1/funcionarios/111/licencias/{$licencia->id}")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Esta licencia la registró Recursos Humanos, así que no se puede dar de baja desde acá.');

    expect(Licencia::query()->whereKey($licencia->id)->exists())->toBeTrue();
});

test('la que pidió el funcionario desde Mamoré se sigue dando de baja', function (): void {
    $this->postJson('/api/v1/funcionarios/111/licencias', [
        'desde' => '2026-10-21', 'hasta' => '2026-10-21', 'motivo' => 'Cita médica', 'tCompleto' => true,
    ])->assertCreated();

    $licencia = Licencia::query()->where('origen', Licencia::ORIGEN_MAMORE)->sole();

    $this->deleteJson("/api/v1/funcionarios/111/licencias/{$licencia->id}")->assertSuccessful();

    expect(Licencia::query()->whereKey($licencia->id)->exists())->toBeFalse();
});

test('una licencia de Mamoré ya aprobada no se anula desde Mamoré: se rechaza desde «Ver solicitud» en SisMark', function (): void {
    $aprobada = Licencia::factory()->create([
        'pinReloj' => '111', 'fecha' => '2026-10-22', 'estado' => Licencia::APROBADO,
        'origen' => Licencia::ORIGEN_MAMORE, 'tipo' => Licencia::TIPO_PERSONAL,
    ]);

    $this->deleteJson("/api/v1/funcionarios/111/licencias/{$aprobada->id}")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Esta licencia ya fue resuelta por Recursos Humanos, así que no se puede dar de baja desde acá.');

    expect($aprobada->fresh()->estado)->toBe(Licencia::APROBADO);

    $this->actingAs(superAdmin())
        ->get(route('licencias.show', $aprobada))
        ->assertOk()
        ->assertSee('Rechazar licencia aprobada')
        ->assertSee(route('licencias.rechazar', $aprobada));

    $this->patch(route('licencias.rechazar', $aprobada), ['observacion' => 'Se canceló la comisión.'])
        ->assertRedirect()
        ->assertSessionHas('estado');

    expect($aprobada->fresh())
        ->estado->toBe(Licencia::RECHAZADO)
        ->observacion->toBe('Se canceló la comisión.');

    // Ya rechazada, no queda nada que rechazar.
    $this->get(route('licencias.show', $aprobada))->assertDontSee('Rechazar licencia aprobada');
});
