<?php

use App\Services\DirectorioMamore;
use Illuminate\Support\Facades\Http;

/*
| Ficha de una persona de Mamoré. SisMark cruza todo con el número del reloj
| (`pin_reloj` de Mamoré): si el carnet trae letras o espacios Mamoré no le da
| número y la ficha lo avisa; con complemento muestra el número propio. La foto
| solo se usa si es una URL completa: la ruta suelta daría 404 contra SisMark.
*/
beforeEach(function (): void {
    config(['services.mamore.url' => 'https://mamore.test/api', 'services.mamore.token' => 'token']);

    Http::fake([
        'mamore.test/api/people/ci/10811148%20-%201D*' => Http::response(['data' => [
            // Con letras o espacios Mamoré no le da número de reloj.
            'ci' => '10811148 - 1D', 'full_ci' => '10811148 - 1D', 'full_name' => 'GABRIELA CLAURE MONTERO', 'pin_reloj' => null,
        ]]),
        'mamore.test/api/people/ci/7633685*' => Http::response(['data' => [
            'ci' => '7633685', 'full_ci' => '7633685 BE', 'full_name' => 'IGNACIO MOLINA GUZMAN', 'pin_reloj' => '7633685', 'pin_reloj_origen' => 'ci',
        ]]),
        // Con complemento: marca con un número propio, no con el carnet.
        'mamore.test/api/people/ci/760921002*' => Http::response(['data' => [
            'ci' => '7609210', 'extension' => '1B', 'full_ci' => '7609210-1B', 'full_name' => 'JORGE ABREGO',
            'pin_reloj' => '760921002', 'pin_reloj_origen' => 'generado',
        ]]),
        'mamore.test/api/people/ci/111*' => Http::response(['data' => [
            'ci' => '111', 'full_name' => 'FOTO VIEJA', 'image' => 'people/June2024/RuDQ91wrZUn0F6XvRClH.png',
        ]]),
        'mamore.test/api/people/ci/222*' => Http::response(['data' => [
            'ci' => '222', 'full_name' => 'FOTO EN S3', 'image' => 'https://s3.test/prod/people/June2026/abc.png',
        ]]),
        '*' => Http::response(['data' => []]),
    ]);
});

test('marca la CI cargada con letras o espacios en Mamoré', function (): void {
    $this->actingAs(superAdmin())
        ->get(route('funcionarios.mamore', ['ci' => '10811148 - 1D']))
        ->assertOk()
        ->assertSee('CI mal cargada en Mamoré')
        ->assertSee('En Mamoré la CI está cargada como «10811148 - 1D»', false);
});

test('una CI de solo números no lleva la marca', function (): void {
    $this->actingAs(superAdmin())
        ->get(route('funcionarios.mamore', ['ci' => '7633685']))
        ->assertOk()
        ->assertDontSee('CI mal cargada en Mamoré');
});

test('con complemento muestra su número de reloj y lo usa para sus paneles', function (): void {
    $this->actingAs(superAdmin())
        ->get(route('funcionarios.mamore', ['ci' => '760921002']))
        ->assertOk()
        ->assertSee('7609210-1B')
        ->assertSee('Reloj 760921002')
        ->assertDontSee('CI mal cargada en Mamoré')
        ->assertSee('const ci = "760921002"', false);
});

test('el directorio cruza por el número del reloj y muestra el carnet', function (): void {
    $fila = app(DirectorioMamore::class)->normalizarPersona([
        'ci' => '7609210', 'extension' => '1B', 'full_ci' => '7609210-1B', 'full_name' => 'JORGE ABREGO',
        'pin_reloj' => '760921002', 'pin_reloj_origen' => 'generado',
    ]);

    expect($fila['ci'])->toBe('760921002')
        ->and($fila['carnet'])->toBe('7609210')
        ->and($fila['pinRelojOrigen'])->toBe('generado')
        ->and(DirectorioMamore::carnetParaMostrar($fila))->toBe('7609210-1B')
        ->and($fila['ver'])->toBe(route('funcionarios.mamore', ['ci' => '760921002']));
});

test('sin número de reloj la fila queda sin clave y el combo lo dice', function (): void {
    $directorio = app(DirectorioMamore::class);
    $fila = $directorio->normalizarPersona(['ci' => '10791239 BENI', 'full_name' => 'SIN PIN', 'pin_reloj' => null]);

    expect($fila['ci'])->toBe('')
        ->and($fila['ver'])->toBeNull()
        ->and($directorio->etiqueta($fila))->toContain('sin número de reloj');
});

test('si Mamoré todavía no manda el número del reloj se usa el carnet, como antes', function (): void {
    $fila = app(DirectorioMamore::class)->normalizarPersona(['ci' => '7633685', 'full_name' => 'API VIEJA']);

    expect($fila['ci'])->toBe('7633685');
});

test('una foto guardada como ruta suelta no se pide: va el ícono', function (): void {
    $this->actingAs(superAdmin())
        ->get(route('funcionarios.mamore', ['ci' => '111']))
        ->assertOk()
        ->assertDontSee('people/June2024/RuDQ91wrZUn0F6XvRClH.png', false);
});

test('una foto con URL completa se muestra', function (): void {
    $this->actingAs(superAdmin())
        ->get(route('funcionarios.mamore', ['ci' => '222']))
        ->assertOk()
        ->assertSee('src="https://s3.test/prod/people/June2026/abc.png"', false);
});

test('en los listados la ruta suelta queda sin foto y la URL completa lleva su miniatura', function (): void {
    $directorio = app(DirectorioMamore::class);

    $vieja = $directorio->normalizarPersona(['ci' => '111', 'image' => 'people/June2024/RuDQ91wrZUn0F6XvRClH.png']);
    $nueva = $directorio->normalizarPersona(['ci' => '222', 'image' => 'https://s3.test/prod/people/June2026/abc.png']);

    expect($vieja['image'])->toBeNull()
        ->and($vieja['imageThumb'])->toBeNull()
        ->and($nueva['image'])->toBe('https://s3.test/prod/people/June2026/abc.png')
        ->and($nueva['imageThumb'])->toBe('https://s3.test/prod/people/June2026/abc-cropped.png');
});
