<?php

use App\Enums\Role;
use App\Models\Empleado;
use App\Models\Establecimiento;
use App\Models\EstablecimientoAsignatura;
use App\Models\EstablecimientoAula;
use App\Models\EstablecimientoAulaDocente;
use App\Models\EstablecimientoGrado;
use App\Models\EstablecimientoPeriodoCiclo;
use App\Models\HorarioClase;
use App\Models\NavigationItem;
use App\Models\Persona;
use App\Models\Sys_Asignatura;
use App\Models\User;

it('distinguishes each classroom when the teacher has the same subject in several grades', function () {
    $establecimiento = Establecimiento::factory()->create();
    $docente = assignRole(User::factory()->create([
        'establecimiento_id' => $establecimiento->id,
    ]), Role::Docente);
    $persona = Persona::factory()->create([
        'user_id' => $docente->id,
        'establecimiento_id' => $establecimiento->id,
        'nombres' => 'Ricardo',
        'apellidos' => 'Ortiz',
    ]);
    $empleado = Empleado::factory()->for($persona)->create();
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $aulas = [];

    foreach (['8vo Básica', '9no Básica'] as $nombreGrado) {
        ['grado' => $catalogo] = catalogoEstructura([
            'nivel' => 'Nivel '.$nombreGrado.' '.fake()->unique()->numerify('####'),
            'subnivel' => 'Subnivel '.$nombreGrado.' '.fake()->unique()->numerify('####'),
            'grado' => $nombreGrado,
        ]);
        $grado = EstablecimientoGrado::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'subnivel_id' => $catalogo->subnivel_id,
            'grado_id' => $catalogo->id,
            'nombre' => $nombreGrado,
        ]);
        $aula = EstablecimientoAula::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'establecimiento_periodo_id' => $periodo->id,
            'establecimiento_grado_id' => $grado->id,
            'paralelo' => 'A',
        ]);
        $malla = EstablecimientoAsignatura::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'grado_id' => $catalogo->id,
            'asignatura_id' => Sys_Asignatura::factory()->create(['nombre' => 'Educación Física'])->id,
        ]);
        EstablecimientoAulaDocente::factory()->create([
            'establecimiento_aula_id' => $aula->id,
            'establecimiento_asignatura_id' => $malla->id,
            'empleado_id' => $empleado->id,
        ]);
        $aulas[] = [$aula, $malla];
    }

    HorarioClase::query()->create([
        'establecimiento_aula_id' => $aulas[0][0]->id,
        'establecimiento_asignatura_id' => $aulas[0][1]->id,
        'dia_semana' => 1,
        'hora_inicio' => '07:00:00',
        'hora_fin' => '07:45:00',
    ]);
    HorarioClase::query()->create([
        'establecimiento_aula_id' => $aulas[1][0]->id,
        'establecimiento_asignatura_id' => $aulas[1][1]->id,
        'dia_semana' => 2,
        'hora_inicio' => '07:00:00',
        'hora_fin' => '07:45:00',
    ]);
    $insumos = NavigationItem::factory()->group()->create(['label' => 'Insumos']);
    $insumos->roles()->sync($docente->roles->pluck('id'));

    $respuesta = $this->actingAs($docente)
        ->get(route('Docente.horarios'));

    $respuesta
        ->assertSee('Educación Física')
        ->assertDontSee('rounded-full border px-3 py-1 text-sm font-bold', false)
        ->assertSeeInOrder([
            'border-sky-300 bg-sky-50 text-sky-950 ring-sky-100',
            'text-sm font-bold leading-tight">8vo Básica A',
            'border-emerald-300 bg-emerald-50 text-emerald-950 ring-emerald-100',
            'text-sm font-bold leading-tight">9no Básica A',
        ], false);
    expect($respuesta->getContent())
        ->toContain(e(route('navigation.hub', [
            'navigationItem' => $insumos,
            'aula' => $aulas[0][0]->id,
            'asignatura' => $aulas[0][1]->id,
        ])))
        ->toContain(e(route('navigation.hub', [
            'navigationItem' => $insumos,
            'aula' => $aulas[1][0]->id,
            'asignatura' => $aulas[1][1]->id,
        ])));

    $this->actingAs($docente)
        ->get(route('navigation.hub', $insumos))
        ->assertSee('Insumos');
});

it('preselects the clicked class in every insumos option and still allows another selection', function () {
    $establecimiento = Establecimiento::factory()->create();
    $docente = assignRole(User::factory()->create([
        'establecimiento_id' => $establecimiento->id,
    ]), Role::Docente);
    $persona = Persona::factory()->create([
        'user_id' => $docente->id,
        'establecimiento_id' => $establecimiento->id,
    ]);
    $empleado = Empleado::factory()->for($persona)->create();
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta, ['numero_parciales' => 2]);
    $ciclo = EstablecimientoPeriodoCiclo::factory()->create([
        'establecimiento_periodo_id' => $periodo->id,
        'orden' => 1,
        'nombre' => 'Primer quimestre',
    ]);
    $aulas = [];

    foreach (['8vo Básica', '9no Básica'] as $nombreGrado) {
        ['grado' => $catalogo] = catalogoEstructura([
            'nivel' => 'Nivel '.$nombreGrado.' '.fake()->unique()->numerify('####'),
            'subnivel' => 'Subnivel '.$nombreGrado.' '.fake()->unique()->numerify('####'),
            'grado' => $nombreGrado,
        ]);
        $grado = EstablecimientoGrado::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'subnivel_id' => $catalogo->subnivel_id,
            'grado_id' => $catalogo->id,
            'nombre' => $nombreGrado,
        ]);
        $aula = EstablecimientoAula::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'establecimiento_periodo_id' => $periodo->id,
            'establecimiento_grado_id' => $grado->id,
            'paralelo' => 'A',
        ]);
        $malla = EstablecimientoAsignatura::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'grado_id' => $catalogo->id,
            'asignatura_id' => Sys_Asignatura::factory()->create(['nombre' => 'Educación Física'])->id,
        ]);
        EstablecimientoAulaDocente::factory()->create([
            'establecimiento_aula_id' => $aula->id,
            'establecimiento_asignatura_id' => $malla->id,
            'empleado_id' => $empleado->id,
        ]);
        $aulas[$nombreGrado] = [$aula, $malla];
    }

    $insumos = NavigationItem::factory()->group()->create(['label' => 'Insumos']);
    $insumos->roles()->sync($docente->roles->pluck('id'));
    [$octavo, $materiaOctavo] = $aulas['8vo Básica'];
    [$noveno, $materiaNoveno] = $aulas['9no Básica'];

    $this->actingAs($docente)
        ->get(route('navigation.hub', [
            'navigationItem' => $insumos,
            'aula' => $noveno->id,
            'asignatura' => $materiaNoveno->id,
        ]))
        ->assertRedirect(route('navigation.hub', $insumos));

    foreach ([
        'Docente.calificar.index',
        'Docente.calificar.editar',
        'Docente.tareas.index',
        'Docente.asistencia.index',
        'Docente.comportamiento.index',
        'Docente.destrezas.index',
    ] as $ruta) {
        $this->actingAs($docente)
            ->get(route($ruta))
            ->assertSee("aulaId: '{$noveno->id}'", false)
            ->assertSee("asignaturaId: '{$materiaNoveno->id}'", false)
            ->assertSee("cicloId: ''", false)
            ->assertSee('name="establecimiento_aula_id"', false)
            ->assertSee('name="establecimiento_asignatura_id"', false)
            ->assertSee('w-72', false);
    }

    $this->actingAs($docente)
        ->post(route('Docente.calificar.store'), [
            'establecimiento_aula_id' => $octavo->id,
            'establecimiento_asignatura_id' => $materiaOctavo->id,
            'establecimiento_periodo_ciclo_id' => $ciclo->id,
            'parcial_numero' => 1,
            'destino' => 'crear',
        ])
        ->assertRedirect(route('Docente.calificar.index'));

    foreach ([
        'Docente.calificar.index',
        'Docente.tareas.index',
        'Docente.asistencia.index',
        'Docente.comportamiento.index',
        'Docente.destrezas.index',
    ] as $ruta) {
        $this->actingAs($docente)
            ->get(route($ruta))
            ->assertSee("aulaId: '{$octavo->id}'", false)
            ->assertSee("asignaturaId: '{$materiaOctavo->id}'", false)
            ->assertSee("cicloId: '{$ciclo->id}'", false)
            ->assertSee("parcialId: '1'", false);
    }

    $this->actingAs($docente)
        ->get(route('navigation.hub', [
            'navigationItem' => $insumos,
            'aula' => $noveno->id,
            'asignatura' => $materiaNoveno->id,
        ]))
        ->assertRedirect(route('navigation.hub', $insumos));

    $this->actingAs($docente)
        ->get(route('Docente.calificar.index'))
        ->assertSee("aulaId: '{$noveno->id}'", false)
        ->assertSee("asignaturaId: '{$materiaNoveno->id}'", false)
        ->assertSee("cicloId: '{$ciclo->id}'", false)
        ->assertSee("parcialId: '1'", false);
});
