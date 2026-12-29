<?php

use App\Models\Licencia;

beforeEach(function (): void {
    Licencia::factory()->create(['pinReloj' => '1111111', 'fecha' => '2026-10-10', 'tipo' => Licencia::TIPO_PERSONAL, 'origen' => Licencia::ORIGEN_PROPIO]);
    Licencia::factory()->create(['pinReloj' => '2222222', 'fecha' => '2026-10-10', 'tipo' => Licencia::TIPO_PERSONAL, 'origen' => Licencia::ORIGEN_MAMORE]);
    Licencia::factory()->create(['pinReloj' => '3333333', 'fecha' => '2026-10-10', 'tipo' => Licencia::TIPO_PERSONAL, 'origen' => Licencia::ORIGEN_SIA]);

    $this->actingAs(superAdmin());
});

test('el listado trae solo las licencias del origen elegido', function (string $origen, string $entra, array $quedanAfuera): void {
    $this->get(route('licencias.list', ['origen' => $origen]))
        ->assertOk()
        ->assertSee($entra)
        ->assertDontSee($quedanAfuera[0])
        ->assertDontSee($quedanAfuera[1]);
})->with([
    'propio' => [Licencia::ORIGEN_PROPIO, '1111111', ['2222222', '3333333']],
    'mamoré' => [Licencia::ORIGEN_MAMORE, '2222222', ['1111111', '3333333']],
    'sia' => [Licencia::ORIGEN_SIA, '3333333', ['1111111', '2222222']],
]);

test('sin origen, o con uno desconocido, el listado trae todas', function (string $origen): void {
    $this->get(route('licencias.list', ['origen' => $origen]))
        ->assertOk()
        ->assertSee('1111111')
        ->assertSee('2222222')
        ->assertSee('3333333');
})->with(['', 'inventado']);

test('la pantalla ofrece el filtro y deja elegido el origen de la URL', function (): void {
    $this->get(route('licencias.index', ['origen' => Licencia::ORIGEN_MAMORE]))
        ->assertOk()
        ->assertSee('id="f-origen"', false)
        ->assertSee('<option value="mamore" selected>Mamoré</option>', false);
});
