@extends('layouts.app')

@section('titulo', 'Funcionario ' . ($persona['ci'] ?? ''))

@php
    // La API entrega el contrato firmado dentro de la persona: null si no tiene.
    $contrato = is_array($persona['contrato'] ?? null) ? $persona['contrato'] : null;
    $enFunciones = (bool) ($persona['has_contract'] ?? ($contrato !== null));
    // El número con el que marca en el reloj: con él se buscan sus marcaciones,
    // horarios y licencias. Con complemento no es el carnet (760921002).
    $ci = \App\Services\DirectorioMamore::pinReloj($persona);
    $carnet = trim((string) ($persona['ci'] ?? ''));
    // Mamoré deja el número del reloj vacío si el carnet trae letras o
    // espacios (el departamento o el complemento pegado, «10811148 - 1D»): la
    // ficha no encuentra sus marcaciones ni horarios y no se le puede asignar
    // turno hasta que se corrija.
    $ciMalCargada = $ci === '' && $carnet !== '';

    // Una fecha del contrato como se escribe acá. En Mamoré `start` y `finish`
    // son columnas `date` sin cast, así que llegan como «2024-01-15».
    //
    // Si el valor viniera con otra forma se muestra crudo en vez de ocultarlo:
    // es una fecha de vigencia, y que se vea rara invita a corregirla en el
    // origen, mientras que un «—» la haría pasar por inexistente.
    $fechaContrato = static function (mixed $valor): ?string {
        if (blank($valor)) {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse((string) $valor)->format('d/m/Y');
        } catch (\Throwable) {
            return (string) $valor;
        }
    };
@endphp

@section('contenido')
    <div class="cabecera">
        <h1>
            {{ $persona['full_name'] ?? 'Funcionario' }} · CI {{ $persona['full_ci'] ?? ($persona['ci'] ?? '—') }}
            <span class="pill {{ $enFunciones ? 'pill--ok' : 'pill--no' }}">
                {{ $enFunciones ? 'Con contrato' : 'Sin contrato' }}
            </span>
            {{-- De dónde salen estos datos. Antes era una franja de aviso
                 debajo del título que ocupaba un renglón entero de la pantalla
                 para algo que no cambia nunca; acá dice lo mismo al lado del
                 estado, que es donde se mira. El «solo lectura» queda en el
                 `title`: la ficha no tiene un solo botón que escriba, así que
                 no hace falta gritarlo. --}}
            <span class="pill pill--neutro" title="Datos de solo lectura desde el sistema Mamoré">Mamoré</span>
            @if ($ciMalCargada)
                <span class="pill pill--advertencia"
                      title="En Mamoré la CI está cargada como «{{ $carnet }}»: debe ser solo el número, con el complemento en su campo y el departamento en «Expedido». Mientras no se corrija en Mamoré no tiene número de reloj, así que acá no se encuentran sus marcaciones, licencias ni horarios, y no se le puede asignar turno.">
                    CI mal cargada en Mamoré
                </span>
            @elseif ($ci !== $carnet)
                <span class="pill pill--neutro" title="Tiene complemento, así que en el reloj marca con un número propio y no con su carnet.">Reloj {{ $ci }}</span>
            @endif
        </h1>
        <div class="acciones">
            <a href="{{ route('funcionarios.index', ['fuente' => 'mamore']) }}" class="btn btn--gris"><x-heroicon-o-arrow-left />Volver</a>
        </div>
    </div>

    {{-- Datos personales y contacto van en **una sola tarjeta**: son la misma
         cosa —quién es la persona— y separarlos en dos dejaba a la de contacto,
         que tiene cinco campos contra siete, flotando al lado de un hueco.

         Juntos y a lo ancho, cada bloque usa toda la fila y la tarjeta deja de
         tener aire muerto. --}}
    <div class="tarjeta">
        <h2>Datos personales</h2>

        <div class="ficha-persona">
            {{-- Acá va la foto original (no la miniatura): es una sola imagen en la página.
                 Si no carga, queda el ícono. --}}
            <div class="ficha-foto">
                @if (!empty($persona['image']))
                    <img src="{{ $persona['image'] }}" alt="Foto de {{ $persona['full_name'] ?? 'la persona' }}"
                         onerror="this.nextElementSibling.style.display = ''; this.remove();">
                    <x-heroicon-o-user style="display: none" />
                @else
                    <x-heroicon-o-user />
                @endif
            </div>

            <dl class="datos grid-3 ficha-persona__datos">
                <div><dt>Nombre completo</dt><dd>{{ $persona['full_name'] ?? '—' }}</dd></div>
                {{-- La extensión no va como campo aparte: Mamoré ya la manda
                     concatenada acá dentro, en `full_ci` («7633685 BE»), y
                     repetirla sola gastaba una fila entera para decir lo mismo
                     dos veces. --}}
                <div><dt>Cédula</dt><dd>{{ $persona['full_ci'] ?? ($persona['ci'] ?? '—') }}</dd></div>
                <div><dt>Género</dt><dd>{{ $persona['gender'] ?? '—' }}</dd></div>
                <div><dt>Fecha de nacimiento</dt><dd>{{ $persona['birthday'] ?? '—' }}</dd></div>
                <div><dt>Profesión</dt><dd>{{ $persona['profession'] ?? '—' }}</dd></div>
            </dl>
        </div>

        <div class="ficha-bloque">
            <h3>Contacto</h3>
            <dl class="datos grid-3">
                <div><dt>Teléfono</dt><dd>{{ $persona['phone'] ?? '—' }}</dd></div>
                <div><dt>E-mail</dt><dd>{{ $persona['email'] ?? '—' }}</dd></div>
                <div><dt>Dirección</dt><dd>{{ $persona['address'] ?? '—' }}</dd></div>
                <div><dt>Ciudad</dt><dd>{{ $persona['city'] ?? '—' }}</dd></div>
                <div><dt>Departamento</dt><dd>{{ $persona['state'] ?? '—' }}</dd></div>
            </dl>
        </div>
    </div>

    {{-- El contrato va debajo de los datos personales: primero de quién se
         trata, después su situación laboral. --}}
    @if ($contrato)
        <div class="tarjeta">
            <h2>Contrato vigente</h2>
            <dl class="datos grid-2">
                <div><dt>Cargo</dt><dd>{{ ($contrato['cargo_completo'] ?? null) ?: (($contrato['cargo'] ?? null) ?: '—') }}</dd></div>
                <div><dt>Denominación</dt><dd>{{ ($contrato['denominacion'] ?? null) ?: '—' }}</dd></div>
                <div>
                    <dt>Dirección administrativa</dt>
                    <dd>
                        {{ $contrato['direccion_administrativa']['nombre'] ?? '—' }}
                        @if (!empty($contrato['direccion_administrativa']['sigla']))
                            <span class="persona-meta">({{ $contrato['direccion_administrativa']['sigla'] }})</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>Unidad administrativa</dt>
                    <dd>
                        {{ $contrato['unidad_administrativa']['nombre'] ?? '—' }}
                        @if (!empty($contrato['unidad_administrativa']['sigla']))
                            <span class="persona-meta">({{ $contrato['unidad_administrativa']['sigla'] }})</span>
                        @endif
                    </dd>
                </div>
                {{-- Vigencia del contrato: desde cuándo rige y hasta cuándo.

                     Es lo que decide si esta persona sigue siendo funcionario
                     hoy, y también qué días de asistencia se le controlan: un
                     día que ningún contrato cubre no se procesa, aunque tenga
                     horario asignado y haya marcado. Ver
                     {@see App\Services\ContratosFuncionario}. --}}
                <div><dt>Vigencia desde</dt><dd>{{ $fechaContrato($contrato['start'] ?? null) ?? '—' }}</dd></div>
                <div>
                    <dt>Vigencia hasta</dt>
                    <dd>
                        {{-- Sin fecha de término no es un dato que falte: es un
                             contrato abierto, y así lo trata el resto del
                             sistema. Decirlo con todas las letras evita que un
                             «—» lo haga parecer un dato sin cargar. --}}
                        {{ $fechaContrato($contrato['finish'] ?? null) ?? 'Sin fecha de término' }}
                    </dd>
                </div>
            </dl>
        </div>
    @else
        <div class="aviso aviso--advertencia">
            Esta persona no tiene un contrato firmado en Mamoré, así que no figura como funcionario en funciones.
        </div>
    @endif

    @include('funcionarios.paneles', [
        'ci' => $ci,
        'reporteUrl' => $personaLocal ? route('funcionarios.reporte', ['persona' => $personaLocal]) : null,
        'hayPersonaLocal' => (bool) $personaLocal,
        'origen' => 'mamore',
    ])
@endsection
