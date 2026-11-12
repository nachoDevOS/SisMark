<?php

namespace App\Console\Commands;

use App\Models\Actividad;
use App\Services\RegistroActividad;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pasa todo lo de un número de reloj a otro: marcaciones, licencias, horarios y
 * turnos asignados (columna `pinReloj` de las cuatro tablas).
 *
 * Es para quien en Mamoré recibió un número de reloj generado porque su carnet
 * tiene complemento (7609210-1B → 760921002): su historial quedó guardado con
 * el carnet y, desde que Mamoré busca por número de reloj, ese número viejo ya
 * no es de nadie. El orden es: darlo de alta en el reloj con el número nuevo,
 * y correr esto. Si marcó con el número viejo en el medio, se vuelve a correr y
 * pasa lo que faltaba.
 *
 * Mueve **todo** lo del número viejo, borrados incluidos. Si lo de ese número
 * es de más de una persona, no sirve: hay que separarlo a mano.
 *
 * No pisa nada: si el número nuevo ya tiene una marcación a la misma fecha y
 * hora, una licencia del mismo día y horario, o un horario con el mismo inicio,
 * no mueve nada y lista los choques.
 *
 * Sin `--ejecutar` es una prueba en seco: muestra cuánto movería.
 */
#[Signature('sismark:cambiar-numero-reloj
    {viejo : Número con el que está guardado hoy (el carnet, 7609210)}
    {nuevo : Número de reloj nuevo que le dio Mamoré (760921002)}
    {--ejecutar : Mueve los datos. Sin esta opción solo muestra cuánto movería}')]
#[Description('Pasa marcaciones, licencias, horarios y turnos de un número de reloj a otro.')]
class CambiarNumeroReloj extends Command
{
    /**
     * Tabla => columnas que, junto con `pinReloj`, no se pueden repetir (sus
     * índices únicos). Turnos no tiene.
     *
     * @var array<string, list<string>>
     */
    private const TABLAS = [
        'asistencias' => ['fecha', 'hora'],
        'licencias' => ['fecha', 'horario_id'],
        'asignacion_horarios' => ['horario_id', 'desde'],
        'asignacion_turnos' => [],
    ];

    private const NOMBRES = [
        'asistencias' => 'Marcaciones',
        'licencias' => 'Licencias',
        'asignacion_horarios' => 'Horarios asignados',
        'asignacion_turnos' => 'Turnos asignados',
    ];

    public function handle(RegistroActividad $actividad): int
    {
        $viejo = trim((string) $this->argument('viejo'));
        $nuevo = trim((string) $this->argument('nuevo'));

        if (! ctype_digit($viejo) || ! ctype_digit($nuevo)) {
            $this->error('Los dos números tienen que ser solo dígitos.');

            return self::FAILURE;
        }

        if ($viejo === $nuevo) {
            $this->error('El número viejo y el nuevo son el mismo.');

            return self::FAILURE;
        }

        $filas = [];
        $cantidades = [];
        $choques = 0;

        foreach (self::TABLAS as $tabla => $clave) {
            $cantidades[$tabla] = DB::table($tabla)->where('pinReloj', $viejo)->count();
            $yaEnElNuevo = DB::table($tabla)->where('pinReloj', $nuevo)->count();
            $chocan = $clave === [] ? 0 : $this->choques($tabla, $clave, $viejo, $nuevo);
            $choques += $chocan;

            $filas[] = [self::NOMBRES[$tabla], $cantidades[$tabla], $yaEnElNuevo, $chocan];
        }

        $this->info("De {$viejo} a {$nuevo}:");
        $this->table(['Qué', 'Con el número viejo (se mueven)', 'Ya con el número nuevo', 'Chocan'], $filas);

        if (array_sum($cantidades) === 0) {
            $this->warn("No hay nada guardado con {$viejo}: no hay nada que mover.");

            return self::SUCCESS;
        }

        if ($choques > 0) {
            $this->error("Hay {$choques} registros que ya existen con {$nuevo} (misma fecha y hora, mismo día y horario, o mismo inicio). No se movió nada: hay que revisarlos a mano.");

            return self::FAILURE;
        }

        if (! $this->option('ejecutar')) {
            $this->newLine();
            $this->warn("Prueba en seco: no se movió nada. Para moverlo: php artisan sismark:cambiar-numero-reloj {$viejo} {$nuevo} --ejecutar");

            return self::SUCCESS;
        }

        // Todo o nada: con un número a medio mover, el reporte de la persona
        // saldría con la mitad de sus marcaciones.
        DB::transaction(function () use ($viejo, $nuevo): void {
            foreach (array_keys(self::TABLAS) as $tabla) {
                DB::table($tabla)->where('pinReloj', $viejo)->update(['pinReloj' => $nuevo]);
            }
        });

        $actividad->registrarEvento(
            Actividad::EDITAR,
            'Funcionarios',
            "Cambió el número de reloj {$viejo} por {$nuevo}",
            ci: $nuevo,
            datos: ['viejo' => $viejo, 'nuevo' => $nuevo] + $cantidades,
        );

        $this->newLine();
        $this->info('Listo: '.array_sum($cantidades)." registros pasaron de {$viejo} a {$nuevo}.");

        return self::SUCCESS;
    }

    /**
     * Cuántas filas del número viejo ya tienen su gemela en el nuevo.
     *
     * @param  list<string>  $clave
     */
    private function choques(string $tabla, array $clave, string $viejo, string $nuevo): int
    {
        return DB::table("{$tabla} as v")
            ->join("{$tabla} as n", function ($join) use ($clave, $nuevo): void {
                $join->where('n.pinReloj', '=', $nuevo);

                foreach ($clave as $columna) {
                    $join->on("n.{$columna}", '=', "v.{$columna}");
                }
            })
            ->where('v.pinReloj', $viejo)
            ->count();
    }
}
