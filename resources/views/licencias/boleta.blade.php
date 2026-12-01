{{-- Boleta de salida oficial de una licencia: la misma que imprime Mamoré en
     «Mi perfil». Hoja carta con dos boletas idénticas —media carta cada una,
     como el formulario en papel— para cortar: una queda en Recursos Humanos y
     la otra con el funcionario como respaldo. Las horas van en 24 h. La hora
     de llegada queda en blanco: se anota a mano al volver. --}}
@php
    // El QR lleva el resumen de la boleta en texto, como el de los memorándums:
    // se lee con cualquier celular, sin conexión, y permite cotejar el papel
    // contra la solicitud.
    $qrSvg = preg_replace('/^<\?xml.*?\?>\s*/s', '', \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(70)->margin(0)->generate(
        'BOLETA DE SALIDA OFICIAL N.º '.$licencia->id
        .' | '.$funcionario.' | CI '.$ci
        .' | '.$fecha->format('d/m/Y').($hasta ? ' al '.$hasta->format('d/m/Y') : '')
        .' | '.$tiempo
    ));
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Boleta de salida oficial · {{ $funcionario }}</title>
    <link rel="shortcut icon" href="{{ asset('image/icon.png') }}" type="image/png">
    <style>
        @page { size: letter portrait; margin: 6mm; }

        * { box-sizing: border-box; }
        body { margin: 0; background: #e9ecef; font-family: "Times New Roman", Times, serif; color: #111; }

        .acciones { display: flex; justify-content: center; gap: 10px; padding: 14px; font-family: Arial, sans-serif; }
        .acciones button { padding: 8px 18px; border: 0; border-radius: 4px; cursor: pointer; font-size: 14px; }
        .acciones .imprimir { background: #2e7d4f; color: #fff; }
        .acciones .cerrar { background: #6c757d; color: #fff; }

        .hoja { width: 20.1cm; height: 12.7cm; overflow: hidden; margin: 0 auto; background: #fff;
            border: 1.6px solid #111; border-radius: 18px; padding: 14px 26px 12px; position: relative; }

        .cabecera { display: flex; align-items: center; gap: 14px; margin-bottom: 10px; }
        .cabecera img { width: 64px; height: auto; }
        .cabecera__textos { flex: 1; text-align: center; }
        .cabecera__gob { font-size: 15px; font-weight: bold; letter-spacing: .3px; }
        .cabecera__titulo { font-size: 20px; font-weight: bold; margin-top: 2px; }
        .solicitud { position: absolute; top: 12px; right: 22px; font-family: Arial, sans-serif; font-size: 9px; color: #555; text-align: center; }
        .solicitud__qr svg { display: block; width: 70px; height: 70px; margin: 0 auto 3px; }

        /* Entre las dos boletas: por dónde cortar. */
        .corte { width: 20.1cm; margin: 0 auto; height: 1.1cm; display: flex; align-items: center; gap: 8px;
            font-family: Arial, sans-serif; font-size: 10px; color: #666; }
        .corte::before, .corte::after { content: ""; flex: 1; border-top: 1.4px dashed #888; }

        .fila { display: flex; align-items: baseline; margin: 4px 0; font-size: 13px; }
        .fila__etiqueta { font-weight: bold; white-space: nowrap; margin-right: 6px; }
        /* Lo que rellena la boleta: letra de imprenta, en negrita y mayúsculas,
           para que se lea claro impreso. */
        .fila__valor { flex: 1; border-bottom: 1.4px dotted #333; padding: 0 6px 1px; min-height: 25px;
            line-height: 25px; font-family: Arial, Helvetica, sans-serif; font-size: 12.5px; font-weight: bold;
            text-transform: uppercase; letter-spacing: .2px; color: #111; }
        .fila--doble .fila__etiqueta + .fila__valor { margin-right: 18px; }

        .lugar { text-align: center; margin: 6px 0 4px; font-size: 13px; }
        .lugar span { font-family: Arial, Helvetica, sans-serif; font-size: 12.5px; font-weight: bold;
            line-height: 25px; color: #111; border-bottom: 1.4px dotted #333; padding: 0 8px; display: inline-block; }

        .firmas { display: grid; grid-template-columns: repeat(3, 1fr); gap: 26px; margin-top: 38px; }
        .firma { text-align: center; font-size: 11px; }
        .firma__linea { border-top: 1.2px dashed #111; padding-top: 3px; font-weight: bold; }
        .firma__detalle { font-size: 10px; color: #333; }

        .nota { margin-top: 10px; font-size: 9.5px; font-style: italic; line-height: 1.3; }

        @media print {
            body { background: #fff; }
            .acciones { display: none; }
            .hoja, .corte { margin: 0; }
        }
    </style>
</head>
<body>
    <div class="acciones">
        <button type="button" class="imprimir" onclick="window.print()">Imprimir boleta</button>
        <button type="button" class="cerrar" onclick="window.close()">Cerrar</button>
    </div>

    {{-- Dos boletas iguales en la misma hoja, separadas por la línea de corte. --}}
    @foreach (range(1, 2) as $copia)
        @unless ($loop->first)
            <div class="corte">✂ cortar aquí</div>
        @endunless
    <div class="hoja">
        <div class="solicitud">
            <div class="solicitud__qr">{!! $qrSvg !!}</div>
            Solicitud N.º {{ $licencia->id }}<br>
            {{-- Cuándo se sacó esta copia: distingue una reimpresión. --}}
            Impreso: {{ now()->format('d/m/Y H:i') }}
        </div>

        <div class="cabecera">
            <img src="{{ asset('image/icon.png') }}" alt="Gobierno Autónomo Departamental del Beni">
            <div class="cabecera__textos">
                <div class="cabecera__gob">GOBIERNO AUTÓNOMO DEPARTAMENTAL DEL BENI</div>
                <div class="cabecera__titulo">BOLETA DE SALIDA OFICIAL</div>
            </div>
            <div style="width: 64px;"></div>
        </div>

        <div class="fila">
            <span class="fila__etiqueta">FUNCIONARIO (A):</span>
            <span class="fila__valor">{{ $funcionario }}</span>
        </div>
        <div class="fila">
            <span class="fila__etiqueta">SECRETARÍA/DIR./UNID.:</span>
            <span class="fila__valor">{{ $dependencia }}</span>
        </div>
        <div class="fila">
            <span class="fila__etiqueta">CARGO:</span>
            <span class="fila__valor">{{ $cargo }}</span>
        </div>
        <div class="fila">
            <span class="fila__etiqueta">MOTIVO:</span>
            <span class="fila__valor">{{ $licencia->motivo }}</span>
        </div>
        <div class="fila">
            <span class="fila__etiqueta">TIEMPO AUTORIZADO:</span>
            <span class="fila__valor">{{ $tiempo }}</span>
        </div>
        <div class="fila fila--doble">
            <span class="fila__etiqueta">HORA DE SALIDA:</span>
            <span class="fila__valor">{{ $salida }}</span>
            <span class="fila__etiqueta">HORA DE LLEGADA:</span>
            <span class="fila__valor"></span>
        </div>

        <div class="lugar">
            Trinidad,
            <span>{{ $fecha->translatedFormat('j \d\e F \d\e Y') }}</span>
            @if ($hasta)
                al <span>{{ $hasta->translatedFormat('j \d\e F \d\e Y') }}</span>
            @endif
        </div>

        <div class="firmas">
            <div class="firma">
                <div class="firma__linea">V° B° INMEDIATO SUPERIOR</div>
                <div class="firma__detalle">Firma y sello</div>
            </div>
            <div class="firma">
                <div class="firma__linea">RR.HH.</div>
                <div class="firma__detalle">Firma y sello</div>
            </div>
            <div class="firma">
                <div class="firma__linea">{{ $funcionario }}</div>
                <div class="firma__detalle">{{ $cargo ?: 'Funcionario (a)' }}</div>
            </div>
        </div>

        <div class="nota">
            Nota.- Esta boleta debe ser presentada y firmada ante su inmediato superior y la dependencia de
            RR.HH., por el tiempo que fuera exclusivamente necesario. El presente permiso no exime del marcado
            biométrico personal.
        </div>
    </div>
    @endforeach
</body>
</html>
