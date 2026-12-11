<?php

use App\Enums\BaseInforme;
use App\Enums\Role;
use App\Enums\TipoCierreEvaluacion;
use App\Models\Establecimiento;
use App\Models\EstablecimientoCierreActividad;
use App\Models\InformeDiseno;
use App\Models\User;
use App\Reports\CatalogoInforme;

/**
 * @param  array<string, mixed>  $escenario
 * @param  array<string, array<string, mixed>>  $cambios
 */
function informeActivoDe(array $escenario, BaseInforme $base, array $cambios = []): InformeDiseno
{
    $bloques = app(CatalogoInforme::class)->presentar($base, null);

    foreach ($bloques as &$bloque) {
        foreach ($bloque['campos'] as &$campo) {
            foreach ($cambios[$campo['clave']] ?? [] as $propiedad => $valor) {
                $campo[$propiedad] = $valor;
            }
        }
    }
    unset($bloque, $campo);

    return InformeDiseno::factory()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'nombre' => 'Copia '.$base->label(),
        'base' => $base,
        'activo' => true,
        'bloques' => app(CatalogoInforme::class)->aplicar($base, $bloques),
    ]);
}

it('redirects guests to login', function () {
    $this->get(route('Admin.informes.index'))
        ->assertRedirect(route('login'));
});

it('forbids secretaries from designing informes', function () {
    $user = secretariaOf(Establecimiento::factory()->create());

    $this->actingAs($user)
        ->get(route('Admin.informes.index'))
        ->assertForbidden();
});

it('forbids an administrator without a school', function () {
    $user = assignRole(User::factory()->create(), Role::Admin);

    $this->actingAs($user)
        ->get(route('Admin.informes.index'))
        ->assertForbidden();
});

it('shows the four existing reports and a grid preview', function () {
    $admin = adminOf(Establecimiento::factory()->create());

    $this->actingAs($admin)
        ->get(route('Admin.informes.create'))
        ->assertSee('Libreta parcial')
        ->assertSee('Libreta quimestral')
        ->assertSee('Certificado de promoción')
        ->assertSee('Libreta final')
        ->assertSee('García Pérez Ana')
        ->assertSee('sm:grid-cols-2')
        ->assertSee('sm:grid-cols-3')
        ->assertSee('Cuadrícula de ')
        ->assertSee('Activo. Si está marcado, Secretaría lo ve en Reportes.');
});

it('saves a named copy of each existing report', function (BaseInforme $base, string $presente, string $ausente) {
    $admin = adminOf(Establecimiento::factory()->create());
    $bloques = app(CatalogoInforme::class)->presentar($base, null);

    $this->actingAs($admin)
        ->post(route('Admin.informes.store'), [
            'nombre' => 'Copia '.$base->label(),
            'base' => $base->value,
            'bloques' => json_encode($bloques),
        ])
        ->assertRedirect(route('Admin.informes.index'));

    $diseno = InformeDiseno::query()->where('nombre', 'Copia '.$base->label())->first();
    $claves = collect($diseno?->bloques)->flatMap(
        fn (array $bloque): array => collect($bloque['campos'])->pluck('clave')->all(),
    );

    expect($diseno?->base)->toBe($base)
        ->and($claves->all())->toContain($presente)
        ->and($claves->all())->not->toContain($ausente);
})->with([
    'parcial' => [BaseInforme::LibretaParcial, 'parcial', 'promocion'],
    'quimestral' => [BaseInforme::LibretaQuimestral, 'ciclo', 'parcial'],
    'certificado' => [BaseInforme::CertificadoPromocion, 'promocion', 'atrasos'],
    'final' => [BaseInforme::LibretaFinal, 'examen_final', 'parcial'],
]);

it('hides, renames and reorders fields without keeping unknown ones', function () {
    $admin = adminOf(Establecimiento::factory()->create());
    $bloques = app(CatalogoInforme::class)->presentar(BaseInforme::LibretaParcial, null);

    foreach ($bloques as &$bloque) {
        if ($bloque['clave'] === 'estudiante') {
            foreach ($bloque['campos'] as &$campo) {
                if ($campo['clave'] === 'identificacion') {
                    $campo['titulo'] = 'Cédula';
                    $campo['visible'] = false;
                }
            }
        }

        if ($bloque['clave'] === 'calificaciones') {
            $columnas = collect($bloque['campos'])->keyBy('clave');
            $bloque['campos'] = [
                $columnas['cualitativa'],
                $columnas['asignatura'],
                $columnas['calificacion'],
                ['clave' => 'inyectado', 'titulo' => 'No permitido', 'visible' => true],
            ];
        }
    }
    unset($bloque, $campo);

    $bloques[] = ['clave' => 'bloque-inyectado', 'titulo' => 'No', 'visible' => true, 'campos' => []];

    $this->actingAs($admin)
        ->post(route('Admin.informes.store'), [
            'nombre' => 'Libreta de octavo',
            'base' => BaseInforme::LibretaParcial->value,
            'bloques' => json_encode($bloques),
        ])
        ->assertRedirect(route('Admin.informes.index'))
        ->assertSessionHas('status', 'informes-created');

    $diseno = InformeDiseno::query()->where('nombre', 'Libreta de octavo')->first();
    $calificaciones = collect($diseno?->bloques)->firstWhere('clave', 'calificaciones');
    $identificacion = collect(collect($diseno?->bloques)->firstWhere('clave', 'estudiante')['campos'])
        ->firstWhere('clave', 'identificacion');

    expect(collect($diseno?->bloques)->pluck('clave')->all())->not->toContain('bloque-inyectado')
        ->and(collect($calificaciones['campos'])->pluck('clave')->all())->toBe(['cualitativa', 'asignatura', 'calificacion'])
        ->and($identificacion['titulo'])->toBe('Cédula')
        ->and($identificacion['visible'])->toBeFalse();

    $this->actingAs($admin)
        ->get(route('Admin.informes.edit', $diseno))
        ->assertSee('Cédula')
        ->assertSee('Libreta de octavo')
        ->assertSee('sm:grid-cols-2');
});

it('rejects a duplicate name in the same school and allows it in another', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    InformeDiseno::factory()->create([
        'establecimiento_id' => $establecimiento->id,
        'user_id' => $admin->id,
        'nombre' => 'Libreta de octavo',
        'base' => BaseInforme::LibretaParcial,
        'bloques' => [],
    ]);
    $payload = [
        'nombre' => 'Libreta de octavo',
        'base' => BaseInforme::LibretaQuimestral->value,
        'bloques' => json_encode(app(CatalogoInforme::class)->presentar(BaseInforme::LibretaQuimestral, null)),
    ];

    $this->actingAs($admin)
        ->post(route('Admin.informes.store'), $payload)
        ->assertInvalid([
            'nombre' => 'Ya existe un reporte con ese nombre en el establecimiento.',
        ]);

    $otro = adminOf(Establecimiento::factory()->create());

    $this->actingAs($otro)
        ->post(route('Admin.informes.store'), $payload)
        ->assertRedirect(route('Admin.informes.index'));

    expect(InformeDiseno::query()->where('nombre', 'Libreta de octavo')->count())->toBe(2);
});

it('rejects a field without a title', function () {
    $admin = adminOf(Establecimiento::factory()->create());
    $bloques = app(CatalogoInforme::class)->presentar(BaseInforme::LibretaFinal, null);
    $bloques[0]['campos'][0]['titulo'] = '   ';

    $this->actingAs($admin)
        ->from(route('Admin.informes.create'))
        ->post(route('Admin.informes.store'), [
            'nombre' => 'Sin título',
            'base' => BaseInforme::LibretaFinal->value,
            'bloques' => json_encode($bloques),
        ])
        ->assertRedirect(route('Admin.informes.create'))
        ->assertInvalid([
            'bloques.0.campos.0.titulo' => 'Cada campo necesita un título.',
        ]);

    expect(InformeDiseno::query()->count())->toBe(0);
});

it('updates the saved design and keeps the original base', function () {
    $admin = adminOf(Establecimiento::factory()->create());
    $diseno = InformeDiseno::factory()->create([
        'establecimiento_id' => $admin->establecimiento_id,
        'user_id' => $admin->id,
        'nombre' => 'Libreta de octavo',
        'base' => BaseInforme::LibretaParcial,
        'bloques' => app(CatalogoInforme::class)->aplicar(BaseInforme::LibretaParcial, []),
    ]);
    $bloques = app(CatalogoInforme::class)->presentar(BaseInforme::LibretaParcial, $diseno->bloques);

    foreach ($bloques as &$bloque) {
        if ($bloque['clave'] === 'destrezas') {
            $bloque['titulo'] = 'Indicadores';
            $bloque['visible'] = false;
        }
    }
    unset($bloque);

    $this->actingAs($admin)
        ->put(route('Admin.informes.update', $diseno), [
            'nombre' => 'Libreta revisada',
            'base' => BaseInforme::LibretaFinal->value,
            'bloques' => json_encode($bloques),
        ])
        ->assertRedirect(route('Admin.informes.index'));

    $diseno->refresh();
    $destrezas = collect($diseno->bloques)->firstWhere('clave', 'destrezas');

    expect($diseno->nombre)->toBe('Libreta revisada')
        ->and($diseno->base)->toBe(BaseInforme::LibretaParcial)
        ->and($destrezas['titulo'])->toBe('Indicadores')
        ->and($destrezas['visible'])->toBeFalse();
});

it('hides an informe that belongs to another school', function () {
    $admin = adminOf(Establecimiento::factory()->create());
    $ajeno = InformeDiseno::factory()->create([
        'nombre' => 'Ajeno',
        'base' => BaseInforme::CertificadoPromocion,
    ]);

    $this->actingAs($admin)
        ->get(route('Admin.informes.index'))
        ->assertDontSee('Ajeno');

    $this->actingAs($admin)
        ->get(route('Admin.informes.edit', $ajeno))
        ->assertNotFound();

    $this->actingAs($admin)
        ->put(route('Admin.informes.update', $ajeno), [
            'nombre' => 'Tomado',
            'bloques' => json_encode(app(CatalogoInforme::class)->presentar(BaseInforme::CertificadoPromocion, null)),
        ])
        ->assertNotFound();

    $this->actingAs($admin)
        ->delete(route('Admin.informes.destroy', $ajeno))
        ->assertNotFound();

    expect($ajeno->fresh()?->nombre)->toBe('Ajeno');
});

it('deletes only the named informe', function () {
    $admin = adminOf(Establecimiento::factory()->create());
    $propio = InformeDiseno::factory()->create([
        'establecimiento_id' => $admin->establecimiento_id,
        'user_id' => $admin->id,
        'nombre' => 'Para borrar',
    ]);
    $otro = InformeDiseno::factory()->create([
        'establecimiento_id' => $admin->establecimiento_id,
        'user_id' => $admin->id,
        'nombre' => 'Se queda',
    ]);

    $this->actingAs($admin)
        ->delete(route('Admin.informes.destroy', $propio))
        ->assertRedirect(route('Admin.informes.index'));

    expect($propio->fresh())->toBeNull()
        ->and($otro->fresh())->not->toBeNull();
});

it('shows an active informe only to the secretary of that school', function () {
    $establecimiento = Establecimiento::factory()->create();
    $secretaria = secretariaOf($establecimiento);
    $ajena = secretariaOf(Establecimiento::factory()->create());
    $admin = adminOf($establecimiento);
    $activo = InformeDiseno::factory()->create([
        'establecimiento_id' => $establecimiento->id,
        'nombre' => 'Libreta de octavo',
        'base' => BaseInforme::LibretaParcial,
        'activo' => true,
    ]);
    InformeDiseno::factory()->create([
        'establecimiento_id' => $establecimiento->id,
        'nombre' => 'Borrador interno',
        'activo' => false,
    ]);

    $this->actingAs($secretaria)
        ->get(route('reports.index'))
        ->assertSee('Libreta de octavo')
        ->assertSee('Libreta parcial')
        ->assertDontSee('Borrador interno');

    $this->actingAs($secretaria)
        ->get(route('reports.informes.show', $activo))
        ->assertSee('Libreta de octavo')
        ->assertSee('Selecciona una oferta con un periodo activo para consultar las aulas.')
        ->assertDontSee('García Pérez Ana');

    $this->actingAs($secretaria)
        ->get(route('reports.informes.show', InformeDiseno::query()->where('nombre', 'Borrador interno')->first()))
        ->assertNotFound();

    $this->actingAs($ajena)
        ->get(route('reports.index'))
        ->assertDontSee('Libreta de octavo');

    $this->actingAs($ajena)
        ->get(route('reports.informes.show', $activo))
        ->assertNotFound();

    $this->actingAs($admin)
        ->get(route('reports.index'))
        ->assertDontSee('Libreta de octavo');
});

it('keeps an informe out of the secretary list until it is marked active', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $bloques = app(CatalogoInforme::class)->presentar(BaseInforme::LibretaFinal, null);

    $this->actingAs($admin)
        ->post(route('Admin.informes.store'), [
            'nombre' => 'Libreta publicada',
            'base' => BaseInforme::LibretaFinal->value,
            'activo' => '1',
            'bloques' => json_encode($bloques),
        ])
        ->assertRedirect(route('Admin.informes.index'));

    expect(InformeDiseno::query()->where('nombre', 'Libreta publicada')->first()?->activo)->toBeTrue();

    $this->actingAs($admin)
        ->get(route('Admin.informes.index'))
        ->assertSee('Libreta publicada')
        ->assertSee('Sí');
});

it('escapes the informe name in the list', function () {
    $admin = adminOf(Establecimiento::factory()->create());
    InformeDiseno::factory()->create([
        'establecimiento_id' => $admin->establecimiento_id,
        'user_id' => $admin->id,
        'nombre' => "<script>alert('xss')</script>",
    ]);

    $this->actingAs($admin)
        ->get(route('Admin.informes.index'))
        ->assertSee("<script>alert('xss')</script>")
        ->assertDontSee("<script>alert('xss')</script>", false);
});

it('asks for the same filters as the partial gradebook before showing grades', function () {
    $escenario = escenarioLibreta();
    $informe = informeActivoDe($escenario, BaseInforme::LibretaParcial);

    $this->actingAs($escenario['secretaria'])
        ->withSession(sesionLibreta($escenario))
        ->get(route('reports.informes.show', $informe))
        ->assertSee('Aula')
        ->assertSee('Quimestre')
        ->assertSee('Parcial')
        ->assertSee('8vo Básica A')
        ->assertSee('Primer quimestre')
        ->assertSee('name="parcial_numero"', false)
        ->assertDontSee('Matemática')
        ->assertDontSee('García Pérez Ana');
});

it('prints the real partial grade with the saved titles and hidden fields', function () {
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Herrera');
    $alumno->persona->update(['identificacion' => '1750000099']);
    matricularAlumnoLibreta($escenario['aula'], $alumno);
    ['detalle' => $detalle] = asignarTipoInsumoLibreta($escenario);
    actividadLibreta($escenario, $detalle, $alumno, 'Tarea 1', '8.00');
    $segundo = actividadLibreta($escenario, $detalle, $alumno, 'Tarea 2', '10.00');
    $segundo->update(['parcial_numero' => 2]);
    $informe = informeActivoDe($escenario, BaseInforme::LibretaParcial, [
        'identificacion' => ['visible' => false],
        'calificacion' => ['titulo' => 'Nota del parcial'],
    ]);

    $this->actingAs($escenario['secretaria'])
        ->withSession(sesionLibreta($escenario))
        ->get(route('reports.informes.show', [
            'informeDiseno' => $informe,
            'establecimiento_aula_id' => $escenario['aula']->id,
            'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
            'parcial_numero' => 1,
        ]))
        ->assertSee('Herrera Ana')
        ->assertSee('Matemática')
        ->assertSee('Nota del parcial')
        ->assertSee('8.00')
        ->assertSee('Alcanza los aprendizajes requeridos')
        ->assertSee($escenario['establecimiento']->nombre)
        ->assertSee('Las notas en blanco no entran al promedio.')
        ->assertDontSee('1750000099')
        ->assertDontSee('10.00')
        ->assertDontSee('García Pérez Ana')
        ->assertDontSee('Unidad Educativa Central');
});

it('rejects a classroom or partial that does not belong to the open period', function () {
    $escenario = escenarioLibreta();
    $ajeno = escenarioLibreta([
        'grado' => '9no Básica',
        'asignatura' => 'Ciencias Naturales',
    ]);
    $informe = informeActivoDe($escenario, BaseInforme::LibretaParcial);
    $sesion = [
        'acting' => $escenario['secretaria'],
        'session' => sesionLibreta($escenario),
    ];

    $this->actingAs($sesion['acting'])
        ->withSession($sesion['session'])
        ->get(route('reports.informes.show', [
            'informeDiseno' => $informe,
            'establecimiento_aula_id' => $ajeno['aula']->id,
            'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
            'parcial_numero' => 1,
        ]))
        ->assertNotFound();

    $this->actingAs($sesion['acting'])
        ->withSession($sesion['session'])
        ->get(route('reports.informes.show', [
            'informeDiseno' => $informe,
            'establecimiento_aula_id' => $escenario['aula']->id,
            'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
            'parcial_numero' => 9,
        ]))
        ->assertNotFound();
});

it('asks for the cycle and prints the quimestral average', function () {
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Castro');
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
        'nota' => '10.00',
    ]);
    $informe = informeActivoDe($escenario, BaseInforme::LibretaQuimestral);

    $this->actingAs($escenario['secretaria'])
        ->withSession(sesionLibreta($escenario))
        ->get(route('reports.informes.show', $informe))
        ->assertSee('name="establecimiento_periodo_ciclo_id"', false)
        ->assertDontSee('name="parcial_numero"', false);

    $this->actingAs($escenario['secretaria'])
        ->withSession(sesionLibreta($escenario))
        ->get(route('reports.informes.show', [
            'informeDiseno' => $informe,
            'establecimiento_aula_id' => $escenario['aula']->id,
            'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        ]))
        ->assertSee('Castro Ana')
        ->assertSee('8.60')
        ->assertSee('Alcanza los aprendizajes requeridos');
});

it('asks only for the classroom and prints the real final gradebook', function () {
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Herrera');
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
        'nota' => '10.00',
    ]);
    $examenFinal = EstablecimientoCierreActividad::factory()->create([
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'tipo' => TipoCierreEvaluacion::ExamenFinal,
        'empleado_id' => $escenario['empleado']->id,
        'nombre' => 'Examen final del periodo',
    ]);
    $examenFinal->calificaciones()->create([
        'alumno_id' => $alumno->id,
        'nota' => '9.00',
    ]);
    $informe = informeActivoDe($escenario, BaseInforme::LibretaFinal);

    $this->actingAs($escenario['secretaria'])
        ->withSession(sesionLibreta($escenario))
        ->get(route('reports.informes.show', [
            'informeDiseno' => $informe,
            'establecimiento_aula_id' => $escenario['aula']->id,
        ]))
        ->assertDontSee('name="establecimiento_periodo_ciclo_id"', false)
        ->assertDontSee('name="parcial_numero"', false)
        ->assertSee('Herrera Ana')
        ->assertSee('Primer quimestre')
        ->assertSee('Examen final')
        ->assertSee('8.60')
        ->assertSee('9.00')
        ->assertSee('8.68')
        ->assertDontSee('Proyecto final');
});

it('prints the real promotion certificate for the selected classroom', function () {
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Herrera');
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
        'nota' => '10.00',
    ]);
    $informe = informeActivoDe($escenario, BaseInforme::CertificadoPromocion);

    $this->actingAs($escenario['secretaria'])
        ->withSession(sesionLibreta($escenario))
        ->get(route('reports.informes.show', [
            'informeDiseno' => $informe,
            'establecimiento_aula_id' => $escenario['aula']->id,
        ]))
        ->assertDontSee('name="establecimiento_periodo_ciclo_id"', false)
        ->assertSee('Herrera Ana')
        ->assertSee('Art. 197')
        ->assertDontSee('cursó el grado durante el periodo lectivo');
});
