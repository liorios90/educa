<?php

use App\Enums\Role;
use App\Enums\UsoEquivalencia;
use App\Models\Equivalencia;
use App\Models\EquivalenciaDetalle;
use App\Models\Establecimiento;
use App\Models\EstablecimientoAsignatura;
use App\Models\EstablecimientoAula;
use App\Models\EstablecimientoComportamiento;
use App\Models\EstablecimientoGrado;
use App\Models\Sys_Asignatura;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('redirects guests to the login page', function () {
    $this->get(route('Admin.tablas-equivalencias.index'))
        ->assertRedirect(route('login'));
});

it('forbids a teacher from opening equivalence tables', function () {
    $docente = assignRole(User::factory()->create([
        'establecimiento_id' => Establecimiento::factory()->create()->id,
    ]), Role::Docente);

    $this->actingAs($docente)
        ->get(route('Admin.tablas-equivalencias.index'))
        ->assertForbidden();
});

it('keeps the description under each detail instead of as a column title', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $equivalencia = equivalenciaDe($periodo, ['nombre' => 'Cuantitativa Elemental']);
    EquivalenciaDetalle::query()->create([
        'equivalencia_id' => $equivalencia->id,
        'nombre' => 'Sobresaliente',
        'descripcion' => 'Domina los aprendizajes',
        'valor' => 'S',
        'minimo' => 9.01,
        'maximo' => 10,
        'activo' => true,
    ]);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->get(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->assertOk()
        ->assertDontSee('<th class="px-4 py-3">Descripción</th>', false)
        ->assertSee('Domina los aprendizajes')
        ->assertSeeInOrder(['Nombre', 'Valor', 'Mínimo', 'Máximo', 'Activo', 'Acciones'])
        ->assertSee("dispatch('open-modal', 'equivalencia-detalle-create')", false)
        ->assertSee('Agregar');
});

it('opens a modal to add a grade on a behavior table', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $equivalencia = equivalenciaDe($periodo, [
        'nombre' => 'Comportamiento',
        'uso' => UsoEquivalencia::Comportamiento,
    ]);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->get(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->assertOk()
        ->assertSee("dispatch('open-modal', 'equivalencia-detalle-create')", false)
        ->assertSee('Agregar')
        ->assertSee('Agregar calificación')
        ->assertSee('Guardar')
        ->assertSee('Exige observación')
        ->assertDontSee('<th class="px-4 py-3">Observación</th>', false)
        ->assertSee('Si la nota es negativa, hay que poner una observación que explique por qué se tiene esa nota.', false);
});

it('creates an equivalence detail with a numeric range', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $equivalencia = equivalenciaDe($periodo);
    $sesion = activeContextSession($oferta, $periodo);

    $this->actingAs($admin)
        ->withSession($sesion)
        ->from(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->post(route('Admin.tablas-equivalencias.detalles.store', $equivalencia), [
            'nombre' => 'A',
            'valor' => 'A',
            'minimo' => '9',
            'maximo' => '10',
            'activo' => '1',
        ])
        ->assertRedirect(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->assertSessionHas('status', 'equivalencia-detalle-created');

    $this->assertDatabaseHas('equivalencias_detalles', [
        'equivalencia_id' => $equivalencia->id,
        'nombre' => 'A',
        'valor' => 'A',
        'minimo' => 9,
        'maximo' => 10,
    ]);
});

it('redirects back when the minimum is greater than the maximum', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $equivalencia = equivalenciaDe($periodo);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->from(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->post(route('Admin.tablas-equivalencias.detalles.store', $equivalencia), [
            'nombre' => 'A',
            'valor' => 'A',
            'minimo' => '10',
            'maximo' => '9',
            'activo' => '1',
        ])
        ->assertRedirect(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->assertSessionHasErrorsIn('equivalencia-detalle-create', ['maximo' => 'El mínimo no puede ser mayor que el máximo.']);

    $this->assertDatabaseCount('equivalencias_detalles', 0);
});

it('returns a new subject table for the asignaturas screen', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->postJson(route('Admin.tablas-equivalencias.store'), [
            'nombre' => 'Escala de aula',
            'descripcion' => 'Letras del periodo',
            'uso' => 'asignatura',
            'activo' => true,
        ])
        ->assertOk()
        ->assertJsonPath('nombre', 'Escala de aula')
        ->assertJsonPath('descripcion', 'Letras del periodo')
        ->assertJsonPath('uso', 'asignatura')
        ->assertJsonPath('activo', true)
        ->assertJsonPath('visible', true)
        ->assertJsonPath('detalles', []);

    $this->assertDatabaseHas('equivalencias', [
        'nombre' => 'Escala de aula',
        'descripcion' => 'Letras del periodo',
        'uso' => 'asignatura',
        'activo' => true,
        'establecimiento_periodo_id' => $periodo->id,
    ]);
});

it('returns a saved range for the asignaturas screen', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $equivalencia = equivalenciaDe($periodo, ['nombre' => 'Escala de aula']);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->postJson(route('Admin.tablas-equivalencias.detalles.store', $equivalencia), [
            'nombre' => 'A',
            'valor' => 'DA',
            'minimo' => '9',
            'maximo' => '10',
            'activo' => true,
        ])
        ->assertOk()
        ->assertJsonPath('id', EquivalenciaDetalle::query()->where('equivalencia_id', $equivalencia->id)->value('id'))
        ->assertJsonPath('nombre', 'A')
        ->assertJsonPath('valor', 'DA')
        ->assertJsonPath('minimo', '9.00')
        ->assertJsonPath('maximo', '10.00');

    $this->assertDatabaseHas('equivalencias_detalles', [
        'equivalencia_id' => $equivalencia->id,
        'nombre' => 'A',
        'valor' => 'DA',
        'minimo' => 9,
        'maximo' => 10,
    ]);
});

it('rejects a range whose minimum is greater than its maximum from the asignaturas screen', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $equivalencia = equivalenciaDe($periodo);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->postJson(route('Admin.tablas-equivalencias.detalles.store', $equivalencia), [
            'nombre' => 'A',
            'valor' => 'DA',
            'minimo' => '10',
            'maximo' => '9',
            'activo' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['maximo' => 'El mínimo no puede ser mayor que el máximo.']);

    $this->assertDatabaseCount('equivalencias_detalles', 0);
});

it('rejects a detail without a name from the asignaturas screen', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $equivalencia = equivalenciaDe($periodo);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->postJson(route('Admin.tablas-equivalencias.detalles.store', $equivalencia), [
            'nombre' => '',
            'minimo' => '9',
            'maximo' => '10',
            'activo' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nombre' => 'Escribe el nombre del detalle.']);
});

it('rejects a table without a name from the asignaturas screen', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->postJson(route('Admin.tablas-equivalencias.store'), [
            'nombre' => '',
            'uso' => 'asignatura',
            'activo' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nombre' => 'The nombre field is required.']);

    $this->assertDatabaseCount('equivalencias', 0);
});

it('hides a behavior table from the asignaturas selector', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->postJson(route('Admin.tablas-equivalencias.store'), [
            'nombre' => 'Escala de conducta',
            'uso' => UsoEquivalencia::Comportamiento->value,
            'activo' => true,
        ])
        ->assertOk()
        ->assertJsonPath('visible', false)
        ->assertJsonPath('uso', 'comportamiento');
});

it('forbids a teacher from creating an equivalence table', function () {
    $docente = assignRole(User::factory()->create([
        'establecimiento_id' => Establecimiento::factory()->create()->id,
    ]), Role::Docente);

    $this->actingAs($docente)
        ->postJson(route('Admin.tablas-equivalencias.store'), [
            'nombre' => 'Escala de aula',
            'uso' => 'asignatura',
            'activo' => true,
        ])
        ->assertForbidden();
});

it('keeps equivalence tables scoped to the active period', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $otroPeriodo = periodoActivoDe($oferta, ['nombre' => 'Periodo anterior', 'activo' => false]);
    $sesion = activeContextSession($oferta, $periodo);

    $this->actingAs($admin)
        ->withSession($sesion)
        ->post(route('Admin.tablas-equivalencias.store'), [
            'nombre' => 'Tabla del periodo activo',
            'descripcion' => 'MINEDUC',
            'uso' => 'asignatura',
            'activo' => '1',
        ])
        ->assertRedirect(route('Admin.tablas-equivalencias.index'));

    $this->assertDatabaseHas('equivalencias', [
        'nombre' => 'Tabla del periodo activo',
        'establecimiento_periodo_id' => $periodo->id,
    ]);

    $ajena = equivalenciaDe($otroPeriodo, ['nombre' => 'Tabla del periodo anterior']);

    $this->actingAs($admin)
        ->withSession($sesion)
        ->get(route('Admin.tablas-equivalencias.index'))
        ->assertOk()
        ->assertSee('Tabla del periodo activo')
        ->assertSee($periodo->nombre)
        ->assertDontSee('Tabla del periodo anterior');

    $this->actingAs($admin)
        ->withSession($sesion)
        ->get(route('Admin.tablas-equivalencias.edit', $ajena))
        ->assertNotFound();
});

it('creates the reglamento behavior scale once for the active period', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->post(route('Admin.tablas-equivalencias.comportamiento.store'))
        ->assertRedirect();

    $escala = Equivalencia::query()->where('uso', UsoEquivalencia::Comportamiento)->first();

    expect($escala)->not->toBeNull()
        ->and($escala->detalles)->toHaveCount(4)
        ->and($escala->detalles->firstWhere('valor', 'O')?->exige_observacion)->toBeTrue()
        ->and($escala->detalles->firstWhere('valor', 'S')?->exige_observacion)->toBeFalse()
        ->and($escala->detalles->firstWhere('valor', 'S')?->jerarquia)->toBe(4)
        ->and($escala->detalles->firstWhere('nombre', 'Siempre'))->not->toBeNull()
        ->and($escala->detalles->firstWhere('valor', 'N')?->jerarquia)->toBe(1);

    $this->post(route('Admin.tablas-equivalencias.comportamiento.store'))
        ->assertRedirect(route('Admin.tablas-equivalencias.detalles.index', $escala));

    expect(Equivalencia::query()->where('uso', UsoEquivalencia::Comportamiento)->count())->toBe(1);
});

it('stores a behavior letter without a numeric range', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $equivalencia = equivalenciaDe($periodo, [
        'nombre' => 'Escala institucional',
        'uso' => UsoEquivalencia::Comportamiento,
    ]);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->from(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->post(route('Admin.tablas-equivalencias.detalles.store', $equivalencia), [
            'nombre' => 'Muy bueno',
            'descripcion' => 'Cumple de forma destacada los indicadores de la asignatura.',
            'valor' => 'MB',
            'jerarquia' => '6',
            'exige_observacion' => '1',
            'activo' => '1',
        ])
        ->assertRedirect(route('Admin.tablas-equivalencias.detalles.index', $equivalencia));

    $this->assertDatabaseHas('equivalencias_detalles', [
        'equivalencia_id' => $equivalencia->id,
        'valor' => 'MB',
        'jerarquia' => 6,
        'exige_observacion' => true,
        'minimo' => null,
        'maximo' => null,
    ]);
});

it('rejects a behavior letter without a code', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $equivalencia = equivalenciaDe($periodo, ['uso' => UsoEquivalencia::Comportamiento]);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->from(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->post(route('Admin.tablas-equivalencias.detalles.store', $equivalencia), [
            'nombre' => 'Muy bueno',
            'exige_observacion' => '0',
            'activo' => '1',
        ])
        ->assertRedirect(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->assertSessionHasErrorsIn('equivalencia-detalle-create', ['valor' => 'Escribe el código de la calificación.']);
});

it('rejects a behavior grade without a hierarchical value', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $equivalencia = equivalenciaDe($periodo, ['uso' => UsoEquivalencia::Comportamiento]);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->from(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->post(route('Admin.tablas-equivalencias.detalles.store', $equivalencia), [
            'nombre' => 'Muy bueno',
            'descripcion' => 'Cumple los indicadores.',
            'valor' => 'MB',
            'exige_observacion' => '0',
            'activo' => '1',
        ])
        ->assertRedirect(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->assertSessionHasErrorsIn('equivalencia-detalle-create', ['jerarquia' => 'Escribe el valor jerárquico. El más alto corresponde al mejor cumplimiento.']);
});

it('rejects two behavior grades with the same hierarchical value', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $equivalencia = equivalenciaDe($periodo, ['uso' => UsoEquivalencia::Comportamiento]);
    EquivalenciaDetalle::query()->create([
        'equivalencia_id' => $equivalencia->id,
        'nombre' => 'Satisfactorio',
        'descripcion' => 'Cumple los indicadores.',
        'valor' => 'B',
        'jerarquia' => 4,
        'activo' => true,
        'exige_observacion' => false,
    ]);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->from(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->post(route('Admin.tablas-equivalencias.detalles.store', $equivalencia), [
            'nombre' => 'Otro satisfactorio',
            'descripcion' => 'También cumple los indicadores.',
            'valor' => 'B2',
            'jerarquia' => '4',
            'exige_observacion' => '0',
            'activo' => '1',
        ])
        ->assertRedirect(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->assertSessionHasErrorsIn('equivalencia-detalle-create', ['jerarquia' => 'Ese valor jerárquico ya está en la tabla.']);
});

it('rejects a second behavior table in the same period', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    equivalenciaDe($periodo, ['uso' => UsoEquivalencia::Comportamiento, 'nombre' => 'Comportamiento']);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->from(route('Admin.tablas-equivalencias.index'))
        ->post(route('Admin.tablas-equivalencias.store'), [
            'nombre' => 'Otra escala',
            'uso' => 'comportamiento',
            'activo' => '1',
        ])
        ->assertRedirect(route('Admin.tablas-equivalencias.index'))
        ->assertSessionHasErrors(['uso' => 'Este periodo ya tiene una tabla de comportamiento.']);
});

it('hides subject assignment for a behavior table', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $equivalencia = equivalenciaDe($periodo, ['uso' => UsoEquivalencia::Comportamiento]);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->get(route('Admin.tablas-equivalencias.asignaturas.index', $equivalencia))
        ->assertNotFound();
});

it('keeps a behavior letter that students already received', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $equivalencia = equivalenciaDe($periodo, ['uso' => UsoEquivalencia::Comportamiento]);
    $detalle = EquivalenciaDetalle::query()->create([
        'equivalencia_id' => $equivalencia->id,
        'nombre' => 'Satisfactorio',
        'valor' => 'B',
        'activo' => true,
        'exige_observacion' => false,
    ]);
    EstablecimientoComportamiento::factory()->create([
        'equivalencia_detalle_id' => $detalle->id,
    ]);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->from(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->delete(route('Admin.tablas-equivalencias.detalles.destroy', [$equivalencia, $detalle]))
        ->assertRedirect(route('Admin.tablas-equivalencias.detalles.index', $equivalencia))
        ->assertSessionHasErrors([
            'detalle' => 'Esta calificación ya fue usada en un aula. Desactívala en lugar de eliminarla.',
        ]);

    $this->assertModelExists($detalle);
});

it('moves a selected classroom subject to another equivalence table', function () {
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    $periodo = periodoActivoDe($oferta);
    $estructura = catalogoEstructura();
    $establecimientoGrado = EstablecimientoGrado::factory()->create([
        'establecimiento_id' => $establecimiento->id,
        'establecimiento_modalidad_jornada_id' => $oferta->id,
        'subnivel_id' => $estructura['subnivel']->id,
        'grado_id' => $estructura['grado']->id,
    ]);
    $aula = EstablecimientoAula::factory()->create([
        'establecimiento_id' => $establecimiento->id,
        'establecimiento_modalidad_jornada_id' => $oferta->id,
        'establecimiento_periodo_id' => $periodo->id,
        'establecimiento_grado_id' => $establecimientoGrado->id,
        'paralelo' => 'A',
    ]);
    $asignatura = EstablecimientoAsignatura::factory()->create([
        'establecimiento_id' => $establecimiento->id,
        'establecimiento_modalidad_jornada_id' => $oferta->id,
        'grado_id' => $estructura['grado']->id,
        'asignatura_id' => Sys_Asignatura::factory()->create()->id,
        'tipo_calificacion' => 'cuantitativa',
    ]);
    $tablaActual = equivalenciaDe($periodo, ['nombre' => 'Tabla familias']);
    $tablaDestino = equivalenciaDe($periodo, ['nombre' => 'Tabla ministerio']);
    $key = $aula->id.':'.$asignatura->id;
    DB::table('establecimiento_aula_asignatura_equivalencias')->insert([
        'establecimiento_aula_id' => $aula->id,
        'establecimiento_asignatura_id' => $asignatura->id,
        'equivalencia_id' => $tablaActual->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->get(route('Admin.tablas-equivalencias.asignaturas.index', $tablaActual))
        ->assertOk()
        ->assertSee('Cambiar a otra tabla')
        ->assertSee('Tabla ministerio');

    $redirectUrl = route('Admin.tablas-equivalencias.asignaturas.index', [
        'equivalencia' => $tablaActual,
        'nivel_id' => $estructura['nivel']->id,
        'subnivel_id' => $estructura['subnivel']->id,
        'grado' => $establecimientoGrado->id,
    ]);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->put(route('Admin.tablas-equivalencias.asignaturas.update', $tablaActual), [
            'establecimiento_grado_id' => $establecimientoGrado->id,
            'nivel_id' => $estructura['nivel']->id,
            'subnivel_id' => $estructura['subnivel']->id,
            'mover' => $key,
            'destinos' => [$key => $tablaDestino->id],
        ])
        ->assertRedirect($redirectUrl)
        ->assertSessionHas('status', 'equivalencia-asignatura-moved');

    $this->assertDatabaseHas('establecimiento_aula_asignatura_equivalencias', [
        'establecimiento_aula_id' => $aula->id,
        'establecimiento_asignatura_id' => $asignatura->id,
        'equivalencia_id' => $tablaDestino->id,
    ]);
    $this->assertDatabaseMissing('establecimiento_aula_asignatura_equivalencias', [
        'establecimiento_aula_id' => $aula->id,
        'establecimiento_asignatura_id' => $asignatura->id,
        'equivalencia_id' => $tablaActual->id,
    ]);

    $this->actingAs($admin)
        ->withSession(activeContextSession($oferta, $periodo))
        ->get($redirectUrl)
        ->assertOk()
        ->assertSee('value="'.$estructura['nivel']->id.'" selected', false)
        ->assertSee('value="'.$estructura['subnivel']->id.'" data-nivel="'.$estructura['nivel']->id.'" selected', false)
        ->assertDontSee('value="'.$key.'" checked', false);
});
