<?php

namespace App\Models;

use App\Services\AsignadorTurnos;
use App\Traits\ManejaHorasDelDia;
use App\Traits\RegistersUserEvents;
use Carbon\CarbonInterface;
use Database\Factories\AsignacionHorarioFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Asignación de horario en la base local (MySQL), migrada desde «AsignacionTurnos»
 * del SIA: el horario asignado a un funcionario en un rango de fechas.
 *
 * Conexión por defecto, con id propio, timestamps y eliminación lógica. El
 * número del reloj vive en `pinReloj` (en el SIA era IdPersona). El horario va por la FK
 * `horario_id` → `horarios.id`. `idHorario` (código del SIA) ya no se escribe:
 * solo lo tienen las filas migradas, como dato histórico.
 *
 * Ya no se asignan horarios sueltos: lo nuevo es el detalle de un turno
 * asignado (`asignacion_turno_id`) y lo crea {@see AsignadorTurnos}. Lo del SIA
 * queda con esa columna en null, como historia.
 */
class AsignacionHorario extends Model
{
    /** @use HasFactory<AsignacionHorarioFactory> */
    use HasFactory, ManejaHorasDelDia, RegistersUserEvents, SoftDeletes;

    protected $table = 'asignacion_horarios';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'pinReloj',
        'idHorario',
        'horario_id',
        'asignacion_turno_id',
        'desde',
        'hasta',
        'contrato_id',
        'observacion',
        'estado',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contrato_id' => 'integer',
            'asignacion_turno_id' => 'integer',
        ];
    }

    /**
     * Inicio de la vigencia: columna `date`, sin hora ({@see ManejaHorasDelDia}).
     */
    protected function desde(): Attribute
    {
        return self::soloFecha();
    }

    /**
     * Fin de la vigencia: columna `date`, sin hora.
     */
    protected function hasta(): Attribute
    {
        return self::soloFecha();
    }

    /**
     * El turno asignado del que esta fila es detalle; null en lo heredado del SIA.
     */
    public function asignacionTurno(): BelongsTo
    {
        return $this->belongsTo(AsignacionTurno::class, 'asignacion_turno_id')->withTrashed();
    }

    /**
     * Si la fila es detalle de un turno: se concluye y se elimina desde el turno.
     */
    public function getEsDeTurnoAttribute(): bool
    {
        return $this->asignacion_turno_id !== null;
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'pinReloj', 'ci');
    }

    /**
     * El horario asignado. Se relaciona por `horario_id` (la FK real): `idHorario` es
     * solo el código histórico que traía el SIA y no sirve para vincular.
     */
    public function horario(): BelongsTo
    {
        return $this->belongsTo(Horario::class, 'horario_id');
    }

    /**
     * Asignaciones que cubren la fecha dada (`desde` ≤ fecha ≤ `hasta`).
     *
     * Sin `whereDate()`: envolver la columna en `DATE()` anula el índice
     * `(hasta, desde)` y obliga a recorrer la tabla —medido, 109 ms contra 14—.
     * Las dos columnas son `date`, así que se comparan contra la fecha sola.
     */
    public function scopeVigenteEn(Builder $query, CarbonInterface $fecha): Builder
    {
        $dia = $fecha->copy()->startOfDay();

        return $query
            ->where('desde', '<=', $dia->toDateString())
            ->where('hasta', '>=', $dia->toDateString());
    }

    /**
     * Cédulas con horario vigente en la fecha: lo heredado del SIA y lo que
     * generan los turnos asignados, que también deja sus días en esta tabla.
     * Es la lista que se le manda a Mamoré para separar «con» y «sin» turnos.
     *
     * @return list<string>
     */
    public static function cedulasConHorarioVigente(CarbonInterface $fecha): array
    {
        return static::query()
            ->vigenteEn($fecha)
            ->distinct()
            ->pluck('pinReloj')
            ->map(fn (string $ci): string => trim($ci))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Hasta cuándo tuvo horario cada cédula, para quien hoy no tiene ninguno.
     * La que nunca tuvo no aparece en el resultado.
     *
     * @param  list<string>  $cis
     * @return array<string, Carbon>
     */
    public static function ultimoHastaPorCi(array $cis): array
    {
        if ($cis === []) {
            return [];
        }

        return static::query()
            ->whereIn('pinReloj', $cis)
            ->groupBy('pinReloj')
            ->selectRaw('pinReloj, max(hasta) as ultimo')
            ->pluck('ultimo', 'pinReloj')
            ->mapWithKeys(fn (string $ultimo, string $ci): array => [trim($ci) => Carbon::parse($ultimo)])
            ->all();
    }

    /**
     * Las asignaciones que nacieron de un contrato de Mamoré.
     *
     * Son varias y no una: un horario semanal es un horario por cada día que se
     * trabaja, así que el contrato de lunes a viernes deja cinco filas con el
     * mismo `contrato_id`. Se mueven todas juntas cuando la vigencia del
     * contrato cambia.
     */
    public function scopeDelContrato(Builder $query, int $contratoId): Builder
    {
        return $query->where('contrato_id', $contratoId);
    }

    /**
     * Los períodos de vigencia distintos que tiene asignado un funcionario, en
     * el mismo orden que `delFuncionario`.
     *
     * El SIA reasigna el horario día por día: un mismo período trae una fila por
     * cada día de la semana que se trabaja, con las mismas fechas y el mismo
     * horario repetidos cinco veces. Paginar esas filas parte la tanda al
     * medio y multiplica por cinco las páginas; paginar los períodos deja cada
     * tanda entera en una sola página y el listado se lee por vigencia, que es
     * como Recursos Humanos lo consulta.
     *
     * Va con `groupBy` y no con `distinct` porque el orden usa una expresión
     * `CASE`: con `DISTINCT`, MySQL exige que toda expresión del `ORDER BY`
     * esté también en el `SELECT`, y agrupando alcanza con que la columna sea
     * una de las agrupadas.
     */
    public function scopePeriodosDelFuncionario(Builder $query, string $ci, bool $incluirVencidas = false): Builder
    {
        $hoy = today()->toDateString();

        return $query
            ->select('asignacion_horarios.desde', 'asignacion_horarios.hasta')
            ->join('horarios', 'horarios.id', '=', 'asignacion_horarios.horario_id')
            ->whereNull('horarios.deleted_at')
            ->where('asignacion_horarios.pinReloj', $ci)
            ->unless($incluirVencidas, fn (Builder $sub) => $sub->where('asignacion_horarios.hasta', '>=', $hoy))
            ->groupBy('asignacion_horarios.desde', 'asignacion_horarios.hasta')
            ->orderByRaw('CASE WHEN asignacion_horarios.hasta >= ? THEN 0 ELSE 1 END', [$hoy])
            ->orderByDesc('asignacion_horarios.desde')
            ->orderByDesc('asignacion_horarios.hasta');
    }

    /**
     * Horarios asignados a un funcionario: los que siguen en pie primero y,
     * dentro de cada grupo, por vigencia de la más reciente a la más vieja.
     * El día de la semana y la hora de entrada solo desempatan, porque un
     * mismo período suele traer una asignación por cada día que se trabaja y
     * es esa tanda —no el día suelto— la que el usuario lee junta. Con
     * `$incluirVencidas` se suman al final las que ya terminaron.
     *
     * El orden se resuelve en SQL con un join a `horarios` a propósito: ordenar
     * en memoria con `sortBy([...])` no sirve, porque ahí un closure se toma
     * como comparador de dos argumentos, no como extractor del valor a ordenar.
     */
    public function scopeDelFuncionario(Builder $query, string $ci, bool $incluirVencidas = false): Builder
    {
        $hoy = today()->toDateString();

        return $query
            ->select('asignacion_horarios.*')
            ->with('horario')
            ->join('horarios', 'horarios.id', '=', 'asignacion_horarios.horario_id')
            // El join saltea el borrado lógico de horarios: hay que excluirlos a mano.
            ->whereNull('horarios.deleted_at')
            ->where('asignacion_horarios.pinReloj', $ci)
            ->unless($incluirVencidas, fn (Builder $sub) => $sub->where('asignacion_horarios.hasta', '>=', $hoy))
            ->orderByRaw('CASE WHEN asignacion_horarios.hasta >= ? THEN 0 ELSE 1 END', [$hoy])
            ->orderByDesc('asignacion_horarios.desde')
            ->orderByDesc('asignacion_horarios.hasta')
            ->orderBy('horarios.dia')
            ->orderBy('horarios.hEntrada');
    }

    /**
     * Situación de la asignación respecto de hoy: `vigente`, `vencida` (ya
     * terminó) o `futura` (todavía no empieza).
     */
    /**
     * Clave del período de vigencia, para juntar en un bloque las asignaciones
     * que comparten fechas. Sirve igual sobre las filas de
     * `periodosDelFuncionario`, que traen solo esas dos columnas.
     */
    public function getClavePeriodoAttribute(): string
    {
        return ($this->desde?->format('Y-m-d') ?? '').'|'.($this->hasta?->format('Y-m-d') ?? '');
    }

    public function getSituacionAttribute(): string
    {
        if ($this->hasta?->isBefore(today())) {
            return 'vencida';
        }

        return $this->desde?->isAfter(today()) ? 'futura' : 'vigente';
    }
}
