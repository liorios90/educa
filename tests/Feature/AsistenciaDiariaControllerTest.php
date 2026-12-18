<?php

use App\Auth\ActiveRole;
use App\Enums\EsquemaCiclo;
use App\Enums\EstadoAsistencia;
use App\Enums\ModoAsistencia;
use App\Enums\Role;
use App\Enums\TipoAsignatura;
use App\Enums\TipoCalificacion;
use App\Models\Alumno;
use App\Models\Empleado;
use App\Models\Establecimiento;
use App\Models\EstablecimientoAsignatura;
use App\Models\EstablecimientoAsistencia;
use App\Models\EstablecimientoAula;
use App\Models\EstablecimientoAulaDocente;
use App\Models\EstablecimientoGrado;
use App\Models\EstablecimientoMatricula;
use App\Models\EstablecimientoPeriodoCiclo;
use App\Models\HorarioClase;
use App\Models\NavigationItem;
use App\Models\Persona;
use App\Models\Sys_Asignatura;
use App\Models\User;
use Database\Seeders\NavigationSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * @return array{
 *     establecimiento: Establecimiento,
 *     docente: User,
 *     aula: EstablecimientoAula,
 *     malla: EstablecimientoAsignatura,
 *     ciclo: EstablecimientoPeriodoCiclo
 * }
 */
function escenarioAsistencia(array $atributos = []): array
{
    $establecimiento = Establecimiento::factory()->create();
    $docente = assignRole(User::factory()->create([
        'establecimiento_id' => $establecimiento->id,
        'name' => 'Ana Perez',
    ]), Role::Docente);
    $persona = Persona::factory()->create([
        'user_id' => $docente->id,
        'establecimiento_id' => $establecimiento->id,
        'nombres' => 'Ana',
        'apellidos' => 'Perez',
    ]);
    $empleado = Empleado::factory()->for($persona)->create();

    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta, [
        'esquema_ciclo' => $atributos['esquema_ciclo'] ?? EsquemaCiclo::Quimestres,
        'numero_parciales' => $atributos['numero_parciales'] ?? 2,
        'abierto_en' => now(),
    ]);
    ['grado' => $catalogo] = catalogoEstructura([
        'nivel' => 'Nivel '.fake()->unique()->numerify('####'),
        'subnivel' => $atributos['subnivel'] ?? ('Subnivel '.fake()->unique()->numerify('####')),
        'grado' => $atributos['grado'] ?? '8vo Básica',
    ]);
    $grado = EstablecimientoGrado::factory()->create([
        'establecimiento_id' => $establecimiento->id,
        'establecimiento_modalidad_jornada_id' => $oferta->id,
        'subnivel_id' => $catalogo->subnivel_id,
        'grado_id' => $catalogo->id,
    ]);
    $aula = EstablecimientoAula::factory()->create([
        'establecimiento_id' => $establecimiento->id,
        'establecimiento_modalidad_jornada_id' => $oferta->id,
        'establecimiento_periodo_id' => $periodo->id,
        'establecimiento_grado_id' => $grado->id,
        'paralelo' => $atributos['paralelo'] ?? 'A',
    ]);
    $catalogoAsignatura = Sys_Asignatura::factory()->create([
        'nombre' => $atributos['asignatura'] ?? 'Matemática',
    ]);
    $malla = EstablecimientoAsignatura::factory()->create([
        'establecimiento_id' => $establecimiento->id,
        'establecimiento_modalidad_jornada_id' => $oferta->id,
        'grado_id' => $catalogo->id,
        'asignatura_id' => $catalogoAsignatura->id,
        'tipo_calificacion' => $atributos['tipo_calificacion'] ?? TipoCalificacion::Cuantitativa,
        'tipo_asignatura' => $atributos['tipo_asignatura'] ?? TipoAsignatura::TroncoComun,
        'es_flotante' => $atributos['es_flotante'] ?? false,
    ]);
    EstablecimientoAulaDocente::factory()->create([
        'establecimiento_aula_id' => $aula->id,
        'establecimiento_asignatura_id' => $malla->id,
        'empleado_id' => $empleado->id,
    ]);
    $ciclo = EstablecimientoPeriodoCiclo::factory()->create([
        'establecimiento_periodo_id' => $periodo->id,
        'orden' => 1,
        'nombre' => $atributos['ciclo'] ?? 'Primer quimestre',
    ]);

    return compact('establecimiento', 'docente', 'aula', 'malla', 'ciclo', 'periodo');
}

function matricularAlumnoAsistencia(EstablecimientoAula $aula, Alumno $alumno): EstablecimientoMatricula
{
    return EstablecimientoMatricula::factory()->create([
        'establecimiento_id' => $aula->establecimiento_id,
        'establecimiento_periodo_id' => $aula->establecimiento_periodo_id,
        'establecimiento_aula_id' => $aula->id,
        'alumno_id' => $alumno->id,
    ]);
}

function alumnoDeAula(array $escenario, string $nombres, string $apellidos): Alumno
{
    $persona = Persona::factory()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'nombres' => $nombres,
        'apellidos' => $apellidos,
    ]);
    $alumno = Alumno::factory()->create(['persona_id' => $persona->id]);
    matricularAlumnoAsistencia($escenario['aula'], $alumno);

    return $alumno;
}

function abrirAsistencia(array $escenario, int $parcial = 1): void
{
    test()->actingAs($escenario['docente'])
        ->post(route('Docente.asistencia.store'), [
            'establecimiento_aula_id' => $escenario['aula']->id,
            'establecimiento_asignatura_id' => $escenario['malla']->id,
            'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
            'modo' => 'asignatura',
            'parcial_numero' => $parcial,
            'destino' => 'asistencia',
        ])
        ->assertRedirect(route('Docente.asistencia.index'));
}

/**
 * @param  array<int, array{estado: string, justificacion?: string|null}>  $filas
 * @return array<string, mixed>
 */
function jornadaAsistencia(array $escenario, array $filas, string $fecha = '2026-10-26', int $parcial = 1): array
{
    return [
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'modo' => $escenario['modo'] ?? 'asignatura',
        'parcial_numero' => $parcial,
        'fecha' => $fecha,
        'asistencias' => $filas,
    ];
}

function lectivo(array $escenario, string $inicio, string $fin): void
{
    $escenario['periodo']->update([
        'fecha_inicio' => $inicio,
        'fecha_fin' => $fin,
    ]);
}

function horaClase(array $escenario, int $dia, string $inicio, string $fin): void
{
    HorarioClase::query()->create([
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'dia_semana' => $dia,
        'hora_inicio' => $inicio,
        'hora_fin' => $fin,
    ]);
}

describe('index', function () {
    it('redirects guests to the login page', function () {
        $this->get(route('Docente.asistencia.index'))
            ->assertRedirect(route('login'));
    });

    it('forbids an administrator from opening the attendance register', function () {
        $admin = adminOf(Establecimiento::factory()->create());

        $this->actingAs($admin)
            ->get(route('Docente.asistencia.index'))
            ->assertForbidden();
    });

    it('renders the class roster inside the selected parcial', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-09-01', '2027-02-28');
        alumnoDeAula($escenario, 'Luis', 'Andrade');
        abrirAsistencia($escenario);

        $this->get(route('Docente.asistencia.index', ['fecha' => '2026-10-26']))
            ->assertSee('Asistencia diaria')
            ->assertSee('Aulas:')
            ->assertSee('Asignaturas:')
            ->assertSee('Parciales:')
            ->assertSee('Andrade Luis')
            ->assertSee('Falta injustificada')
            ->assertSee('Subir documento')
            ->assertDontSee('Certificado médico')
            ->assertDontSee('Calamidad doméstica')
            ->assertDontSee('Selecciona el documento')
            ->assertDontSee('Año lectivo')
            ->assertDontSee('Supera el 10%');
    });

    it('suggests a daily roll for early education', function (string $subnivel) {
        $escenario = escenarioAsistencia(['subnivel' => $subnivel]);

        $this->actingAs($escenario['docente'])
            ->get(route('Docente.asistencia.index'))
            ->assertSee('\u0022modo\u0022:\u0022jornada\u0022', false);
    })->with([
        'inicial 1' => 'Inicial 1',
        'inicial 2' => 'Inicial 2',
        'preparatoria' => 'Preparatoria',
        'básica elemental' => 'Básica Elemental',
    ]);

    it('suggests a subject roll from básica media onward', function (string $subnivel) {
        $escenario = escenarioAsistencia(['subnivel' => $subnivel]);

        $this->actingAs($escenario['docente'])
            ->get(route('Docente.asistencia.index'))
            ->assertSee('\u0022modo\u0022:\u0022asignatura\u0022', false)
            ->assertDontSee('\u0022modo\u0022:\u0022jornada\u0022', false);
    })->with([
        'básica media' => 'Básica Media',
        'básica superior' => 'Básica Superior',
        'bachillerato' => 'Bachillerato General Unificado',
    ]);

    it('shows daily attendance inside the insumos menu', function () {
        $this->seed(NavigationSeeder::class);
        $escenario = escenarioAsistencia();
        $insumos = NavigationItem::query()->where('label', 'Insumos')->where('is_group', true)->firstOrFail();

        $this->actingAs($escenario['docente'])
            ->withSession([ActiveRole::SESSION_KEY => Role::Docente->value])
            ->get(route('navigation.hub', $insumos))
            ->assertSee('Asistencia diaria')
            ->assertSee(route('Docente.asistencia.index'), false)
            ->assertSee('una vez al día');
    });

    it('escapes a dangerous student name', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-09-01', '2027-02-28');
        alumnoDeAula($escenario, 'Luis', "<script>alert('xss')</script>");
        abrirAsistencia($escenario);

        $this->get(route('Docente.asistencia.index', ['fecha' => '2026-10-26']))
            ->assertDontSee("<script>alert('xss')</script>", false);
    });
});

describe('registrar', function () {
    it('forbids an administrator from recording attendance', function () {
        $admin = adminOf(Establecimiento::factory()->create());

        $this->actingAs($admin)
            ->post(route('Docente.asistencia.registrar'), [])
            ->assertForbidden();
    });

    it('requires the class, the date and every student', function () {
        $escenario = escenarioAsistencia();

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), [])
            ->assertSessionHasErrors([
                'modo' => 'Elige si la asistencia es del día o de cada asignatura.',
                'establecimiento_aula_id' => 'Selecciona un aula.',
                'establecimiento_asignatura_id' => 'Selecciona una materia.',
                'establecimiento_periodo_ciclo_id' => 'Selecciona un quimestre o trimestre.',
                'parcial_numero' => 'Selecciona un parcial.',
                'fecha' => 'Indica la fecha de la jornada.',
                'asistencias' => 'Registra la asistencia de cada estudiante.',
            ]);
    });

    it('saves the day for the selected parcial and replaces the same class day', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-09-01', '2027-02-28');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');
        $filas = [
            $alumno->id => ['estado' => 'falta'],
        ];

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), [
                ...jornadaAsistencia($escenario, $filas),
                'establecimiento_id' => 999999,
            ])
            ->assertRedirect(route('Docente.asistencia.index', ['fecha' => '2026-10-26']));

        $guardada = EstablecimientoAsistencia::query()->first();

        expect($guardada)->not->toBeNull()
            ->and($guardada->alumno_id)->toBe($alumno->id)
            ->and($guardada->establecimiento_id)->toBe($escenario['establecimiento']->id)
            ->and($guardada->establecimiento_asignatura_id)->toBe($escenario['malla']->id)
            ->and($guardada->establecimiento_periodo_ciclo_id)->toBe($escenario['ciclo']->id)
            ->and($guardada->parcial_numero)->toBe(1)
            ->and($guardada->fecha->toDateString())->toBe('2026-10-26')
            ->and($guardada->estado)->toBe(EstadoAsistencia::Falta)
            ->and($guardada->justificacion)->toBeNull();

        $this->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
            $alumno->id => ['estado' => 'presente'],
        ]))->assertRedirect();

        expect(EstablecimientoAsistencia::query()->count())->toBe(1)
            ->and(EstablecimientoAsistencia::query()->first()?->estado)->toBe(EstadoAsistencia::Presente);
    });

    it('stores a justified absence without a reason', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-09-01', '2027-02-28');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
                $alumno->id => ['estado' => 'justificada'],
            ]))
            ->assertRedirect(route('Docente.asistencia.index', ['fecha' => '2026-10-26']));

        $guardada = EstablecimientoAsistencia::query()->first();

        expect($guardada?->estado)->toBe(EstadoAsistencia::Justificada)
            ->and($guardada?->justificacion)->toBeNull();
    });

    it('rejects a student who is not on the class roster', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-09-01', '2027-02-28');
        alumnoDeAula($escenario, 'Luis', 'Andrade');
        $ajeno = Alumno::factory()->create();

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
                $ajeno->id => ['estado' => 'presente'],
            ]))
            ->assertSessionHasErrors([
                'asistencias' => 'La lista de estudiantes no coincide con el aula. Vuelve a cargar la asistencia.',
            ]);

        $this->assertDatabaseCount('establecimiento_asistencias', 0);
    });

    it('returns 404 when the classroom belongs to another teacher', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        $ajeno = escenarioAsistencia(['grado' => '9no Básica']);
        lectivo($escenario, '2026-09-01', '2027-02-28');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');

        $this->actingAs($ajeno['docente'])
            ->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
                $alumno->id => ['estado' => 'presente'],
            ]))
            ->assertNotFound();
    });

    it('rejects a future class day', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-09-01', '2027-02-28');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
                $alumno->id => ['estado' => 'presente'],
            ], '2026-10-27'))
            ->assertSessionHasErrors([
                'fecha' => 'No se puede registrar la asistencia de un día que todavía no llega.',
            ]);
    });

    it('rejects a date outside the school year', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-09-07', '2026-11-09');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
                $alumno->id => ['estado' => 'presente'],
            ], '2026-08-03'))
            ->assertSessionHasErrors([
                'fecha' => 'La fecha está fuera del año lectivo.',
            ]);
    });

    it('rejects a date that is not on the subject schedule', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-09-07', '2026-11-09');
        horaClase($escenario, 1, '07:00:00', '07:45:00');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
                $alumno->id => ['estado' => 'presente'],
            ], '2026-10-24'))
            ->assertSessionHasErrors([
                'fecha' => 'Esa fecha no tiene hora de clase de esta asignatura. El horario marca el lunes.',
            ]);
    });

    it('records an unjustified absence without showing the annual tally', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-10-26', '2026-10-26');
        horaClase($escenario, 1, '07:00:00', '07:45:00');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');
        abrirAsistencia($escenario);

        $this->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
            $alumno->id => ['estado' => 'falta'],
        ]))->assertRedirect();

        $this->get(route('Docente.asistencia.index', ['fecha' => '2026-10-26']))
            ->assertSee('1 faltas injustificadas')
            ->assertDontSee('Año lectivo')
            ->assertDontSee('Supera el 10%');
    });

    it('records one absence when the day has two class periods', function () {
        $this->travelTo('2026-11-09 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-09-07', '2026-11-09');
        horaClase($escenario, 1, '07:00:00', '07:45:00');
        horaClase($escenario, 1, '08:00:00', '08:45:00');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');
        abrirAsistencia($escenario);

        $this->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
            $alumno->id => ['estado' => 'falta'],
        ], '2026-10-26'))->assertRedirect();

        expect(EstablecimientoAsistencia::query()->count())->toBe(1);

        $this->get(route('Docente.asistencia.index', ['fecha' => '2026-10-26']))
            ->assertSee('1 faltas injustificadas')
            ->assertDontSee('Año lectivo');
    });

    it('stores an excused absence or a late mark without an annual tally', function (string $estado) {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-10-26', '2026-10-26');
        horaClase($escenario, 1, '07:00:00', '07:45:00');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');
        abrirAsistencia($escenario);

        $this->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
            $alumno->id => ['estado' => $estado],
        ]))->assertRedirect();

        $guardada = EstablecimientoAsistencia::query()->first();

        expect($guardada?->estado)->toBe(EstadoAsistencia::from($estado))
            ->and($guardada?->justificacion)->toBeNull();

        $this->get(route('Docente.asistencia.index', ['fecha' => '2026-10-26']))
            ->assertDontSee('Año lectivo')
            ->assertDontSee('Supera el 10%');
    })->with([
        'falta justificada' => ['justificada'],
        'atraso' => ['atraso'],
    ]);

    it('lists the class without an annual tally when past sessions exist', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-09-01', '2026-12-15');
        $ausente = alumnoDeAula($escenario, 'Luis', 'Andrade');
        $companero = alumnoDeAula($escenario, 'Mia', 'Bermeo');
        abrirAsistencia($escenario);

        EstablecimientoAsistencia::factory()->create([
            'establecimiento_id' => $escenario['establecimiento']->id,
            'alumno_id' => $ausente->id,
            'establecimiento_asignatura_id' => $escenario['malla']->id,
            'establecimiento_aula_id' => $escenario['aula']->id,
            'fecha' => '2026-10-01',
            'estado' => 'falta',
        ]);

        foreach (range(2, 10) as $dia) {
            EstablecimientoAsistencia::factory()->create([
                'establecimiento_id' => $escenario['establecimiento']->id,
                'alumno_id' => $companero->id,
                'establecimiento_asignatura_id' => $escenario['malla']->id,
                'establecimiento_aula_id' => $escenario['aula']->id,
                'fecha' => sprintf('2026-10-%02d', $dia),
                'estado' => 'presente',
            ]);
        }

        $this->get(route('Docente.asistencia.index', ['fecha' => '2026-10-26']))
            ->assertSee('Andrade Luis')
            ->assertSee('Bermeo Mia')
            ->assertDontSee('Año lectivo')
            ->assertDontSee('Supera el 10%');
    });

    it('keeps the daily register free of the annual warning when past absences exist', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-09-01', '2026-12-15');
        $ausente = alumnoDeAula($escenario, 'Luis', 'Andrade');
        $companero = alumnoDeAula($escenario, 'Mia', 'Bermeo');
        abrirAsistencia($escenario);

        foreach ([1, 2] as $dia) {
            EstablecimientoAsistencia::factory()->create([
                'establecimiento_id' => $escenario['establecimiento']->id,
                'alumno_id' => $ausente->id,
                'establecimiento_asignatura_id' => $escenario['malla']->id,
                'establecimiento_aula_id' => $escenario['aula']->id,
                'fecha' => sprintf('2026-10-%02d', $dia),
                'estado' => 'falta',
            ]);
        }

        foreach (range(3, 10) as $dia) {
            EstablecimientoAsistencia::factory()->create([
                'establecimiento_id' => $escenario['establecimiento']->id,
                'alumno_id' => $companero->id,
                'establecimiento_asignatura_id' => $escenario['malla']->id,
                'establecimiento_aula_id' => $escenario['aula']->id,
                'fecha' => sprintf('2026-10-%02d', $dia),
                'estado' => 'presente',
            ]);
        }

        $this->get(route('Docente.asistencia.index', ['fecha' => '2026-10-26']))
            ->assertSee('Andrade Luis')
            ->assertDontSee('Año lectivo')
            ->assertDontSee('Supera el 10%');
    });

    it('records one daily roll for the whole classroom and remembers that choice', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia(['subnivel' => 'Básica Elemental', 'grado' => 'Segundo de EGB']);
        lectivo($escenario, '2026-09-01', '2027-02-28');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');
        $docente = EstablecimientoAulaDocente::query()
            ->where('establecimiento_aula_id', $escenario['aula']->id)
            ->firstOrFail();
        $otra = $escenario['malla']->replicate();
        $otra->asignatura_id = Sys_Asignatura::factory()->create()->id;
        $otra->save();
        $companera = EstablecimientoAulaDocente::factory()->create([
            'establecimiento_aula_id' => $escenario['aula']->id,
            'establecimiento_asignatura_id' => $otra->id,
            'empleado_id' => $docente->empleado_id,
        ]);
        $especialista = Empleado::factory()->create();
        $materiaEspecial = $escenario['malla']->replicate();
        $materiaEspecial->asignatura_id = Sys_Asignatura::factory()->create()->id;
        $materiaEspecial->save();
        $ajena = EstablecimientoAulaDocente::factory()->create([
            'establecimiento_aula_id' => $escenario['aula']->id,
            'establecimiento_asignatura_id' => $materiaEspecial->id,
            'empleado_id' => $especialista->id,
        ]);
        $escenario['modo'] = 'jornada';

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
                $alumno->id => ['estado' => 'falta'],
            ]))
            ->assertRedirect(route('Docente.asistencia.index', ['fecha' => '2026-10-26']));

        $guardada = EstablecimientoAsistencia::query()->first();

        expect($guardada)->not->toBeNull()
            ->and($guardada->establecimiento_asignatura_id)->toBeNull()
            ->and($guardada->alcance)->toBe(ModoAsistencia::Jornada)
            ->and($guardada->clave_asignatura)->toBe(0)
            ->and($guardada->parcial_numero)->toBeNull()
            ->and($guardada->estado)->toBe(EstadoAsistencia::Falta)
            ->and($docente->refresh()->modo_asistencia)->toBe(ModoAsistencia::Jornada)
            ->and($companera->refresh()->modo_asistencia)->toBe(ModoAsistencia::Jornada)
            ->and($ajena->refresh()->modo_asistencia)->toBeNull();

        $this->get(route('Docente.asistencia.index', ['fecha' => '2026-10-26']))
            ->assertSee('Andrade Luis')
            ->assertSee('1 faltas injustificadas');
    });

    it('keeps the daily roll separate from the subject roll on the same day', function () {
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia(['subnivel' => 'Básica Elemental']);
        lectivo($escenario, '2026-09-01', '2027-02-28');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
                $alumno->id => ['estado' => 'falta'],
            ]))
            ->assertRedirect();

        $escenario['modo'] = 'jornada';

        $this->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
            $alumno->id => ['estado' => 'presente'],
        ]))->assertRedirect();

        expect(EstablecimientoAsistencia::query()->count())->toBe(2)
            ->and(EstablecimientoAsistencia::query()->whereNull('establecimiento_asignatura_id')->first()?->estado)->toBe(EstadoAsistencia::Presente)
            ->and(EstablecimientoAsistencia::query()->where('establecimiento_asignatura_id', $escenario['malla']->id)->first()?->estado)->toBe(EstadoAsistencia::Falta);
    });

    it('rejects a daily roll on a weekday without class', function () {
        $this->travelTo('2026-10-28 15:00:00');
        $escenario = escenarioAsistencia(['subnivel' => 'Inicial 2']);
        lectivo($escenario, '2026-09-07', '2026-11-09');
        horaClase($escenario, 1, '07:00:00', '07:45:00');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');
        $escenario['modo'] = 'jornada';

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
                $alumno->id => ['estado' => 'presente'],
            ], '2026-10-27'))
            ->assertSessionHasErrors([
                'fecha' => 'Esa fecha no tiene clase en esta aula. El horario marca el lunes.',
            ]);

        $this->assertDatabaseCount('establecimiento_asistencias', 0);
    });

    it('saves the supporting file and shows it beside the justified absence', function () {
        Storage::fake('local');
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-10-26', '2026-10-26');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');
        abrirAsistencia($escenario);
        $archivo = UploadedFile::fake()->create('certificado.pdf', 20, 'application/pdf');
        $contenido = file_get_contents($archivo->getRealPath());

        $this->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
            $alumno->id => [
                'estado' => 'justificada',
                'justificacion' => 'certificado_medico',
                'documento' => $archivo,
            ],
        ]))->assertRedirect();

        $guardada = EstablecimientoAsistencia::query()->first();

        expect($guardada?->documento_nombre)->toBe('certificado.pdf')
            ->and($guardada?->documento_path)->not->toBeNull();
        Storage::disk('local')->assertExists((string) $guardada?->documento_path);

        $this->get(route('Docente.asistencia.index', ['fecha' => '2026-10-26']))
            ->assertSee('Ver certificado.pdf')
            ->assertSee('Eliminar')
            ->assertSee('¿Eliminar este documento?', false);

        $respuesta = $this->get(route('Docente.asistencia.documento', $guardada));

        $respuesta->assertOk();
        expect($respuesta->headers->get('content-disposition'))->toContain('inline')
            ->and($respuesta->headers->get('content-disposition'))->toContain('certificado.pdf')
            ->and($respuesta->streamedContent())->toBe($contenido);
    });

    it('rejects a supporting file that is not a pdf, word document or image', function () {
        Storage::fake('local');
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-10-26', '2026-10-26');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
                $alumno->id => [
                    'estado' => 'justificada',
                    'justificacion' => 'certificado_medico',
                    'documento' => UploadedFile::fake()->create('notas.txt', 10, 'text/plain'),
                ],
            ]))
            ->assertSessionHasErrors([
                'asistencias.'.$alumno->id.'.documento' => 'El documento no tiene un formato permitido. Usa PDF, Word o imagen.',
            ]);

        $this->assertDatabaseCount('establecimiento_asistencias', 0);
        expect(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('rejects a supporting file heavier than 10 MB', function () {
        Storage::fake('local');
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-10-26', '2026-10-26');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
                $alumno->id => [
                    'estado' => 'justificada',
                    'justificacion' => 'certificado_medico',
                    'documento' => UploadedFile::fake()->create('certificado.pdf', 10241, 'application/pdf'),
                ],
            ]))
            ->assertSessionHasErrors([
                'asistencias.'.$alumno->id.'.documento' => 'El documento puede pesar hasta 10 MB.',
            ]);

        $this->assertDatabaseCount('establecimiento_asistencias', 0);
    });

    it('rejects a supporting file when the absence is not justified', function () {
        Storage::fake('local');
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-10-26', '2026-10-26');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
                $alumno->id => [
                    'estado' => 'presente',
                    'documento' => UploadedFile::fake()->create('certificado.pdf', 20, 'application/pdf'),
                ],
            ]))
            ->assertSessionHasErrors([
                'asistencias.'.$alumno->id.'.documento' => 'Sube el documento solo cuando la falta está justificada.',
            ]);

        $this->assertDatabaseCount('establecimiento_asistencias', 0);
        expect(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('replaces the supporting file and removes the previous one', function () {
        Storage::fake('local');
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-10-26', '2026-10-26');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');
        abrirAsistencia($escenario);

        $this->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
            $alumno->id => [
                'estado' => 'justificada',
                'justificacion' => 'certificado_medico',
                'documento' => UploadedFile::fake()->create('primero.pdf', 20, 'application/pdf'),
            ],
        ]))->assertRedirect();

        $anterior = (string) EstablecimientoAsistencia::query()->first()?->documento_path;

        $this->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
            $alumno->id => [
                'estado' => 'justificada',
                'justificacion' => 'certificado_medico',
                'documento' => UploadedFile::fake()->create('corregido.pdf', 20, 'application/pdf'),
            ],
        ]))->assertRedirect();

        $guardada = EstablecimientoAsistencia::query()->first();

        expect(EstablecimientoAsistencia::query()->count())->toBe(1)
            ->and($guardada?->documento_nombre)->toBe('corregido.pdf');
        Storage::disk('local')->assertMissing($anterior);
        Storage::disk('local')->assertExists((string) $guardada?->documento_path);
    });

    it('removes the supporting file when the absence is no longer justified', function () {
        Storage::fake('local');
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-10-26', '2026-10-26');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');
        abrirAsistencia($escenario);

        $this->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
            $alumno->id => [
                'estado' => 'justificada',
                'justificacion' => 'certificado_medico',
                'documento' => UploadedFile::fake()->create('certificado.pdf', 20, 'application/pdf'),
            ],
        ]))->assertRedirect();

        $ruta = (string) EstablecimientoAsistencia::query()->first()?->documento_path;

        $this->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
            $alumno->id => ['estado' => 'presente'],
        ]))->assertRedirect();

        $guardada = EstablecimientoAsistencia::query()->first();

        expect($guardada?->estado)->toBe(EstadoAsistencia::Presente)
            ->and($guardada?->documento_path)->toBeNull()
            ->and($guardada?->documento_nombre)->toBeNull();
        Storage::disk('local')->assertMissing($ruta);
    });

    it('escapes a dangerous supporting file name', function () {
        Storage::fake('local');
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-10-26', '2026-10-26');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');
        abrirAsistencia($escenario);

        $this->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
            $alumno->id => [
                'estado' => 'justificada',
                'justificacion' => 'certificado_medico',
                'documento' => UploadedFile::fake()->create('guia<script>.pdf', 12, 'application/pdf'),
            ],
        ]))->assertRedirect();

        $this->get(route('Docente.asistencia.index', ['fecha' => '2026-10-26']))
            ->assertSee('guia&lt;script&gt;.pdf', false)
            ->assertDontSee('Ver guia<script>.pdf', false);
    });
});

describe('documento', function () {
    it('redirects guests away from the supporting file', function () {
        $this->get(route('Docente.asistencia.documento', 1))
            ->assertRedirect(route('login'));
    });

    it('forbids an administrator from opening the supporting file', function () {
        $admin = adminOf(Establecimiento::factory()->create());
        $asistencia = EstablecimientoAsistencia::factory()->create([
            'documento_path' => 'asistencias/secreto.pdf',
            'documento_nombre' => 'secreto.pdf',
        ]);

        $this->actingAs($admin)
            ->get(route('Docente.asistencia.documento', $asistencia))
            ->assertForbidden();
    });

    it('deletes the supporting file and leaves the absence', function () {
        Storage::fake('local');
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        lectivo($escenario, '2026-10-26', '2026-10-26');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');
        abrirAsistencia($escenario);

        $this->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
            $alumno->id => [
                'estado' => 'justificada',
                'justificacion' => 'certificado_medico',
                'documento' => UploadedFile::fake()->create('certificado.pdf', 20, 'application/pdf'),
            ],
        ]))->assertRedirect();

        $guardada = EstablecimientoAsistencia::query()->firstOrFail();
        $ruta = (string) $guardada->documento_path;

        $this->delete(route('Docente.asistencia.documento.destroy', $guardada))
            ->assertRedirect(route('Docente.asistencia.index', ['fecha' => '2026-10-26']));

        $guardada->refresh();

        expect($guardada->estado)->toBe(EstadoAsistencia::Justificada)
            ->and($guardada->documento_path)->toBeNull()
            ->and($guardada->documento_nombre)->toBeNull();
        Storage::disk('local')->assertMissing($ruta);

        $this->get(route('Docente.asistencia.index', ['fecha' => '2026-10-26']))
            ->assertSee('Documento eliminado.')
            ->assertDontSee('Ver certificado.pdf');
    });

    it('returns 404 when another teacher opens or deletes the supporting file', function () {
        Storage::fake('local');
        $this->travelTo('2026-10-26 15:00:00');
        $escenario = escenarioAsistencia();
        $ajeno = escenarioAsistencia(['grado' => '9no Básica']);
        lectivo($escenario, '2026-10-26', '2026-10-26');
        $alumno = alumnoDeAula($escenario, 'Luis', 'Andrade');

        $this->actingAs($escenario['docente'])
            ->post(route('Docente.asistencia.registrar'), jornadaAsistencia($escenario, [
                $alumno->id => [
                    'estado' => 'justificada',
                    'justificacion' => 'certificado_medico',
                    'documento' => UploadedFile::fake()->create('certificado.pdf', 20, 'application/pdf'),
                ],
            ]))
            ->assertRedirect();

        $guardada = EstablecimientoAsistencia::query()->firstOrFail();
        $ruta = (string) $guardada->documento_path;

        $this->actingAs($ajeno['docente'])
            ->get(route('Docente.asistencia.documento', $guardada))
            ->assertNotFound();

        $this->actingAs($ajeno['docente'])
            ->delete(route('Docente.asistencia.documento.destroy', $guardada))
            ->assertNotFound();

        expect($guardada->fresh()?->documento_path)->toBe($ruta);
        Storage::disk('local')->assertExists($ruta);
    });
});
