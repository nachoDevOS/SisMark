<?php

use App\Http\Controllers\ActividadController;
use App\Http\Controllers\AsignacionHorarioController;
use App\Http\Controllers\AsignacionTurnoController;
use App\Http\Controllers\Auth\CambioPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiaExcepcionalController;
use App\Http\Controllers\EquipoController;
use App\Http\Controllers\LicenciaController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\MarcacionController;
use App\Http\Controllers\PersonaController;
use App\Http\Controllers\ReporteFuncionarioController;
use App\Http\Controllers\ReporteMarcacionController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SistemaExternoController;
use App\Http\Controllers\TurnoController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\ExigirCambioPassword;
use App\Http\Middleware\ExpulsarUsuarioInhabilitado;
use App\Models\Configuracion;
use Illuminate\Support\Facades\Route;

// Login propio del sitio (guard 'web' estándar).
Route::middleware('guest')->group(function (): void {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
});

// CRUD clásico (MVC) protegido con la sesión del sitio. Un usuario
// inhabilitado queda afuera, y quien tiene una contraseña puesta por otro
// queda atado a la pantalla de cambio.
Route::middleware(['auth', ExpulsarUsuarioInhabilitado::class, ExigirCambioPassword::class])->group(function (): void {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('cambiar-password', [CambioPasswordController::class, 'edit'])->name('password.cambiar');
    Route::put('cambiar-password', [CambioPasswordController::class, 'update'])->name('password.cambiar.update');

    // Escritorio: avisos, los números del día y accesos rápidos.
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Ayuda: video, portada y vista previa de cada tutorial (ver ManualUsuario).
    Route::get('manual/{tutorial}.{extension}', [ManualController::class, 'archivo'])
        ->where(['tutorial' => '[a-z0-9-]+', 'extension' => 'mp4|jpg|previa\.mp4'])
        ->name('manual.archivo');

    // Bitácora de acciones sobre las marcaciones. Va antes del resource para que
    // el binding {equipo} del show no capture la palabra «auditoria».
    Route::get('equipos/auditoria', [EquipoController::class, 'auditoria'])->name('equipos.auditoria');
    // Sube un CSV de marcaciones a nombre de un equipo, con motivo y bitácora.
    Route::post('equipos/importar-marcaciones', [EquipoController::class, 'importarMarcaciones'])->name('equipos.marcaciones.importar');
    // CRUD completo (base local).
    Route::resource('equipos', EquipoController::class);
    // Habla en vivo con el microservicio Python (probar conexión, exportar y
    // sincronizar marcaciones del equipo).
    // Sincronización automática (días y horas): pantalla aparte de la edición,
    // con el mismo permiso `Update:Equipo`.
    Route::get('equipos/{equipo}/sincronizacion', [EquipoController::class, 'editarSincronizacion'])->name('equipos.sincronizacion.edit');
    Route::put('equipos/{equipo}/sincronizacion', [EquipoController::class, 'actualizarSincronizacion'])->name('equipos.sincronizacion.update');
    Route::post('equipos/{equipo}/probar-conexion', [EquipoController::class, 'probarConexion'])->name('equipos.probar-conexion');
    Route::get('equipos/{equipo}/marcaciones/exportar', [EquipoController::class, 'exportarMarcaciones'])->name('equipos.marcaciones.exportar');
    Route::post('equipos/{equipo}/marcaciones/sincronizar', [EquipoController::class, 'sincronizarMarcaciones'])->name('equipos.marcaciones.sincronizar');
    // Vacía el buffer de marcaciones del reloj (irreversible, todo o nada).
    Route::post('equipos/{equipo}/marcaciones/limpiar', [EquipoController::class, 'limpiarMarcaciones'])->name('equipos.marcaciones.limpiar');
    Route::post('usuarios/{usuario}/inhabilitar', [UserController::class, 'inhabilitar'])->name('usuarios.inhabilitar');
    Route::post('usuarios/{usuario}/habilitar', [UserController::class, 'habilitar'])->name('usuarios.habilitar');
    Route::get('usuarios/{usuario}/historial', [UserController::class, 'historial'])
        ->name('usuarios.historial')
        ->withTrashed();
    Route::resource('usuarios', UserController::class)
        ->parameters(['usuarios' => 'usuario'])
        ->except('show');
    // Actividad de usuarios: quién entró, qué miró, qué buscó. Solo se consulta
    // (docs/ACTIVIDAD-DE-USUARIOS.md). No es la Bitácora de biométricos.
    Route::get('actividades', [ActividadController::class, 'index'])->name('actividades.index');    // Parámetros del sistema, una sección por grupo (ver Configuracion::GRUPOS).
    // Cada sección se guarda aparte.
    Route::get('configuracion', [ConfiguracionController::class, 'edit'])->name('configuracion.edit');
    // Plazo para registrar licencias: tabla propia, vigencia por día.
    Route::put('configuracion/plazo-licencias', [ConfiguracionController::class, 'guardarPlazoLicencias'])
        ->name('configuracion.plazo-licencias.update');
    Route::put('configuracion/{grupo}', [ConfiguracionController::class, 'update'])
        ->whereIn('grupo', array_keys(Configuracion::GRUPOS))
        ->name('configuracion.update');
    // Roles y su matriz de permisos.
    Route::resource('roles', RoleController::class)->except('show');

    /*
    | Tokens de API: los sistemas que consumen la API v1 de asistencia.
    |
    | Emitir acá es dar acceso a la asistencia de los ~4.600 funcionarios con
    | una credencial que no caduca, así que la emisión y la revocación tienen su
    | propio permiso (`Token:SistemaExterno`), aparte del de editar la ficha.
    |
    | El limitador de la emisión es por usuario y no por IP: varias personas de
    | Recursos Humanos comparten la salida a internet de la Gobernación, y por IP
    | el tope de una les cortaría a todas.
    */
    Route::get('tokens-api/ajax/list', [SistemaExternoController::class, 'list'])->name('tokens-api.list');
    Route::post('tokens-api/{sistema}/toggle', [SistemaExternoController::class, 'toggleActivo'])->name('tokens-api.toggle');
    Route::post('tokens-api/{sistema}/tokens', [SistemaExternoController::class, 'emitirToken'])
        ->middleware('throttle:5,60')
        ->name('tokens-api.tokens.emitir');
    Route::delete('tokens-api/{sistema}/tokens/{token}', [SistemaExternoController::class, 'revocarToken'])
        ->whereNumber('token')
        ->name('tokens-api.tokens.revocar');
    Route::resource('tokens-api', SistemaExternoController::class)
        ->parameters(['tokens-api' => 'sistema']);

    // Funcionarios (solo lectura). Listado con dos fuentes (Mamoré/SIA) y ficha.
    // La ficha por cédula de Mamoré va antes del resource para que no la capture
    // el binding {persona} del show local.
    Route::get('funcionarios/mamore/{ci}', [PersonaController::class, 'mamoreShow'])->name('funcionarios.mamore');
    // Tabla del listado por AJAX (browse/list, con su paginación).
    Route::get('funcionarios/ajax/list', [PersonaController::class, 'list'])->name('funcionarios.list');
    // Tablas de las solapas de la ficha (local y Mamoré) por AJAX, todas por CI.
    Route::get('funcionarios/ajax/marcaciones', [PersonaController::class, 'marcacionesList'])->name('funcionarios.marcaciones.list');
    Route::get('funcionarios/ajax/licencias', [PersonaController::class, 'licenciasList'])->name('funcionarios.licencias.list');
    Route::get('funcionarios/ajax/horarios', [PersonaController::class, 'horariosList'])->name('funcionarios.horarios.list');
    // Régimen disciplinario del RIP: qué acumuló el funcionario en un mes y qué
    // sanción le correspondería. Va por mes y no por rango porque las escalas
    // del reglamento cuentan «en el mes» y «en la gestión».
    Route::resource('funcionarios', PersonaController::class)
        ->parameters(['funcionarios' => 'persona'])
        ->only(['index', 'show']);

    // Turnos: la jornada semanal que agrupa horarios. Sin edición: se crea o se
    // elimina; lo único que cambia después es la marca de sugerido.
    Route::get('turnos/ajax/list', [TurnoController::class, 'list'])->name('turnos.list');
    Route::patch('turnos/{turno}/sugerido', [TurnoController::class, 'sugerido'])->name('turnos.sugerido');
    Route::resource('turnos', TurnoController::class)
        ->parameters(['turnos' => 'turno'])
        ->only(['index', 'create', 'store', 'show', 'destroy']);

    // Turnos asignados: un turno por funcionario y período. Es lo único que se
    // asigna; sus horarios día por día quedan como detalle en Horarios asignados.
    Route::get('turnos-asignados/ajax/list', [AsignacionTurnoController::class, 'list'])->name('turnos-asignados.list');
    // Búsqueda JSON de funcionarios para el combo del formulario de asignación.
    Route::get('turnos-asignados/ajax/funcionarios', [AsignacionTurnoController::class, 'buscarFuncionarios'])->name('turnos-asignados.funcionarios');
    Route::get('turnos-asignados/ajax/ficha', [AsignacionTurnoController::class, 'ficha'])->name('turnos-asignados.ficha');
    Route::get('turnos-asignados/create', [AsignacionTurnoController::class, 'create'])->name('turnos-asignados.create');
    Route::post('turnos-asignados', [AsignacionTurnoController::class, 'store'])->name('turnos-asignados.store');
    // Concluir = ponerle fecha de fin (el funcionario dejó ese turno, pero la
    // historia queda). Eliminar = la asignación se cargó por error.
    Route::patch('turnos-asignados/{asignacion}/concluir', [AsignacionTurnoController::class, 'concluir'])->name('turnos-asignados.concluir');
    Route::delete('turnos-asignados/{asignacion}', [AsignacionTurnoController::class, 'destroy'])->name('turnos-asignados.destroy');
    Route::get('turnos-asignados', [AsignacionTurnoController::class, 'index'])->name('turnos-asignados.index');

    // Horarios heredados del sistema anterior: se concluyen o se eliminan desde
    // el panel «Horarios» de la ficha del funcionario. No hay pantalla propia.
    Route::patch('horarios-asignados/{asignacion}/concluir', [AsignacionHorarioController::class, 'concluir'])->name('horarios-asignados.concluir');
    Route::delete('horarios-asignados/{asignacion}', [AsignacionHorarioController::class, 'destroy'])->name('horarios-asignados.destroy');

    // Licencias/permisos de personal: listado AJAX + pantalla «Licenciar»
    // (horarios asignados + rango de fechas). Sin edición: se anota o se elimina.
    Route::get('licencias/ajax/list', [LicenciaController::class, 'list'])->name('licencias.list');
    // Búsqueda JSON de funcionarios para el combo de la pantalla «Licenciar».
    Route::get('licencias/ajax/funcionarios', [LicenciaController::class, 'buscarFuncionarios'])->name('licencias.funcionarios');
    // Si los ya elegidos tuvieron contrato en las fechas, al cambiarlas.
    Route::get('licencias/ajax/contratos', [LicenciaController::class, 'contratos'])->name('licencias.contratos');
    // Saldo de permisos por horas contra el tope mensual, en vivo mientras se
    // arma la licencia de un funcionario.
    Route::get('licencias/ajax/saldo', [LicenciaController::class, 'saldo'])->name('licencias.saldo');
    // Alcance «por dirección»: el catálogo de direcciones y unidades, y el
    // personal con contrato de la elegida, para verlo antes de anotar. Tienen
    // ruta propia y no la del reporte porque aquella exige el permiso de
    // reportes, que quien anota licencias no tiene por qué tener.
    Route::get('licencias/ajax/direcciones', [LicenciaController::class, 'direcciones'])->name('licencias.direcciones');
    Route::get('licencias/ajax/direccion-funcionarios', [LicenciaController::class, 'funcionariosDeDireccion'])->name('licencias.direccion.funcionarios');
    // Alcance «todos»: el personal con contrato de toda la Gobernación.
    Route::get('licencias/ajax/todos-funcionarios', [LicenciaController::class, 'funcionariosConContrato'])->name('licencias.todos.funcionarios');
    // Respaldo de la licencia (certificado, memorándum). Va contra el bucket
    // con un enlace firmado de vida corta: el archivo nunca es público.
    Route::get('licencias/{licencia}/respaldo', [LicenciaController::class, 'respaldo'])->name('licencias.respaldo');
    // Boleta de salida oficial para imprimir, la misma que da Mamoré.
    Route::get('licencias/{licencia}/boleta', [LicenciaController::class, 'boleta'])->name('licencias.boleta');
    // Resolución de las solicitudes que llegan de Mamoré en estado «Pendiente».
    // Aprobar y rechazar son rutas distintas y no un campo del formulario: así
    // un envío manipulado no puede convertir un rechazo en una aprobación.
    // En lote, desde el listado. Van antes que las de una licencia: si no,
    // «lote» se tomaría como el id de `{licencia}`.
    Route::patch('licencias/lote/aprobar', [LicenciaController::class, 'aprobarLote'])->name('licencias.lote.aprobar');
    Route::patch('licencias/lote/rechazar', [LicenciaController::class, 'rechazarLote'])->name('licencias.lote.rechazar');
    Route::patch('licencias/{licencia}/aprobar', [LicenciaController::class, 'aprobar'])->name('licencias.aprobar');
    Route::patch('licencias/{licencia}/rechazar', [LicenciaController::class, 'rechazar'])->name('licencias.rechazar');
    // `show` es la ficha de la solicitud completa (todos sus días), que es el
    // paso previo obligado a aprobarla.
    Route::resource('licencias', LicenciaController::class)
        ->only(['index', 'create', 'store', 'show', 'destroy']);

    // Parámetros → Días excepcionales (feriados/tolerancias que no controlan
    // asistencia), base local MySQL. CRUD sin ficha (show).
    Route::get('dias-excepcionales/ajax/list', [DiaExcepcionalController::class, 'list'])->name('dias-excepcionales.list');
    // Respaldo del día (decreto, resolución). Igual que en licencias: va contra
    // el bucket con un enlace firmado de vida corta, el archivo nunca es público.
    Route::get('dias-excepcionales/{diaExcepcional}/respaldo', [DiaExcepcionalController::class, 'respaldo'])->name('dias-excepcionales.respaldo');
    // Dar de baja / activar: dado de baja no cuenta en los reportes, pero no se
    // elimina. Mismo permiso que editar.
    Route::patch('dias-excepcionales/{diaExcepcional}/estado', [DiaExcepcionalController::class, 'cambiarEstado'])->name('dias-excepcionales.estado');
    Route::resource('dias-excepcionales', DiaExcepcionalController::class)
        ->parameters(['dias-excepcionales' => 'diaExcepcional'])
        ->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
    // Reporte imprimible de marcaciones «sin procesar» (todo lo marcado por el
    // funcionario en un rango), con el formato del sistema de escritorio viejo.
    Route::get('funcionarios/{persona}/reporte-marcaciones', [PersonaController::class, 'reporteMarcaciones'])->name('funcionarios.reporte');

    // Listado de marcaciones y alta manual de a una (tipo M), para lo que el
    // reloj no registró (papeleta, equipo caído). El CSV se importa por
    // `equipos.marcaciones.importar`, con equipo, motivo y bitácora.
    Route::get('marcaciones', [MarcacionController::class, 'index'])->name('marcaciones.index');
    Route::get('marcaciones/ajax/list', [MarcacionController::class, 'list'])->name('marcaciones.list');
    Route::get('marcaciones/ajax/funcionario', [MarcacionController::class, 'funcionario'])->name('marcaciones.funcionario');
    Route::post('marcaciones', [MarcacionController::class, 'store'])->name('marcaciones.store');

    // Reportes: selección de funcionario + generación (pantalla, imprimible o
    // CSV). «Sin procesar» = todas las marcaciones crudas del rango.
    Route::get('reportes/marcaciones/sin-procesar', [ReporteMarcacionController::class, 'sinProcesar'])->name('reportes.marcaciones.sin-procesar');
    Route::get('reportes/marcaciones/sin-procesar/generar', [ReporteMarcacionController::class, 'sinProcesarList'])->name('reportes.marcaciones.sin-procesar.generar');
    // «Procesado» = las mismas marcas cruzadas contra el horario asignado, los días
    // excepcionales y las licencias, con entradas, salidas, atrasos y horas.
    Route::get('reportes/marcaciones/procesado', [ReporteMarcacionController::class, 'procesado'])->name('reportes.marcaciones.procesado');
    Route::get('reportes/marcaciones/procesado/generar', [ReporteMarcacionController::class, 'procesadoList'])->name('reportes.marcaciones.procesado.generar');
    // El mismo procesado pero de una dirección administrativa entera: una fila
    // por funcionario con sus totales del rango. El individual obliga a saber de
    // antemano a quién mirar, así que el atraso de quien nadie consultó no
    // aparecía nunca.
    Route::get('reportes/marcaciones/direccion', [ReporteMarcacionController::class, 'porDireccion'])->name('reportes.marcaciones.direccion');
    Route::get('reportes/marcaciones/direccion/generar', [ReporteMarcacionController::class, 'porDireccionList'])->name('reportes.marcaciones.direccion.generar');
    // Combo de direcciones. Va por AJAX porque el conteo de cada una depende del
    // rango elegido.
    Route::get('reportes/marcaciones/direcciones', [ReporteMarcacionController::class, 'direcciones'])->name('reportes.marcaciones.direcciones');
    // Búsqueda JSON de funcionarios para el combo (select2) del reporte.
    Route::get('reportes/marcaciones/funcionarios', [ReporteMarcacionController::class, 'buscarFuncionarios'])->name('reportes.marcaciones.funcionarios');

    // Funcionarios con contrato y sin turno ni horario vigente hoy, por
    // dirección, unidad y tipo de contrato. Las direcciones salen del mismo
    // combo que el reporte por dirección.
    Route::get('reportes/funcionarios/sin-turno', [ReporteFuncionarioController::class, 'sinTurno'])->name('reportes.funcionarios.sin-turno');
    Route::get('reportes/funcionarios/sin-turno/generar', [ReporteFuncionarioController::class, 'sinTurnoList'])->name('reportes.funcionarios.sin-turno.generar');
});
