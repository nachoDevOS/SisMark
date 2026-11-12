@props([
    'ci' => null,
    'origen' => '',
    'etiqueta' => 'Nueva marcación',
])

@php
    // Con `ci` el funcionario ya viene dado (se abre desde su ficha) y el campo
    // no se muestra. Los ids se sufijan para que dos modales en la misma
    // pantalla no compartan el `for` de sus etiquetas.
    $ciFijo = trim((string) $ci);
    $sufijo = $ciFijo === '' ? 'global' : 'ci'.preg_replace('/\W/', '', $ciFijo);
    // Si la validación rebotó, el modal se reabre con los datos cargados. El
    // marcador `_form` distingue cuál de los formularios de la pantalla fue,
    // porque comparten nombres de campo (`ci`, `fecha`…).
    $abierto = old('_form') === 'marcacion' ? 'true' : 'false';
@endphp

{{-- Alta manual de una marcación (tipo M) sobre la base local. Vive en un
     componente porque se usa en dos lados: la pantalla de Marcaciones y la
     solapa de marcaciones de la ficha del funcionario. --}}
@can('create', \App\Models\Asistencia::class)
    <div x-data="{
             abierto: {{ $abierto }},
             {{-- A quién corresponde el número escrito: se muestra antes de
                  guardar para que un dígito mal no cargue la marcación a otro. --}}
             funcionario: null,
             sinFoto: false,
             buscando: false,
             aviso: '',
             pedido: '',
             async verificar(pin) {
                 pin = pin.trim();
                 this.funcionario = null;
                 this.sinFoto = false;
                 this.buscando = false;
                 this.aviso = '';
                 this.pedido = pin;
                 if (! /^\d+$/.test(pin)) { return; }
                 this.buscando = true;
                 try {
                     const resp = await fetch(@js(route('marcaciones.funcionario')) + '?pin=' + encodeURIComponent(pin), {
                         headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                     });
                     const datos = await resp.json();
                     {{-- Si mientras tanto se siguió escribiendo, esta respuesta ya no vale. --}}
                     if (this.pedido !== pin) { return; }
                     this.buscando = false;
                     if (resp.ok) {
                         this.funcionario = datos;
                     } else {
                         this.aviso = datos.error ?? 'No se pudo verificar el número de reloj.';
                     }
                 } catch (e) {
                     if (this.pedido === pin) {
                         this.buscando = false;
                         this.aviso = 'No se pudo verificar el número de reloj.';
                     }
                 }
             },
         }" {{ $attributes }}>
        <button type="button" class="btn" x-on:click="abierto = true">
            <x-heroicon-o-plus />{{ $etiqueta }}
        </button>

        <div class="modal-fondo" x-show="abierto" x-cloak
             x-on:click.self="abierto = false" x-on:keydown.escape.window="abierto = false">
            <div class="modal-caja">
                <h2>Nueva marcación manual</h2>
                <form method="POST" action="{{ route('marcaciones.store') }}">
                    @csrf
                    <input type="hidden" name="_form" value="marcacion">
                    <input type="hidden" name="origen" value="{{ $origen }}">

                    @if ($ciFijo !== '')
                        <input type="hidden" name="ci" value="{{ $ciFijo }}">
                        <dl class="datos" style="margin-top: 0;">
                            <dt>Funcionario</dt>
                            <dd>Reloj {{ $ciFijo }}</dd>
                        </dl>
                        @error('ci') <div class="error">{{ $message }}</div> @enderror
                    @else
                        <div class="campo">
                            <label for="ci-{{ $sufijo }}">Número de reloj (PIN) <span class="req">*</span></label>
                            <input type="text" id="ci-{{ $sufijo }}" name="ci" value="{{ old('ci') }}" required inputmode="numeric"
                                   x-init="if ($el.value !== '') { verificar($el.value); }"
                                   x-on:input.debounce.500ms="verificar($event.target.value)">
                            <div class="pin-resultado pin-resultado--buscando" x-show="buscando" x-cloak>
                                <x-heroicon-o-arrow-path class="pin-resultado__girando" />
                                <span>Buscando en Mamoré…</span>
                            </div>
                            <div class="pin-resultado pin-resultado--ok" x-show="funcionario !== null" x-cloak>
                                <span class="persona-foto">
                                    <template x-if="funcionario?.foto && ! sinFoto">
                                        <img x-bind:src="funcionario.foto" alt="" x-on:error="sinFoto = true">
                                    </template>
                                    <x-heroicon-o-user x-show="! funcionario?.foto || sinFoto" />
                                </span>
                                <div class="pin-resultado__texto">
                                    <div class="persona-nombre" x-text="funcionario?.nombre"></div>
                                    <div class="persona-meta">
                                        CI <span x-text="funcionario?.carnet"></span>
                                        · Reloj <strong x-text="funcionario?.pin"></strong>
                                    </div>
                                    <div class="persona-meta" x-show="funcionario?.cargo" x-text="funcionario?.cargo"></div>
                                </div>
                                <x-heroicon-s-check-circle class="pin-resultado__marca" />
                            </div>
                            <div class="pin-resultado pin-resultado--error" x-show="aviso !== ''" x-cloak>
                                <x-heroicon-o-exclamation-triangle />
                                <span x-text="aviso"></span>
                            </div>
                            <div class="ayuda">El que le da Mamoré. Con complemento no es el carnet: 7609210-1B marca con 760921002.</div>
                            @error('ci') <div class="error">{{ $message }}</div> @enderror
                        </div>
                    @endif

                    <div class="grid-2">
                        <div class="campo">
                            <label for="fecha-{{ $sufijo }}">Fecha <span class="req">*</span></label>
                            <input type="date" id="fecha-{{ $sufijo }}" name="fecha"
                                   value="{{ old('fecha', now()->toDateString()) }}" required>
                            @error('fecha') <div class="error">{{ $message }}</div> @enderror
                        </div>
                        <div class="campo">
                            <label for="hora-{{ $sufijo }}">Hora <span class="req">*</span></label>
                            <input type="time" id="hora-{{ $sufijo }}" name="hora" step="1"
                                   value="{{ old('hora') }}" required>
                            @error('hora') <div class="error">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    {{-- Obligatoria: es la única marcación que no viene del reloj, así que
                         el motivo tiene que quedar escrito junto a la fila. --}}
                    <div class="campo">
                        <label for="observacion-{{ $sufijo }}">Motivo <span class="req">*</span></label>
                        <textarea id="observacion-{{ $sufijo }}" name="observacion" rows="2" required
                                  minlength="15" maxlength="500" placeholder="Por qué se carga a mano: papeleta, equipo caído, olvido del funcionario…"
                        >{{ old('observacion') }}</textarea>
                        <div class="ayuda">Mínimo 15 caracteres.</div>
                        @error('observacion') <div class="error">{{ $message }}</div> @enderror
                    </div>

                    <p class="ayuda">Se registra como tipo <strong>M</strong> (manual).</p>

                    <div class="modal-acciones">
                        <button type="button" class="btn btn--gris" x-on:click="abierto = false">
                            <x-heroicon-o-x-mark />Cancelar
                        </button>
                        <button type="submit" class="btn"><x-heroicon-o-check />Registrar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endcan
