<?php

use App\Enums\EstadoAsistencia;
use App\Enums\MotivoJustificacionAsistencia;
use App\Enums\Role;
use App\Enums\TipoCierreEvaluacion;
use App\Enums\UsoEquivalencia;
use App\Models\Equivalencia;
use App\Models\EquivalenciaDetalle;
use App\Models\Establecimiento;
use App\Models\EstablecimientoAsistencia;
use App\Models\EstablecimientoCierreActividad;
use App\Models\EstablecimientoComportamiento;
use App\Models\Sys_CriterioComportamiento;
use App\Models\User;
use Database\Seeders\NavigationSeeder;

it('redirects guests from the family gradebook to the login page', function () {
    $this->get(route('notas.index'))
        ->assertRedirect(route('login'));
});

it('forbids other roles from opening the family gradebook', function (User $user) {
    $this->actingAs($user)
        ->get(route('notas.index'))
        ->assertForbidden();
})->with([
    'administrator' => fn () => adminOf(Establecimiento::factory()->create()),
    'secretary' => fn () => secretariaOf(Establecimiento::factory()->create()),
    'teacher' => fn () => assignRole(User::factory()->create([
        'establecimiento_id' => Establecimiento::factory()->create()->id,
    ]), Role::Docente),
]);

it('lets a student see only their own grades', function () {
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Herrera');
    $companero = alumnoDelEstablecimiento($escenario['establecimiento'], 'Castro');
    matricularAlumnoLibreta($escenario['aula'], $alumno);
    matricularAlumnoLibreta($escenario['aula'], $companero);
    ['detalle' => $detalle] = asignarTipoInsumoLibreta($escenario);
    actividadLibreta($escenario, $detalle, $alumno, 'Tarea 1', '8.00');
    actividadLibreta($escenario, $detalle, $companero, 'Tarea compañero', '4.00');
    $cuenta = cuentaAlumnoDe($alumno, $escenario['establecimiento']);

    $this->actingAs($cuenta)
        ->get(route('notas.index'))
        ->assertOk()
        ->assertSee('Notas')
        ->assertSee('Herrera Ana')
        ->assertSee('Matemática')
        ->assertSee('8.00')
        ->assertSee('5.60')
        ->assertDontSee('Castro Ana')
        ->assertDontSee('4.00');
});

it('does not include a blank insumo in the student gradebook average', function () {
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Naranjo');
    matricularAlumnoLibreta($escenario['aula'], $alumno);
    ['detalle' => $detalle] = asignarTipoInsumoLibreta($escenario);
    actividadLibreta($escenario, $detalle, $alumno, 'Tarea 1', '8.00');
    actividadLibretaSinNota($escenario, $detalle, 'Tarea en blanco');
    $cuenta = cuentaAlumnoDe($alumno, $escenario['establecimiento']);

    $this->actingAs($cuenta)
        ->get(route('notas.index'))
        ->assertSee('>8.00</a>', false)
        ->assertSee('5.60')
        ->assertDontSee('4.00');
});

it('lets a parent see the grades of a single linked child', function () {
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Espinoza');
    matricularAlumnoLibreta($escenario['aula'], $alumno);
    ['detalle' => $detalle] = asignarTipoInsumoLibreta($escenario);
    actividadLibreta($escenario, $detalle, $alumno, 'Tarea 1', '10.00');
    $padre = cuentaPadreDe($escenario['establecimiento'], $alumno);

    $this->actingAs($padre)
        ->get(route('notas.index'))
        ->assertOk()
        ->assertSee('Espinoza Ana')
        ->assertSee('>10.00</a>', false)
        ->assertSee('7.00')
        ->assertDontSee('Selecciona el hijo cuyas notas quieres ver')
        ->assertDontSee('Cambiar de hijo');
});

it('shows the teacher observation in the parent insumos detail', function () {
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Cedeño');
    matricularAlumnoLibreta($escenario['aula'], $alumno);
    ['detalle' => $detalle] = asignarTipoInsumoLibreta($escenario);
    $actividad = actividadLibreta($escenario, $detalle, $alumno, 'Tarea 1', '8.00');
    $actividad->calificaciones()->where('alumno_id', $alumno->id)->update([
        'observacion' => 'La nota de 8 es debido a la presentación del trabajo.',
    ]);
    $padre = cuentaPadreDe($escenario['establecimiento'], $alumno);

    $this->actingAs($padre)
        ->get(route('notas.index'))
        ->assertOk()
        ->assertSee('La nota de 8 es debido a la presentación del trabajo.')
        ->assertSee('Observación');
});

it('lets a parent open exams and projects with the grade and observation', function () {
    $escenario = escenarioLibreta([
        'porcentaje_insumos' => '70.00',
        'porcentaje_examen' => '20.00',
        'porcentaje_proyecto' => '10.00',
    ]);
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Mora');
    matricularAlumnoLibreta($escenario['aula'], $alumno);
    ['detalle' => $detalle] = asignarTipoInsumoLibreta($escenario);
    actividadLibreta($escenario, $detalle, $alumno, 'Tarea 1', '8.00');
    $examen = EstablecimientoCierreActividad::factory()->create([
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'tipo' => TipoCierreEvaluacion::Examen,
        'empleado_id' => $escenario['empleado']->id,
        'nombre' => 'Examen primer quimestre',
    ]);
    $examen->calificaciones()->create([
        'alumno_id' => $alumno->id,
        'nota' => '6.00',
        'observacion' => 'La nota de 6 es debido a la mala presentación de la tarea e impuntualidad.',
    ]);
    $proyecto = EstablecimientoCierreActividad::factory()->create([
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'tipo' => TipoCierreEvaluacion::Proyecto,
        'empleado_id' => $escenario['empleado']->id,
        'nombre' => 'Proyecto del quimestre',
    ]);
    $proyecto->calificaciones()->create([
        'alumno_id' => $alumno->id,
        'nota' => '9.00',
        'observacion' => 'El proyecto cumple el objetivo pedido.',
    ]);
    $padre = cuentaPadreDe($escenario['establecimiento'], $alumno);

    $this->actingAs($padre)
        ->get(route('notas.index'))
        ->assertOk()
        ->assertSee('>6.00</a>', false)
        ->assertSee('>9.00</a>', false)
        ->assertSee('Examen primer quimestre')
        ->assertSee('Proyecto del quimestre')
        ->assertSee('La nota de 6 es debido a la mala presentación de la tarea e impuntualidad.')
        ->assertSee('El proyecto cumple el objetivo pedido.');
});

it('does not include a blank insumo in the parent gradebook average', function () {
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Paredes');
    matricularAlumnoLibreta($escenario['aula'], $alumno);
    ['detalles' => $detalles] = asignarTipoInsumoLibreta($escenario, [
        ['nombre' => 'Tarea', 'porcentaje' => '50.00'],
        ['nombre' => 'Lección', 'porcentaje' => '50.00'],
    ]);
    actividadLibreta($escenario, $detalles[0], $alumno, 'Tarea 1', '10.00');
    actividadLibretaSinNota($escenario, $detalles[1], 'Lección sin nota', $alumno, '');
    $padre = cuentaPadreDe($escenario['establecimiento'], $alumno);

    $this->actingAs($padre)
        ->get(route('notas.index'))
        ->assertSee('>10.00</a>', false)
        ->assertSee('7.00')
        ->assertDontSee('5.00')
        ->assertDontSee('3.50');
});

it('lets a parent choose among several children', function () {
    $escenario = escenarioLibreta();
    $primero = alumnoDelEstablecimiento($escenario['establecimiento'], 'Aldaz');
    $segundo = alumnoDelEstablecimiento($escenario['establecimiento'], 'Benítez');
    matricularAlumnoLibreta($escenario['aula'], $primero);
    matricularAlumnoLibreta($escenario['aula'], $segundo);
    ['detalle' => $detalle] = asignarTipoInsumoLibreta($escenario);
    actividadLibreta($escenario, $detalle, $primero, 'Tarea 1', '9.00');
    actividadLibreta($escenario, $detalle, $segundo, 'Tarea 2', '6.00');
    $padre = cuentaPadreDe($escenario['establecimiento'], $primero, $segundo);

    $this->actingAs($padre)
        ->get(route('notas.index'))
        ->assertOk()
        ->assertSee('Selecciona el hijo cuyas notas quieres ver')
        ->assertSee('Aldaz Ana')
        ->assertSee('Benítez Ana')
        ->assertSee('Ver notas')
        ->assertSee(route('notas.index', ['alumno_id' => $primero->id]), false)
        ->assertSee(route('notas.index', ['alumno_id' => $segundo->id]), false)
        ->assertDontSee('>9.00</a>', false)
        ->assertDontSee('>6.00</a>', false);

    $this->actingAs($padre)
        ->get(route('notas.index', ['alumno_id' => $primero->id]))
        ->assertOk()
        ->assertSee('Cambiar de hijo')
        ->assertSee('Consultando')
        ->assertSee('>9.00</a>', false)
        ->assertDontSee('>6.00</a>', false);

    $this->actingAs($padre)
        ->get(route('notas.index', ['alumno_id' => $segundo->id]))
        ->assertOk()
        ->assertSee('>6.00</a>', false)
        ->assertDontSee('>9.00</a>', false);
});

it('does not show another student when a parent asks for a child that is not theirs', function () {
    $escenario = escenarioLibreta();
    $propio = alumnoDelEstablecimiento($escenario['establecimiento'], 'Mora');
    $ajeno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Paz');
    matricularAlumnoLibreta($escenario['aula'], $ajeno);
    $padre = cuentaPadreDe($escenario['establecimiento'], $propio);

    $this->actingAs($padre)
        ->get(route('notas.index', ['alumno_id' => $ajeno->id]))
        ->assertNotFound();
});

it('does not show another student when a student asks for a classmate', function () {
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Vega');
    $companero = alumnoDelEstablecimiento($escenario['establecimiento'], 'Luna');
    matricularAlumnoLibreta($escenario['aula'], $companero);
    $cuenta = cuentaAlumnoDe($alumno, $escenario['establecimiento']);

    $this->actingAs($cuenta)
        ->get(route('notas.index', ['alumno_id' => $companero->id]))
        ->assertNotFound();
});

it('does not show a child from another school to a parent', function () {
    $escenario = escenarioLibreta();
    $ajeno = escenarioLibreta(['grado' => '9no Básica']);
    $hijo = alumnoDelEstablecimiento($escenario['establecimiento'], 'Salas');
    $otro = alumnoDelEstablecimiento($ajeno['establecimiento'], 'Torres');
    matricularAlumnoLibreta($ajeno['aula'], $otro);
    $padre = cuentaPadreDe($escenario['establecimiento'], $hijo);

    $this->actingAs($padre)
        ->get(route('notas.index', ['alumno_id' => $otro->id]))
        ->assertNotFound();
});

it('explains when the student has no active enrollment', function () {
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Naranjo');
    $cuenta = cuentaAlumnoDe($alumno, $escenario['establecimiento']);

    $this->actingAs($cuenta)
        ->get(route('notas.index'))
        ->assertOk()
        ->assertSee('Naranjo Ana no tiene una matrícula en un periodo activo.');
});

it('escapes a dangerous student name on the family gradebook', function () {
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], '<script>alert(1)</script>');
    matricularAlumnoLibreta($escenario['aula'], $alumno);
    $padre = cuentaPadreDe($escenario['establecimiento'], $alumno);

    $this->actingAs($padre)
        ->get(route('notas.index'))
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

it('shows the grades link to parents and students', function () {
    $this->seed(NavigationSeeder::class);
    $establecimiento = Establecimiento::factory()->create();
    $alumno = alumnoDelEstablecimiento($establecimiento, 'Herrera');
    $padre = cuentaPadreDe($establecimiento, $alumno);
    $cuentaAlumno = cuentaAlumnoDe($alumno, $establecimiento);

    $this->actingAs($padre)
        ->get(route('dashboard'))
        ->assertSee('Notas')
        ->assertSee(route('notas.index'), false);

    $this->actingAs($cuentaAlumno)
        ->get(route('dashboard'))
        ->assertSee('Notas')
        ->assertSee(route('notas.index'), false);
});

it('lets a parent open the behavior recorded for the selected child', function () {
    $escenario = escenarioLibreta();
    $hijo = alumnoDelEstablecimiento($escenario['establecimiento'], 'Aldaz');
    $companero = alumnoDelEstablecimiento($escenario['establecimiento'], 'Benítez');
    matricularAlumnoLibreta($escenario['aula'], $hijo);
    matricularAlumnoLibreta($escenario['aula'], $companero);
    $padre = cuentaPadreDe($escenario['establecimiento'], $hijo);
    $equivalencia = Equivalencia::query()->create([
        'establecimiento_periodo_id' => $escenario['periodo']->id,
        'nombre' => 'Frecuencia',
        'uso' => UsoEquivalencia::Comportamiento,
        'activo' => true,
    ]);
    $detalle = EquivalenciaDetalle::query()->create([
        'equivalencia_id' => $equivalencia->id,
        'nombre' => 'Siempre',
        'valor' => 'A',
        'jerarquia' => 1,
        'activo' => true,
    ]);
    $criterio = Sys_CriterioComportamiento::factory()->create([
        'descripcion' => 'Empatía en el aula',
    ]);
    $ajeno = Sys_CriterioComportamiento::factory()->create([
        'descripcion' => 'Respeto ajeno',
    ]);
    EstablecimientoComportamiento::query()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'alumno_id' => $hijo->id,
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'criterio_comportamiento_id' => $criterio->id,
        'equivalencia_detalle_id' => $detalle->id,
        'observacion' => 'Participa en clase',
    ]);
    EstablecimientoComportamiento::query()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'alumno_id' => $companero->id,
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'criterio_comportamiento_id' => $ajeno->id,
        'equivalencia_detalle_id' => $detalle->id,
        'observacion' => 'Registro de otro estudiante',
    ]);

    $this->actingAs($padre)
        ->get(route('notas.comportamiento'))
        ->assertOk()
        ->assertSee('Comportamiento')
        ->assertSee('Aldaz Ana')
        ->assertSee('Primer quimestre')
        ->assertSee('Matemática')
        ->assertSee('Empatía en el aula')
        ->assertSee('A Siempre')
        ->assertSee('Participa en clase')
        ->assertDontSee('Respeto ajeno')
        ->assertDontSee('Registro de otro estudiante');

    $this->actingAs($padre)
        ->get(route('notas.comportamiento', ['alumno_id' => $companero->id]))
        ->assertNotFound();
});

it('lets a parent open the attendance recorded for the selected child', function () {
    $escenario = escenarioLibreta();
    $hijo = alumnoDelEstablecimiento($escenario['establecimiento'], 'Aldaz');
    $companero = alumnoDelEstablecimiento($escenario['establecimiento'], 'Benítez');
    matricularAlumnoLibreta($escenario['aula'], $hijo);
    matricularAlumnoLibreta($escenario['aula'], $companero);
    $padre = cuentaPadreDe($escenario['establecimiento'], $hijo);
    EstablecimientoAsistencia::query()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'alumno_id' => $hijo->id,
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'fecha' => '2026-10-01',
        'estado' => EstadoAsistencia::Falta,
    ]);
    EstablecimientoAsistencia::query()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'alumno_id' => $hijo->id,
        'establecimiento_aula_id' => $escenario['aula']->id,
        'fecha' => '2026-10-02',
        'estado' => EstadoAsistencia::Justificada,
        'justificacion' => MotivoJustificacionAsistencia::CertificadoMedico,
    ]);
    EstablecimientoAsistencia::query()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'alumno_id' => $companero->id,
        'establecimiento_aula_id' => $escenario['aula']->id,
        'fecha' => '2026-11-15',
        'estado' => EstadoAsistencia::Falta,
    ]);

    $this->actingAs($padre)
        ->get(route('notas.asistencia'))
        ->assertOk()
        ->assertSee('Asistencia')
        ->assertSee('Aldaz Ana')
        ->assertSee('01/10/2026')
        ->assertSee('Falta injustificada')
        ->assertSee('Matemática')
        ->assertSee('02/10/2026')
        ->assertSee('Falta justificada')
        ->assertSee('Jornada')
        ->assertSee('Certificado médico')
        ->assertSee('Faltas injustificadas')
        ->assertDontSee('15/11/2026');

    $this->actingAs($padre)
        ->get(route('notas.asistencia', ['alumno_id' => $companero->id]))
        ->assertNotFound();
});

it('filters a child attendance by unjustified absences, justified absences, or tardiness', function () {
    $escenario = escenarioLibreta();
    $hijo = alumnoDelEstablecimiento($escenario['establecimiento'], 'Aldaz');
    matricularAlumnoLibreta($escenario['aula'], $hijo);
    $padre = cuentaPadreDe($escenario['establecimiento'], $hijo);

    foreach ([
        ['2026-10-01', EstadoAsistencia::Falta, null],
        ['2026-10-02', EstadoAsistencia::Justificada, MotivoJustificacionAsistencia::CertificadoMedico],
        ['2026-10-03', EstadoAsistencia::Atraso, null],
        ['2026-10-04', EstadoAsistencia::Presente, null],
    ] as [$fecha, $estado, $justificacion]) {
        EstablecimientoAsistencia::query()->create([
            'establecimiento_id' => $escenario['establecimiento']->id,
            'alumno_id' => $hijo->id,
            'establecimiento_aula_id' => $escenario['aula']->id,
            'fecha' => $fecha,
            'estado' => $estado,
            'justificacion' => $justificacion,
        ]);
    }

    $this->actingAs($padre)
        ->get(route('notas.asistencia', ['estado' => 'falta']))
        ->assertOk()
        ->assertSee('Mostrando solo faltas injustificadas')
        ->assertSee('01/10/2026')
        ->assertSee('Ver todas')
        ->assertDontSee('02/10/2026')
        ->assertDontSee('03/10/2026')
        ->assertDontSee('04/10/2026');

    $this->actingAs($padre)
        ->get(route('notas.asistencia', ['estado' => 'justificada']))
        ->assertOk()
        ->assertSee('02/10/2026')
        ->assertSee('Certificado médico')
        ->assertDontSee('01/10/2026')
        ->assertDontSee('03/10/2026');

    $this->actingAs($padre)
        ->get(route('notas.asistencia', ['estado' => 'atraso']))
        ->assertOk()
        ->assertSee('03/10/2026')
        ->assertSee('Atraso')
        ->assertDontSee('01/10/2026')
        ->assertDontSee('04/10/2026');

    $this->actingAs($padre)
        ->get(route('notas.asistencia', ['estado' => 'presente']))
        ->assertOk()
        ->assertSee('01/10/2026')
        ->assertSee('04/10/2026')
        ->assertDontSee('Mostrando solo');
});

it('explains when the selected child has no behavior or attendance yet', function () {
    $escenario = escenarioLibreta();
    $hijo = alumnoDelEstablecimiento($escenario['establecimiento'], 'Aldaz');
    matricularAlumnoLibreta($escenario['aula'], $hijo);
    $padre = cuentaPadreDe($escenario['establecimiento'], $hijo);

    $this->actingAs($padre)
        ->get(route('notas.comportamiento'))
        ->assertOk()
        ->assertSee('Todavía no hay comportamiento registrado para este estudiante.');

    $this->actingAs($padre)
        ->get(route('notas.asistencia'))
        ->assertOk()
        ->assertSee('Todavía no hay asistencia registrada para este estudiante.');
});

it('forbids other roles from opening family behavior and attendance', function (User $user) {
    $this->actingAs($user)
        ->get(route('notas.comportamiento'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('notas.asistencia'))
        ->assertForbidden();
})->with([
    'administrator' => fn () => adminOf(Establecimiento::factory()->create()),
    'secretary' => fn () => secretariaOf(Establecimiento::factory()->create()),
    'teacher' => fn () => assignRole(User::factory()->create([
        'establecimiento_id' => Establecimiento::factory()->create()->id,
    ]), Role::Docente),
]);
