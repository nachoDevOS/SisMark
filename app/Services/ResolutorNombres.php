<?php

namespace App\Services;

use App\Exceptions\MamoreException;
use App\Models\Persona;
use Illuminate\Support\Facades\Cache;

/**
 * Resuelve la ficha de un funcionario a partir de su número de reloj
 * (`pinReloj`, que en las pantallas viaja como «ci»): primero en la API externa
 * de Mamoré, que busca por `pin_reloj`, y, si esa persona no está ahí (o la API
 * no está configurada / falla), en la base local MySQL (`personas`), donde el
 * número del reloj es el `ci`.
 *
 * En la ficha, `ci` es ese número y `carnet` / `ciCompleto` el carnet para
 * mostrar: con complemento no coinciden (760921002 y 7609210-1B).
 *
 * Lo usan los listados que muestran una columna «Funcionario» a partir de un CI
 * suelto (marcaciones, licencias) y los reportes. Solo consulta los CI distintos
 * de la página y cachea la respuesta de Mamoré por un día, para no golpear la
 * API fila por fila.
 *
 * La ficha tiene la misma forma que las filas de {@see DirectorioMamore}:
 * `ci`, `nombre`, `cargo`, `direccion`, `pinSia`, `conContrato`, `image`,
 * `imageThumb`, `origen`.
 *
 * @phpstan-type Ficha array{ci: string, nombre: string, nombreFormal: string, cargo: ?string, direccion: ?string, pinSia: string, conContrato: ?bool, image: ?string, imageThumb: ?string, origen: string}
 */
class ResolutorNombres
{
    public function __construct(private MamoreClient $mamore, private DirectorioMamore $directorio) {}

    /**
     * Nombre de cada CI, con Mamoré primero y la base local como respaldo.
     *
     * @param  iterable<mixed>  $cis
     * @return array<string, ?string> ci => nombre (o null si no está en ninguno)
     */
    public function porCi(iterable $cis): array
    {
        return collect($this->fichasPorCi($cis))
            ->map(fn (?array $ficha): ?string => $ficha['nombre'] ?? null)
            ->all();
    }

    /**
     * Ficha de cada CI (nombre, cargo y dirección), con Mamoré primero y la base
     * local como respaldo.
     *
     * @param  iterable<mixed>  $cis
     * @return array<string, ?array<string, mixed>> ci => ficha (o null si no está en ninguno)
     */
    public function fichasPorCi(iterable $cis): array
    {
        $cis = collect($cis)
            ->map(fn ($ci): string => trim((string) $ci))
            ->filter()
            ->unique()
            ->values();

        if ($cis->isEmpty()) {
            return [];
        }

        $locales = Persona::query()
            ->with('profesion')
            ->whereIn('ci', $cis->all())
            ->get()
            ->keyBy(fn (Persona $persona): string => trim((string) $persona->ci));

        $deMamore = $this->mamore->configurado() ? $this->fichasMamore($cis->all()) : [];
        $fichas = [];

        foreach ($cis as $ci) {
            $ficha = $deMamore[$ci] ?? null;

            if ($ficha === null && $locales->has($ci)) {
                $ficha = $this->fichaLocal($locales->get($ci));
            }

            $fichas[$ci] = $ficha;
        }

        return $fichas;
    }

    /**
     * Ficha de un solo funcionario. `null` si no está ni en Mamoré ni local.
     *
     * @return array<string, mixed>|null
     */
    public function fichaPorCi(string $ci): ?array
    {
        return $this->fichasPorCi([$ci])[trim($ci)] ?? null;
    }

    /**
     * Fichas de Mamoré de varias cédulas, cacheadas por un día. Las que ya están
     * en caché salen de ahí y las que faltan se piden todas juntas, en un solo
     * pool: antes iba una consulta HTTP por fila, una atrás de la otra, y con la
     * caché fría eso era lo que dejaba el listado en «Cargando…».
     *
     * @param  list<string>  $cis
     * @return array<string, ?array<string, mixed>>
     */
    private function fichasMamore(array $cis): array
    {
        $fichas = [];
        $faltantes = [];

        foreach ($cis as $ci) {
            $cacheado = Cache::get($this->claveCache($ci));

            // El '' cacheado es «Mamoré no tiene a esta persona»: se respeta para
            // no repetir la consulta durante el día.
            if ($cacheado !== null) {
                $fichas[$ci] = $cacheado === '' ? null : $cacheado;

                continue;
            }

            $faltantes[] = $ci;
        }

        if ($faltantes === []) {
            return $fichas;
        }

        try {
            $respuestas = $this->mamore->personasPorCi($faltantes);
        } catch (MamoreException) {
            return $fichas;
        }

        foreach ($respuestas as $ci => $respuesta) {
            $ficha = $respuesta['persona'] === null ? null : $this->desdeMamore($respuesta['persona']);
            $fichas[$ci] = $ficha;

            // Un fallo transitorio de la API no se cachea: se reintenta en la
            // próxima carga en vez de dejar la fila sin nombre todo el día.
            if (! $respuesta['error']) {
                Cache::put($this->claveCache($ci), $ficha ?? '', now()->addDay());
            }
        }

        return $fichas;
    }

    /**
     * La clave lleva versión porque lo cacheado es una ficha ya armada, no la
     * respuesta cruda: al agregarle un campo, las entradas viejas siguen vivas
     * con la forma anterior y la pantalla las lee sin el campo nuevo (pasó con
     * `imageThumb`: la foto no salía hasta que vencía la caché). Subir la
     * versión al cambiar la forma deja las viejas huérfanas y las vence solas.
     */
    private function claveCache(string $ci): string
    {
        // v8: Mamoré pasó a buscar por número de reloj (`pin_reloj`) y no por
        // carnet; una ficha de la v7 guardada con «7609210» puede ser la de
        // otra persona con el mismo carnet.
        // v9: se agrega `unidad`, para la boleta de salida.
        return 'mamore.ficha.v9.'.$ci;
    }

    /**
     * Normaliza una persona de Mamoré (con su contrato embebido) a la ficha.
     *
     * @param  array<string, mixed>  $persona
     * @return array<string, mixed>
     */
    private function desdeMamore(array $persona): array
    {
        $fila = $this->directorio->normalizarPersona($persona);

        return [
            'ci' => $fila['ci'],
            'carnet' => $fila['carnet'],
            'nombre' => $fila['nombre'],
            'nombreFormal' => $fila['nombreFormal'] ?: $fila['nombre'],
            'cargo' => $fila['cargo'] ?: null,
            'direccion' => $fila['direccion'] ?: null,
            // La unidad completa: la boleta de salida la pone junto a la sigla
            // de la dirección.
            'unidad' => $fila['unidadNombre'] ?: null,
            'pinSia' => $fila['pinSia'],
            'conContrato' => $fila['conContrato'],
            // Extensión del carnet: solo la tiene Mamoré.
            'extension' => $fila['extension'] ?? null,
            'ciCompleto' => $fila['ciCompleto'] ?? null,
            // Haber y vigencia del contrato: el régimen disciplinario los usa
            // para pasar los días de descuento a bolivianos.
            'sueldo' => $fila['sueldo'] ?? null,
            'bono' => $fila['bono'] ?? null,
            'contratoDesde' => $fila['contratoDesde'] ?? null,
            'contratoHasta' => $fila['contratoHasta'] ?? null,
            // La miniatura es la que se pinta en las tablas; la original queda
            // como respaldo si Mamoré todavía no la generó.
            'image' => $fila['image'] ?? null,
            'imageThumb' => $fila['imageThumb'] ?? null,
            'origen' => 'mamore',
        ];
    }

    /**
     * Ficha de respaldo desde la base local: SIA no conoce los contratos, así
     * que no hay cargo ni dirección administrativa.
     *
     * @return array<string, mixed>
     */
    private function fichaLocal(Persona $persona): array
    {
        return [
            'ci' => trim((string) $persona->ci),
            'carnet' => trim((string) $persona->ci),
            'nombre' => $persona->nombre_completo ?: '—',
            'nombreFormal' => collect([$persona->paterno, $persona->materno, $persona->nombres])
                ->map(fn ($parte): string => trim((string) $parte))
                ->filter()
                ->implode(' ') ?: ($persona->nombre_completo ?: '—'),
            'cargo' => null,
            'direccion' => null,
            'pinSia' => trim((string) $persona->pinSia),
            'conContrato' => null,
            // SIA no guarda la extensión del carnet; `origenId` es lo más
            // parecido que tiene, pero es otro dato y no se lo hace pasar por
            // este.
            'extension' => null,
            'ciCompleto' => null,
            // SIA tampoco conoce los haberes: sin Mamoré no hay con qué pasar
            // los días de descuento a bolivianos, y la pantalla lo dice en vez
            // de inventar un monto.
            'sueldo' => null,
            'bono' => null,
            'contratoDesde' => null,
            'contratoHasta' => null,
            // SIA no guarda fotos: solo las tiene Mamoré.
            'image' => null,
            'imageThumb' => null,
            'origen' => 'sia',
        ];
    }
}
