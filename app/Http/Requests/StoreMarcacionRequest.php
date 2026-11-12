<?php

namespace App\Http\Requests;

use App\Exceptions\MamoreException;
use App\Models\Asistencia;
use App\Services\DirectorioMamore;
use App\Services\MamoreClient;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de una marcación manual (tipo M) creada desde la pantalla de
 * Marcaciones. El campo `ci` lleva el número de reloj (`pin_reloj`) que Mamoré
 * le dio al funcionario, no su carnet.
 *
 * La observación es obligatoria: una marcación manual es la única que no viene
 * del reloj, así que tiene que quedar escrito por qué se cargó a mano —papeleta,
 * olvido del funcionario, equipo caído—. Sin eso, en el informe procesado
 * aparece indistinguible de una marcación real y no hay a quién preguntarle.
 */
class StoreMarcacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Asistencia::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ci' => ['bail', 'required', 'string', 'regex:/^\d+$/', $this->esPinRelojDeMamore(...)],
            'fecha' => ['required', 'date'],
            'hora' => ['required', 'date_format:H:i,H:i:s'],
            'observacion' => ['required', 'string', 'min:15', 'max:500'],
        ];
    }

    /**
     * El número tiene que ser el `pin_reloj` de una persona de Mamoré.
     *
     * No se acepta la base local: `personas` es la del SIA y ahí está el
     * carnet, que con complemento no es el número del reloj (7609210 en vez de
     * 760921002). Si Mamoré no responde, no se guarda: no hay con qué
     * verificarlo.
     */
    private function esPinRelojDeMamore(string $atributo, mixed $valor, Closure $fallar): void
    {
        $pin = trim((string) $valor);

        try {
            $persona = app(MamoreClient::class)->personByCi($pin);
        } catch (MamoreException $e) {
            $fallar('No se pudo verificar el número de reloj en Mamoré: '.$e->getMessage());

            return;
        }

        if ($persona === null || DirectorioMamore::pinReloj($persona) !== $pin) {
            $fallar('No existe en Mamoré un funcionario con ese número de reloj.');
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ci.regex' => 'El número de reloj lleva solo dígitos.',
            'observacion.required' => 'Indique el motivo de la marcación manual.',
            'observacion.min' => 'El motivo debe tener al menos :min caracteres.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'observacion' => 'observación',
        ];
    }
}
