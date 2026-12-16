<?php

use App\Enums\ModoLibretaArea;
use App\Enums\Role;
use App\Enums\TipoAsignatura;
use App\Enums\TipoCalificacion;
use App\Enums\UsoEquivalencia;
use App\Models\EquivalenciaDetalle;
use App\Models\Establecimiento;
use App\Models\EstablecimientoAreaLibreta;
use App\Models\EstablecimientoAsignatura;
use App\Models\EstablecimientoAsignaturaPropia;
use App\Models\EstablecimientoAula;
use App\Models\EstablecimientoFiguraProfesional;
use App\Models\EstablecimientoGrado;
use App\Models\Sys_Area;
use App\Models\Sys_Asignatura;
use App\Models\Sys_Destreza;
use App\Models\Sys_IndicadorEvaluacion;
use App\Models\User;
use App\Services\SyncEstablecimientoAsignaturas;
use Database\Seeders\NavigationSeeder;

function catalogoAsignatura(array $estructura, array $nombres = []): Sys_Asignatura
{
    $area = Sys_Area::factory()->for($estructura['subnivel'], 'subnivel')->create([
        'nombre' => $nombres['area'] ?? 'Matemática',
        'es_tecnica' => $nombres['tecnica'] ?? false,
    ]);

    return Sys_Asignatura::factory()->for($area, 'area')->create([
        'nombre' => $nombres['asignatura'] ?? 'Matemática',
        'horas_semanales' => $nombres['horas'] ?? 5,
        'aparece_en_libreta' => $nombres['libreta'] ?? true,
    ]);
}

function gradoEnOferta(Establecimiento $establecimiento, $oferta, array $estructura): EstablecimientoGrado
{
    return EstablecimientoGrado::factory()->create([
        'establecimiento_id' => $establecimiento->id,
        'establecimiento_modalidad_jornada_id' => $oferta->id,
        'subnivel_id' => $estructura['subnivel']->id,
        'grado_id' => $estructura['grado']->id,
    ]);
}

describe('index', function () {
    it('opens the malla of the active jornada directly', function () {
        $establecimiento = Establecimiento::factory()->create(['nombre' => 'Unidad Educativa Andina']);
        $admin = adminOf($establecimiento);
        $matutina = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($matutina);

        $this->actingAs($admin)
            ->withSession(activeContextSession($matutina, $periodo))
            ->get(route('Admin.asignaturas'))
            ->assertRedirect(route('Admin.asignaturas.edit', $matutina));
    });

    it('links to estructura when the active jornada has no grados', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $matutina = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($matutina, ['nombre' => '2026-2027 Sierra']);

        $this->actingAs($admin)
            ->withSession(activeContextSession($matutina, $periodo))
            ->get(route('Admin.asignaturas'))
            ->assertRedirect(route('Admin.asignaturas.edit', $matutina));

        $this->actingAs($admin)
            ->withSession(activeContextSession($matutina, $periodo))
            ->get(route('Admin.asignaturas.edit', $matutina))
            ->assertOk()
            ->assertSee('organizado por áreas')
            ->assertSee(route('Admin.estructura.edit', $matutina), false)
            ->assertDontSee('Definir malla');
    });

    it('explains when the active oferta has no period', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $matutina = ofertaDe($establecimiento);
        ofertaDe($establecimiento, ['jornada' => 'Vespertina']);

        $this->actingAs($admin)
            ->withSession(activeOfertaSession($matutina))
            ->get(route('Admin.asignaturas'))
            ->assertOk()
            ->assertSee('No existe ningún periodo activo.')
            ->assertDontSee('Definir malla')
            ->assertDontSee('Vespertina');
    });

    it('explains when the establishment has no ofertas', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);

        $this->actingAs($admin)
            ->get(route('Admin.asignaturas'))
            ->assertOk()
            ->assertSee('Sistemas aún no ha asignado modalidades y jornadas a este establecimiento.')
            ->assertDontSee('Definir malla');
    });

    it('redirects administrators to choose an oferta when several exist and none is selected', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        ofertaDe($establecimiento, ['jornada' => 'Matutina']);
        ofertaDe($establecimiento, ['jornada' => 'Vespertina']);

        $this->actingAs($admin)
            ->get(route('Admin.asignaturas'))
            ->assertRedirect(route('oferta.select'));
    });

    it('forbids systems users from opening establishment asignaturas', function () {
        $user = assignRole(User::factory()->create(), Role::Sistemas);

        $this->actingAs($user)
            ->get(route('Admin.asignaturas'))
            ->assertForbidden();
    });

    it('redirects guests from establishment asignaturas to login', function () {
        $this->get(route('Admin.asignaturas'))
            ->assertRedirect(route('login'));
    });

    it('forbids administrators without an establishment', function () {
        $admin = assignRole(User::factory()->create(['establecimiento_id' => null]), Role::Admin);

        $this->actingAs($admin)
            ->get(route('Admin.asignaturas'))
            ->assertForbidden();
    });

    it('shows the asignaturas option to administrators', function () {
        $this->seed(NavigationSeeder::class);
        $admin = adminOf(Establecimiento::factory()->create());

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertSee('Asignaturas')
            ->assertSee(route('Admin.asignaturas'), false);
    });
});

describe('edit', function () {
    it('hides technical configuration for establishments that do not offer technical bachillerato', function () {
        $establecimiento = Establecimiento::factory()->create(['bachillerato_tecnico' => false]);
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($oferta);

        $this->actingAs($admin)
            ->withSession(activeContextSession($oferta, $periodo))
            ->get(route('Admin.asignaturas.edit', $oferta))
            ->assertOk()
            ->assertDontSee('Figuras profesionales del Bachillerato Técnico')
            ->assertDontSee('Áreas técnicas ofrecidas por este establecimiento');
    });

    it('shows technical configuration when the establishment offers technical bachillerato', function () {
        $establecimiento = Establecimiento::factory()->create(['bachillerato_tecnico' => true]);
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($oferta);
        $estructuraInicial = catalogoEstructura();
        $estructuraBachillerato = catalogoEstructura([
            'nivel' => 'Bachillerato',
            'subnivel' => 'Bachillerato General Unificado',
            'grado' => 'Primero de Bachillerato',
        ]);
        gradoEnOferta($establecimiento, $oferta, $estructuraInicial);
        gradoEnOferta($establecimiento, $oferta, $estructuraBachillerato);
        Sys_Area::factory()->for($estructuraBachillerato['subnivel'], 'subnivel')->create([
            'nombre' => 'Área técnica',
            'es_tecnica' => true,
        ]);

        $this->actingAs($admin)
            ->withSession(activeContextSession($oferta, $periodo))
            ->get(route('Admin.asignaturas.edit', $oferta))
            ->assertOk()
            ->assertSee('Figuras profesionales del Bachillerato Técnico')
            ->assertSee('Áreas técnicas ofrecidas por este establecimiento')
            ->assertSee('nivelBachilleratoId: '.$estructuraBachillerato['nivel']->id, false)
            ->assertSee('x-show="nivelEsBachillerato" x-cloak', false);
    });

    it('shows catalog areas and asignaturas of the grados offered by the jornada', function () {
        $establecimiento = Establecimiento::factory()->create(['nombre' => 'Unidad Educativa Andina']);
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura([
            'nivel' => 'Educación General Básica',
            'subnivel' => 'Básica Elemental',
            'grado' => 'Segundo de EGB',
        ]);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);

        $response = $this->actingAs($admin)
            ->get(route('Admin.asignaturas.edit', $oferta))
            ->assertOk()
            ->assertSee('Unidad Educativa Andina')
            ->assertSee('Presencial')
            ->assertSee('Matutina')
            ->assertSee('Subnivel: Básica Elemental')
            ->assertSee('Área: Matemática')
            ->assertSee('Asignaturas · Matemática')
            ->assertSee('Segundo de EGB')
            ->assertSee('Aparece en libreta')
            ->assertSee('Escala de calificación')
            ->assertSee('Cualitativa')
            ->assertSee('Cuantitativa')
            ->assertSee('Califica por destrezas')
            ->assertSee('Tabla de equivalencias')
            ->assertSee('Porcentaje opcional')
            ->assertDontSee('Forma de calificar')
            ->assertDontSee('Horas semanales')
            ->assertSee('Tronco común')
            ->assertSee('Obligatorias')
            ->assertSee('Institucionales')
            ->assertSee('Requeridas por el ministerio')
            ->assertSee('Ayuda')
            ->assertSee('Cómo usar las asignaturas obligatorias')
            ->assertSee('Si el grado indica «Tronco común», el ministerio lo exige')
            ->assertSee('Con equivalencia')
            ->assertSee('Márquela para elegir la tabla de este periodo')
            ->assertSee('Ver detalle')
            ->assertSee('No hay tablas de equivalencia en este periodo')
            ->assertSee('Nueva tabla')
            ->assertSee('Crear tabla')
            ->assertSee('Agregar detalle')
            ->assertSee('créela con Nueva tabla en esta ventana')
            ->assertSee(route('Admin.tablas-equivalencias.store'), false)
            ->assertSee(route('Admin.tablas-equivalencias.index'), false)
            ->assertSee('no entran en los promedios del ministerio')
            ->assertSee('Todavía no hay asignaturas institucionales')
            ->assertSeeInOrder([
                'Obligatorias',
                'Institucionales',
                'Catálogo de Sistemas',
                'Crear nueva asignatura',
            ])
            ->assertSee('Crear nueva asignatura')
            ->assertSee(route('Admin.asignaturas.update', $oferta), false);

        expect(substr_count($response->getContent(), 'Guardar malla'))->toBe(3)
            ->and(substr_count($response->getContent(), 'sticky bottom-0'))->toBe(2);
    });

    it('separates areas from ambitos and keeps the other organization when one screen is saved', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $areas = catalogoEstructura([
            'nivel' => 'Educación General Básica',
            'subnivel' => 'Básica Elemental',
            'grado' => 'Segundo de EGB',
        ]);
        $ambitos = catalogoEstructura([
            'nivel' => 'Educación Inicial',
            'subnivel' => 'Inicial 2',
            'grado' => 'Grupo de 4 años',
        ]);
        $ambitos['subnivel']->update(['usa_ambitos' => true]);
        gradoEnOferta($establecimiento, $oferta, $areas);
        gradoEnOferta($establecimiento, $oferta, $ambitos);
        $matematica = catalogoAsignatura($areas);
        $convivencia = catalogoAsignatura($ambitos, [
            'area' => 'Convivencia',
            'asignatura' => 'Convivencia',
        ]);
        $mallaAmbito = EstablecimientoAsignatura::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'asignatura_id' => $convivencia->id,
            'grado_id' => $ambitos['grado']->id,
        ]);

        $this->actingAs($admin)
            ->get(route('Admin.asignaturas.edit', $oferta))
            ->assertOk()
            ->assertSee('Áreas y asignaturas')
            ->assertSee('Básica Elemental')
            ->assertDontSee('Grupo de 4 años');

        $this->actingAs($admin)
            ->get(route('Admin.asignaturas.ambitos.edit', $oferta))
            ->assertOk()
            ->assertSee('Ámbitos y Destrezas')
            ->assertSee('Inicial 2')
            ->assertSee('Ámbitos')
            ->assertSee('Ámbitos · Convivencia')
            ->assertDontSee('>Asignaturas</button>', false)
            ->assertDontSee('Básica Elemental');

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'organizacion' => 'areas',
                'asignaturas' => [
                    $matematica->id => [
                        'grados' => [$areas['grado']->id],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertModelExists($mallaAmbito);
    });

    it('does not show asignaturas of a subnivel the jornada does not offer', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $propia = catalogoEstructura(['subnivel' => 'Básica Elemental']);
        $ajena = catalogoEstructura(['nivel' => 'Bachillerato', 'subnivel' => 'Bachillerato General Unificado', 'grado' => 'Primero de BGU']);
        gradoEnOferta($establecimiento, $oferta, $propia);
        catalogoAsignatura($ajena, ['area' => 'Filosofía', 'asignatura' => 'Filosofía']);

        $this->actingAs($admin)
            ->get(route('Admin.asignaturas.edit', $oferta))
            ->assertOk()
            ->assertSee('Básica Elemental')
            ->assertDontSee('Filosofía');
    });

    it('returns 404 when editing an oferta of another establishment', function () {
        $admin = adminOf(Establecimiento::factory()->create());
        $ajena = ofertaDe(Establecimiento::factory()->create());

        $this->actingAs($admin)
            ->get(route('Admin.asignaturas.edit', $ajena))
            ->assertNotFound();
    });

    it('shows the area report-card modes when the catalog area has several asignaturas', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura([
            'nivel' => 'Educación General Básica',
            'subnivel' => 'Básica Elemental',
            'grado' => 'Segundo de EGB',
        ]);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $matematica = catalogoAsignatura($estructura);
        Sys_Asignatura::factory()->for($matematica->area, 'area')->create(['nombre' => 'Geometría']);

        $this->actingAs($admin)
            ->get(route('Admin.asignaturas.edit', $oferta))
            ->assertOk()
            ->assertSee('En la libreta (Segundo de EGB)')
            ->assertSee('Solo asignaturas')
            ->assertSee('Solo el área (promedio)')
            ->assertSee('Área y asignaturas');
    });

    it('keeps the area report-card mode in the form so an added subject can use it', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura([
            'nivel' => 'Educación General Básica',
            'subnivel' => 'Básica Elemental',
            'grado' => 'Segundo de EGB',
        ]);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        catalogoAsignatura($estructura);

        $this->actingAs($admin)
            ->get(route('Admin.asignaturas.edit', $oferta))
            ->assertOk()
            ->assertSee('Solo el área (promedio)')
            ->assertSee('Área y asignaturas');
    });

    it('escapes catalog names in the malla form', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura();
        gradoEnOferta($establecimiento, $oferta, $estructura);
        catalogoAsignatura($estructura, [
            'area' => "<script>alert('area')</script>",
            'asignatura' => "<script>alert('asig')</script>",
        ]);

        $this->actingAs($admin)
            ->get(route('Admin.asignaturas.edit', $oferta))
            ->assertSee("<script>alert('area')</script>")
            ->assertSee("<script>alert('asig')</script>")
            ->assertDontSee("<script>alert('area')</script>", false)
            ->assertDontSee("<script>alert('asig')</script>", false);
    });
});

describe('update', function () {
    it('assigns a technical figure to its own subject and course', function () {
        $establecimiento = Establecimiento::factory()->create(['bachillerato_tecnico' => true]);
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($oferta);
        $estructura = catalogoEstructura([
            'nivel' => 'Bachillerato',
            'subnivel' => 'Bachillerato General Unificado',
            'grado' => 'Primero de Bachillerato',
        ]);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $area = Sys_Area::factory()->for($estructura['subnivel'], 'subnivel')->create([
            'nombre' => 'Módulos técnicos',
        ]);
        $sesion = activeContextSession($oferta, $periodo);

        $this->actingAs($admin)
            ->withSession($sesion)
            ->post(route('Admin.asignaturas.figuras-profesionales.store', $oferta), [
                'nombre' => 'Informática',
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta))
            ->assertSessionHas('status', 'figura-profesional-created');

        $figura = EstablecimientoFiguraProfesional::query()->where('nombre', 'Informática')->firstOrFail();

        $this->actingAs($admin)
            ->withSession($sesion)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'propias' => [
                    'modulo_programacion' => [
                        'nombre' => 'Programación',
                        'area_id' => $area->id,
                        'tipo' => TipoAsignatura::Optativa->value,
                        'figura_profesional_id' => $figura->id,
                        'grados' => [$estructura['grado']->id],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta))
            ->assertSessionHas('status', 'asignaturas-updated');

        $propia = EstablecimientoAsignaturaPropia::query()->where('nombre', 'Programación')->firstOrFail();

        $this->assertDatabaseHas('establecimiento_asignaturas_propias', [
            'id' => $propia->id,
            'figura_profesional_id' => $figura->id,
        ]);
        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'asignatura_propia_id' => $propia->id,
            'grado_id' => $estructura['grado']->id,
        ]);
    });

    it('forbids creating technical figures when the establishment has not enabled technical bachillerato', function () {
        $establecimiento = Establecimiento::factory()->create(['bachillerato_tecnico' => false]);
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($oferta);

        $this->actingAs($admin)
            ->withSession(activeContextSession($oferta, $periodo))
            ->post(route('Admin.asignaturas.figuras-profesionales.store', $oferta), ['nombre' => 'Electrónica'])
            ->assertForbidden();

        $this->assertDatabaseMissing('establecimiento_figuras_profesionales', [
            'establecimiento_id' => $establecimiento->id,
            'nombre' => 'Electrónica',
        ]);
    });

    it('assigns a technical figure to a subject from the systems catalog', function () {
        $establecimiento = Establecimiento::factory()->create(['bachillerato_tecnico' => true]);
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($oferta);
        $estructura = catalogoEstructura([
            'nivel' => 'Bachillerato',
            'subnivel' => 'Bachillerato General Unificado',
            'grado' => 'Primero de Bachillerato',
        ]);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura, [
            'area' => 'Electrónica',
            'asignatura' => 'Metales 1',
            'tecnica' => true,
        ]);
        $oferta->areasTecnicas()->attach($asignatura->area_id);
        $figura = EstablecimientoFiguraProfesional::query()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'nombre' => 'Electrónica',
        ]);

        $this->actingAs($admin)
            ->withSession(activeContextSession($oferta, $periodo))
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $asignatura->id => [
                        'grados' => [$estructura['grado']->id],
                        'figura_profesional_id' => [$estructura['grado']->id => $figura->id],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta))
            ->assertSessionHas('status', 'asignaturas-updated');

        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'asignatura_id' => $asignatura->id,
            'grado_id' => $estructura['grado']->id,
            'figura_profesional_id' => $figura->id,
        ]);
    });

    it('only allows technical modules in BGU courses', function () {
        $establecimiento = Establecimiento::factory()->create(['bachillerato_tecnico' => true]);
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($oferta);
        $estructura = catalogoEstructura([
            'nivel' => 'Educación General Básica',
            'subnivel' => 'Básica Superior',
            'grado' => 'Octavo de EGB',
        ]);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $area = Sys_Area::factory()->for($estructura['subnivel'], 'subnivel')->create();
        $figura = EstablecimientoFiguraProfesional::query()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'nombre' => 'Informática',
        ]);

        $this->actingAs($admin)
            ->withSession(activeContextSession($oferta, $periodo))
            ->put(route('Admin.asignaturas.update', $oferta), [
                'propias' => [
                    'modulo_informatica' => [
                        'nombre' => 'Programación',
                        'area_id' => $area->id,
                        'tipo' => TipoAsignatura::Optativa->value,
                        'figura_profesional_id' => $figura->id,
                        'grados' => [$estructura['grado']->id],
                    ],
                ],
            ])
            ->assertSessionHasErrors('propias.modulo_informatica.grados');
    });

    it('saves the asignatura for the selected grados of that jornada', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Básica Elemental']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $asignatura->id => [
                        'grados' => [$estructura['grado']->id],
                        'horas' => [$estructura['grado']->id => 6],
                        'libreta' => [$estructura['grado']->id => '1'],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta))
            ->assertSessionHas('status', 'asignaturas-updated');

        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'grado_id' => $estructura['grado']->id,
            'asignatura_id' => $asignatura->id,
            'horas_semanales' => 5,
            'aparece_en_libreta' => true,
            'tipo_calificacion' => TipoCalificacion::Cuantitativa->value,
            'tipo_asignatura' => TipoAsignatura::TroncoComun->value,
            'califica_por_destrezas' => false,
            'usa_tabla_equivalencias' => false,
        ]);
    });

    it('saves an equivalence table when the scale is quantitative', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Básica Elemental']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $asignatura->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'califica_por_destrezas' => [$estructura['grado']->id => '1'],
                        'usa_tabla_equivalencias' => [$estructura['grado']->id => '1'],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'asignatura_id' => $asignatura->id,
            'grado_id' => $estructura['grado']->id,
            'tipo_calificacion' => TipoCalificacion::Cuantitativa->value,
            'califica_por_destrezas' => false,
            'usa_tabla_equivalencias' => true,
        ]);
    });

    it('saves destrezas when the scale is qualitative', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Preparatoria']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $asignatura->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cualitativa->value],
                        'califica_por_destrezas' => [$estructura['grado']->id => '1'],
                        'usa_tabla_equivalencias' => [$estructura['grado']->id => '1'],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'asignatura_id' => $asignatura->id,
            'grado_id' => $estructura['grado']->id,
            'tipo_calificacion' => TipoCalificacion::Cualitativa->value,
            'califica_por_destrezas' => true,
            'usa_tabla_equivalencias' => false,
        ]);
    });

    it('rejects an unknown grading scale', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura();
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);

        $this->actingAs($admin)
            ->from(route('Admin.asignaturas.edit', $oferta))
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $asignatura->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => 'destrezas'],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta))
            ->assertSessionHasErrors([
                'asignaturas.'.$asignatura->id.'.tipo_calificacion.'.$estructura['grado']->id => 'La escala de calificación no es válida.',
            ]);

        $this->assertDatabaseCount('establecimiento_asignaturas', 0);
    });

    it('inherits the subnivel grading scale and destrezas when none is posted', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura();
        $estructura['subnivel']->update([
            'tipo_calificacion' => TipoCalificacion::Cualitativa,
            'califica_por_destrezas' => true,
        ]);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $asignatura->id => [
                        'grados' => [$estructura['grado']->id],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'asignatura_id' => $asignatura->id,
            'grado_id' => $estructura['grado']->id,
            'tipo_calificacion' => TipoCalificacion::Cualitativa->value,
            'califica_por_destrezas' => true,
            'usa_tabla_equivalencias' => false,
        ]);
    });

    it('does not save an asignatura for a jornada that did not offer that grado', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $propia = catalogoEstructura(['subnivel' => 'Básica Elemental']);
        $otra = catalogoEstructura(['nivel' => 'EGB', 'subnivel' => 'Básica Media', 'grado' => 'Quinto de EGB']);
        gradoEnOferta($establecimiento, $oferta, $propia);
        $asignatura = catalogoAsignatura($otra, ['area' => 'Matemática Media', 'asignatura' => 'Matemática Media']);

        $this->actingAs($admin)
            ->from(route('Admin.asignaturas.edit', $oferta))
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $asignatura->id => [
                        'grados' => [$otra['grado']->id],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta))
            ->assertSessionHasErrors(['asignaturas' => 'Solo puedes asignar materias a los grados que esta jornada ya ofertó en Estructura.']);

        $this->assertDatabaseCount('establecimiento_asignaturas', 0);
    });

    it('rejects an asignatura whose subnivel does not match the grado', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $elemental = catalogoEstructura(['subnivel' => 'Básica Elemental']);
        $media = catalogoEstructura(['nivel' => 'EGB', 'subnivel' => 'Básica Media', 'grado' => 'Quinto de EGB']);
        gradoEnOferta($establecimiento, $oferta, $elemental);
        gradoEnOferta($establecimiento, $oferta, $media);
        $asignatura = catalogoAsignatura($elemental);

        $this->actingAs($admin)
            ->from(route('Admin.asignaturas.edit', $oferta))
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $asignatura->id => [
                        'grados' => [$media['grado']->id],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta))
            ->assertSessionHasErrors(['asignaturas' => 'Cada asignatura debe pertenecer al mismo subnivel del grado seleccionado.']);

        $this->assertDatabaseCount('establecimiento_asignaturas', 0);
    });

    it('saves the areas malla without the tronco comun of a grade organized by ambitos', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $elemental = catalogoEstructura([
            'nivel' => 'Educación General Básica',
            'subnivel' => 'Básica Elemental',
            'grado' => 'Segundo de EGB',
        ]);
        $preparatoria = catalogoEstructura([
            'nivel' => 'Educación Inicial',
            'subnivel' => 'Preparatoria',
            'grado' => 'Primero de EGB',
        ]);
        $preparatoria['subnivel']->update(['usa_ambitos' => true]);
        gradoEnOferta($establecimiento, $oferta, $elemental);
        gradoEnOferta($establecimiento, $oferta, $preparatoria);
        $lengua = catalogoAsignatura($elemental, [
            'area' => 'Lengua y Literatura',
            'asignatura' => 'Lengua y Literatura',
        ]);
        $civica = catalogoAsignatura($preparatoria, [
            'area' => 'Acompañamiento socioemocional',
            'asignatura' => 'Cívica y Acompañamiento Integral en el Aula',
        ]);
        $civica->gradosCurriculares()->attach($preparatoria['grado']->id, ['obligatoria' => true]);

        $this->actingAs($admin)
            ->from(route('Admin.asignaturas.edit', $oferta))
            ->put(route('Admin.asignaturas.update', $oferta), [
                'organizacion' => 'areas',
                'asignaturas' => [
                    $lengua->id => [
                        'grados' => [$elemental['grado']->id],
                        'tipo_calificacion' => [
                            $elemental['grado']->id => TipoCalificacion::Cualitativa->value,
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta))
            ->assertSessionHas('status', 'asignaturas-updated');

        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'asignatura_id' => $lengua->id,
            'grado_id' => $elemental['grado']->id,
            'tipo_calificacion' => TipoCalificacion::Cualitativa->value,
        ]);
        $this->assertDatabaseMissing('establecimiento_asignaturas', [
            'asignatura_id' => $civica->id,
            'grado_id' => $preparatoria['grado']->id,
        ]);
    });

    it('requires the tronco comun of the grades organized by areas', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $elemental = catalogoEstructura([
            'nivel' => 'Educación General Básica',
            'subnivel' => 'Básica Elemental',
            'grado' => 'Segundo de EGB',
        ]);
        gradoEnOferta($establecimiento, $oferta, $elemental);
        $lengua = catalogoAsignatura($elemental, [
            'area' => 'Lengua y Literatura',
            'asignatura' => 'Lengua y Literatura',
        ]);
        $civica = catalogoAsignatura($elemental, [
            'area' => 'Acompañamiento socioemocional',
            'asignatura' => 'Cívica y Acompañamiento Integral en el Aula',
        ]);
        $civica->gradosCurriculares()->attach($elemental['grado']->id, ['obligatoria' => true]);

        $this->actingAs($admin)
            ->from(route('Admin.asignaturas.edit', $oferta))
            ->put(route('Admin.asignaturas.update', $oferta), [
                'organizacion' => 'areas',
                'asignaturas' => [
                    $lengua->id => [
                        'grados' => [$elemental['grado']->id],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta))
            ->assertSessionHasErrors([
                'asignaturas' => 'Debes incluir Cívica y Acompañamiento Integral en el Aula en Segundo de EGB porque pertenece al tronco común obligatorio.',
            ]);

        $this->assertDatabaseCount('establecimiento_asignaturas', 0);
    });

    it('saves the ambitos malla without the tronco comun of a grade organized by areas', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $elemental = catalogoEstructura([
            'nivel' => 'Educación General Básica',
            'subnivel' => 'Básica Elemental',
            'grado' => 'Segundo de EGB',
        ]);
        $preparatoria = catalogoEstructura([
            'nivel' => 'Educación Inicial',
            'subnivel' => 'Preparatoria',
            'grado' => 'Primero de EGB',
        ]);
        $preparatoria['subnivel']->update(['usa_ambitos' => true]);
        gradoEnOferta($establecimiento, $oferta, $elemental);
        gradoEnOferta($establecimiento, $oferta, $preparatoria);
        catalogoAsignatura($elemental, [
            'area' => 'Acompañamiento socioemocional',
            'asignatura' => 'Cívica y Acompañamiento Integral en el Aula',
        ])->gradosCurriculares()->attach($elemental['grado']->id, ['obligatoria' => true]);
        $convivencia = catalogoAsignatura($preparatoria, [
            'area' => 'Desarrollo personal y social',
            'asignatura' => 'Convivencia',
        ]);

        $this->actingAs($admin)
            ->from(route('Admin.asignaturas.ambitos.edit', $oferta))
            ->put(route('Admin.asignaturas.update', $oferta), [
                'organizacion' => 'ambitos',
                'asignaturas' => [
                    $convivencia->id => [
                        'grados' => [$preparatoria['grado']->id],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.ambitos.edit', $oferta))
            ->assertSessionHas('status', 'asignaturas-updated');

        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'asignatura_id' => $convivencia->id,
            'grado_id' => $preparatoria['grado']->id,
        ]);
    });

    it('clears the malla of that jornada when nothing is selected', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $matutina = ofertaDe($establecimiento);
        $vespertina = ofertaDe($establecimiento, ['jornada' => 'Vespertina']);
        $estructura = catalogoEstructura();
        gradoEnOferta($establecimiento, $matutina, $estructura);
        gradoEnOferta($establecimiento, $vespertina, $estructura);
        $asignatura = catalogoAsignatura($estructura);

        foreach ([$matutina, $vespertina] as $oferta) {
            EstablecimientoAsignatura::factory()->create([
                'establecimiento_id' => $establecimiento->id,
                'establecimiento_modalidad_jornada_id' => $oferta->id,
                'grado_id' => $estructura['grado']->id,
                'asignatura_id' => $asignatura->id,
            ]);
        }

        $this->actingAs($admin)
            ->withSession(activeOfertaSession($matutina))
            ->put(route('Admin.asignaturas.update', $matutina), [])
            ->assertRedirect(route('Admin.asignaturas.edit', $matutina));

        $this->assertDatabaseMissing('establecimiento_asignaturas', [
            'establecimiento_modalidad_jornada_id' => $matutina->id,
        ]);
        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'establecimiento_modalidad_jornada_id' => $vespertina->id,
            'asignatura_id' => $asignatura->id,
        ]);
    });

    it('removes malla rows when a grado is removed from the estructura of that jornada', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura();
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);
        EstablecimientoAsignatura::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'grado_id' => $estructura['grado']->id,
            'asignatura_id' => $asignatura->id,
        ]);

        $this->actingAs($admin)
            ->put(route('Admin.estructura.update', $oferta), [])
            ->assertRedirect(route('Admin.estructura.edit', $oferta));

        $this->assertDatabaseMissing('establecimiento_asignaturas', [
            'establecimiento_modalidad_jornada_id' => $oferta->id,
        ]);
    });

    it('returns 404 when saving an oferta of another establishment', function () {
        $admin = adminOf(Establecimiento::factory()->create());
        $ajena = ofertaDe(Establecimiento::factory()->create());

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $ajena), [])
            ->assertNotFound();
    });

    it('keeps the stored weekly hours when the form posts different hours', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura();
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura, ['horas' => 5]);
        EstablecimientoAsignatura::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'grado_id' => $estructura['grado']->id,
            'asignatura_id' => $asignatura->id,
            'horas_semanales' => 8,
        ]);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $asignatura->id => [
                        'grados' => [$estructura['grado']->id],
                        'horas' => [$estructura['grado']->id => 41],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'asignatura_id' => $asignatura->id,
            'horas_semanales' => 8,
            'tipo_asignatura' => TipoAsignatura::TroncoComun->value,
        ]);
    });

    it('saves an institutional subject that is not in the national catalog', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Básica Elemental']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'propias' => [
                    'new_1' => [
                        'nombre' => 'Robótica',
                        'area_id' => $asignatura->area_id,
                        'tipo' => TipoAsignatura::Optativa->value,
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'libreta' => [$estructura['grado']->id => '1'],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseHas('establecimiento_asignaturas_propias', [
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'area_id' => $asignatura->area_id,
            'nombre' => 'Robótica',
            'tipo_asignatura' => TipoAsignatura::Optativa->value,
        ]);
        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'asignatura_id' => null,
            'grado_id' => $estructura['grado']->id,
            'tipo_asignatura' => TipoAsignatura::Optativa->value,
            'horas_semanales' => null,
        ]);
        expect(Sys_Asignatura::query()->where('nombre', 'Robótica')->exists())->toBeFalse();
    });

    it('shows a saved establishment subject on the institucionales tab', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Básica Elemental']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura, ['asignatura' => 'Matemática']);
        EstablecimientoAsignaturaPropia::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'area_id' => $asignatura->area_id,
            'nombre' => 'Robótica',
            'tipo_asignatura' => TipoAsignatura::Optativa,
        ]);

        $this->actingAs($admin)
            ->get(route('Admin.asignaturas.edit', $oferta))
            ->assertOk()
            ->assertSeeInOrder([
                'Obligatorias',
                'Institucionales',
                'Matemática',
                'Robótica',
                'Crear nueva asignatura',
            ])
            ->assertDontSee('Todavía no hay asignaturas institucionales');
    });

    it('does not count an establishment subject in the ministry area average', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Básica Media']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $fisica = catalogoAsignatura($estructura, ['asignatura' => 'Física']);
        $quimica = Sys_Asignatura::factory()->for($fisica->area, 'area')->create(['nombre' => 'Química']);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $fisica->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'porcentaje' => [$estructura['grado']->id => '50'],
                    ],
                    $quimica->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'porcentaje' => [$estructura['grado']->id => '50'],
                    ],
                ],
                'propias' => [
                    'robotica' => [
                        'nombre' => 'Robótica',
                        'area_id' => $fisica->area_id,
                        'tipo' => TipoAsignatura::Optativa->value,
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'libreta' => [$estructura['grado']->id => '1'],
                        'porcentaje' => [$estructura['grado']->id => '25'],
                    ],
                ],
                'areas' => [
                    $fisica->area_id => [
                        'grados' => [
                            $estructura['grado']->id => [
                                'modo_libreta' => ModoLibretaArea::AreaPromedio->value,
                                'promedio_porcentual' => '1',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'asignatura_id' => $fisica->id,
            'porcentaje' => '50.00',
        ]);
        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'asignatura_id' => $quimica->id,
            'porcentaje' => '50.00',
        ]);
        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'asignatura_id' => null,
            'porcentaje' => null,
            'aparece_en_libreta' => true,
        ]);
    });

    it('does not average an area when the second subject is institutional', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Básica Media']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $fisica = catalogoAsignatura($estructura, ['asignatura' => 'Física']);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $fisica->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'porcentaje' => [$estructura['grado']->id => '100'],
                    ],
                ],
                'propias' => [
                    'robotica' => [
                        'nombre' => 'Robótica',
                        'area_id' => $fisica->area_id,
                        'tipo' => TipoAsignatura::Optativa->value,
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'porcentaje' => [$estructura['grado']->id => '100'],
                    ],
                ],
                'areas' => [
                    $fisica->area_id => [
                        'grados' => [
                            $estructura['grado']->id => [
                                'modo_libreta' => ModoLibretaArea::AreaPromedio->value,
                                'promedio_porcentual' => '1',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseMissing('establecimiento_area_libretas', [
            'area_id' => $fisica->area_id,
            'grado_id' => $estructura['grado']->id,
        ]);
        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'asignatura_id' => $fisica->id,
            'porcentaje' => null,
        ]);
        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'asignatura_id' => null,
            'porcentaje' => null,
        ]);
    });

    it('saves an institutional subject of an international program', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Básica Elemental']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'propias' => [
                    'new_1' => [
                        'nombre' => 'Lengua y BIE',
                        'area_id' => $asignatura->area_id,
                        'tipo' => TipoAsignatura::ProgramaInternacional->value,
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'libreta' => [$estructura['grado']->id => '1'],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseHas('establecimiento_asignaturas_propias', [
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'nombre' => 'Lengua y BIE',
            'tipo_asignatura' => TipoAsignatura::ProgramaInternacional->value,
        ]);
        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'asignatura_id' => null,
            'grado_id' => $estructura['grado']->id,
            'tipo_asignatura' => TipoAsignatura::ProgramaInternacional->value,
        ]);
    });

    it('rejects an institutional subject without a name', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura();
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);

        $this->actingAs($admin)
            ->from(route('Admin.asignaturas.edit', $oferta))
            ->put(route('Admin.asignaturas.update', $oferta), [
                'propias' => [
                    'new_1' => [
                        'nombre' => '',
                        'area_id' => $asignatura->area_id,
                        'tipo' => TipoAsignatura::Extra->value,
                        'grados' => [$estructura['grado']->id],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta))
            ->assertSessionHasErrors(['propias.new_1.nombre']);

        $this->assertDatabaseCount('establecimiento_asignaturas_propias', 0);
    });

    it('removes an institutional subject when the school marks it for deletion', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura();
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);
        $propia = EstablecimientoAsignaturaPropia::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'area_id' => $asignatura->area_id,
            'nombre' => 'Ajedrez',
            'tipo_asignatura' => TipoAsignatura::Extra,
        ]);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'propias' => [
                    $propia->id => [
                        'nombre' => 'Ajedrez',
                        'area_id' => $asignatura->area_id,
                        'tipo' => TipoAsignatura::Extra->value,
                        'eliminar' => '1',
                        'grados' => [$estructura['grado']->id],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseMissing('establecimiento_asignaturas_propias', [
            'id' => $propia->id,
        ]);
    });

    it('saves how the area appears on the report card when two asignaturas of that area are selected', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Básica Elemental']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $matematica = catalogoAsignatura($estructura);
        $geometria = Sys_Asignatura::factory()->for($matematica->area, 'area')->create(['nombre' => 'Geometría']);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $matematica->id => [
                        'grados' => [$estructura['grado']->id],
                    ],
                    $geometria->id => [
                        'grados' => [$estructura['grado']->id],
                    ],
                ],
                'areas' => [
                    $matematica->area_id => [
                        'grados' => [
                            $estructura['grado']->id => [
                                'modo_libreta' => ModoLibretaArea::AreaPromedio->value,
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseHas('establecimiento_area_libretas', [
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'grado_id' => $estructura['grado']->id,
            'area_id' => $matematica->area_id,
            'modo_libreta' => ModoLibretaArea::AreaPromedio->value,
            'promedio_porcentual' => false,
        ]);
    });

    it('saves the percentage of each quantitative subject when the area average uses them', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Básica Media']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $fisica = catalogoAsignatura($estructura, ['asignatura' => 'Física']);
        $quimica = Sys_Asignatura::factory()->for($fisica->area, 'area')->create(['nombre' => 'Química']);
        $biologia = Sys_Asignatura::factory()->for($fisica->area, 'area')->create(['nombre' => 'Biología']);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $fisica->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'porcentaje' => [$estructura['grado']->id => '70'],
                    ],
                    $quimica->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'porcentaje' => [$estructura['grado']->id => '30'],
                    ],
                    $biologia->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cualitativa->value],
                        'porcentaje' => [$estructura['grado']->id => '20'],
                    ],
                ],
                'areas' => [
                    $fisica->area_id => [
                        'grados' => [
                            $estructura['grado']->id => [
                                'modo_libreta' => ModoLibretaArea::AreaPromedio->value,
                                'promedio_porcentual' => '1',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseHas('establecimiento_area_libretas', [
            'area_id' => $fisica->area_id,
            'grado_id' => $estructura['grado']->id,
            'modo_libreta' => ModoLibretaArea::AreaPromedio->value,
            'promedio_porcentual' => true,
        ]);
        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'asignatura_id' => $fisica->id,
            'porcentaje' => '70.00',
        ]);
        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'asignatura_id' => $quimica->id,
            'porcentaje' => '30.00',
        ]);
        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'asignatura_id' => $biologia->id,
            'tipo_calificacion' => TipoCalificacion::Cualitativa->value,
            'porcentaje' => null,
        ]);
    });

    it('rejects area percentages that do not sum to 100', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Básica Media']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $fisica = catalogoAsignatura($estructura, ['asignatura' => 'Física']);
        $quimica = Sys_Asignatura::factory()->for($fisica->area, 'area')->create(['nombre' => 'Química']);

        $this->actingAs($admin)
            ->from(route('Admin.asignaturas.edit', $oferta))
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $fisica->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'porcentaje' => [$estructura['grado']->id => '40'],
                    ],
                    $quimica->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'porcentaje' => [$estructura['grado']->id => '40'],
                    ],
                ],
                'areas' => [
                    $fisica->area_id => [
                        'grados' => [
                            $estructura['grado']->id => [
                                'modo_libreta' => ModoLibretaArea::AreaYAsignaturas->value,
                                'promedio_porcentual' => '1',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta))
            ->assertSessionHasErrors([
                'areas.'.$fisica->area_id.'.grados.'.$estructura['grado']->id.'.promedio_porcentual' => 'Los porcentajes de las asignaturas cuantitativas deben sumar 100%.',
            ]);

        $this->assertDatabaseCount('establecimiento_asignaturas', 0);
    });

    it('does not store percentages when the area average is simple', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Básica Media']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $fisica = catalogoAsignatura($estructura, ['asignatura' => 'Física']);
        $quimica = Sys_Asignatura::factory()->for($fisica->area, 'area')->create(['nombre' => 'Química']);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $fisica->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'porcentaje' => [$estructura['grado']->id => '70'],
                    ],
                    $quimica->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'porcentaje' => [$estructura['grado']->id => '30'],
                    ],
                ],
                'areas' => [
                    $fisica->area_id => [
                        'grados' => [
                            $estructura['grado']->id => [
                                'modo_libreta' => ModoLibretaArea::AreaPromedio->value,
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseHas('establecimiento_area_libretas', [
            'area_id' => $fisica->area_id,
            'promedio_porcentual' => false,
        ]);
        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'asignatura_id' => $fisica->id,
            'porcentaje' => null,
        ]);
    });

    it('defaults the area report-card mode to asignaturas when two subjects are selected', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Básica Elemental']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $matematica = catalogoAsignatura($estructura);
        $geometria = Sys_Asignatura::factory()->for($matematica->area, 'area')->create(['nombre' => 'Geometría']);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $matematica->id => [
                        'grados' => [$estructura['grado']->id],
                    ],
                    $geometria->id => [
                        'grados' => [$estructura['grado']->id],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseHas('establecimiento_area_libretas', [
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'area_id' => $matematica->area_id,
            'grado_id' => $estructura['grado']->id,
            'modo_libreta' => ModoLibretaArea::Asignaturas->value,
        ]);
    });

    it('ignores a posted area report-card mode when only one asignatura of that area is selected', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Básica Elemental']);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $matematica = catalogoAsignatura($estructura);
        Sys_Asignatura::factory()->for($matematica->area, 'area')->create(['nombre' => 'Geometría']);

        $this->actingAs($admin)
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $matematica->id => [
                        'grados' => [$estructura['grado']->id],
                    ],
                ],
                'areas' => [
                    $matematica->area_id => [
                        'grados' => [
                            $estructura['grado']->id => [
                                'modo_libreta' => ModoLibretaArea::AreaPromedio->value,
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $this->assertDatabaseCount('establecimiento_area_libretas', 0);
    });

    it('clears the area report-card mode of that jornada when nothing is selected', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $matutina = ofertaDe($establecimiento);
        $vespertina = ofertaDe($establecimiento, ['jornada' => 'Vespertina']);
        $estructura = catalogoEstructura();
        gradoEnOferta($establecimiento, $matutina, $estructura);
        gradoEnOferta($establecimiento, $vespertina, $estructura);
        $asignatura = catalogoAsignatura($estructura);

        foreach ([$matutina, $vespertina] as $oferta) {
            EstablecimientoAreaLibreta::factory()->create([
                'establecimiento_id' => $establecimiento->id,
                'establecimiento_modalidad_jornada_id' => $oferta->id,
                'grado_id' => $estructura['grado']->id,
                'area_id' => $asignatura->area_id,
                'modo_libreta' => ModoLibretaArea::AreaPromedio,
            ]);
        }

        $this->actingAs($admin)
            ->withSession(activeOfertaSession($matutina))
            ->put(route('Admin.asignaturas.update', $matutina), [])
            ->assertRedirect(route('Admin.asignaturas.edit', $matutina));

        $this->assertDatabaseMissing('establecimiento_area_libretas', [
            'establecimiento_modalidad_jornada_id' => $matutina->id,
        ]);
        $this->assertDatabaseHas('establecimiento_area_libretas', [
            'establecimiento_modalidad_jornada_id' => $vespertina->id,
            'area_id' => $asignatura->area_id,
        ]);
    });

    it('removes area report-card modes when a grado is removed from the estructura of that jornada', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura();
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);
        EstablecimientoAreaLibreta::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'grado_id' => $estructura['grado']->id,
            'area_id' => $asignatura->area_id,
            'modo_libreta' => ModoLibretaArea::AreaYAsignaturas,
        ]);

        $this->actingAs($admin)
            ->put(route('Admin.estructura.update', $oferta), [])
            ->assertRedirect(route('Admin.estructura.edit', $oferta));

        $this->assertDatabaseMissing('establecimiento_area_libretas', [
            'establecimiento_modalidad_jornada_id' => $oferta->id,
        ]);
    });

    it('rejects an invalid area report-card mode', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura();
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $matematica = catalogoAsignatura($estructura);
        $geometria = Sys_Asignatura::factory()->for($matematica->area, 'area')->create(['nombre' => 'Geometría']);

        $this->actingAs($admin)
            ->from(route('Admin.asignaturas.edit', $oferta))
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $matematica->id => [
                        'grados' => [$estructura['grado']->id],
                    ],
                    $geometria->id => [
                        'grados' => [$estructura['grado']->id],
                    ],
                ],
                'areas' => [
                    $matematica->area_id => [
                        'grados' => [
                            $estructura['grado']->id => [
                                'modo_libreta' => 'inventado',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta))
            ->assertSessionHasErrors(['areas.'.$matematica->area_id.'.grados.'.$estructura['grado']->id.'.modo_libreta']);

        $this->assertDatabaseCount('establecimiento_area_libretas', 0);
    });

    it('forbids systems users from saving establishment asignaturas', function () {
        $oferta = ofertaDe(Establecimiento::factory()->create());
        $user = assignRole(User::factory()->create(), Role::Sistemas);

        $this->actingAs($user)
            ->put(route('Admin.asignaturas.update', $oferta), [])
            ->assertForbidden();
    });
});

describe('registro de indicadores', function () {
    it('opens the indicator registry from the destrezas checkbox', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura(['subnivel' => 'Preparatoria', 'grado' => 'Primero de EGB']);
        $estructura['subnivel']->update(['califica_por_destrezas' => true]);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura, ['asignatura' => 'Lengua y Literatura']);

        $this->actingAs($admin)
            ->post(route('Admin.asignaturas.destrezas.store', [$oferta, $asignatura]), [
                'grado_id' => $estructura['grado']->id,
                'codigo' => 'LL.1.5.2',
                'descripcion' => 'Comunicar datos de su identidad',
                'orden' => 0,
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', [
                'oferta' => $oferta,
                'area' => $asignatura->area_id,
                'destrezas' => $asignatura->id.'-'.$estructura['grado']->id,
            ]));

        $destreza = Sys_Destreza::query()->where('codigo', 'LL.1.5.2')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('Admin.asignaturas.indicadores.store', [$oferta, $asignatura, $destreza]), [
                'grado' => $estructura['grado']->id,
                'codigo' => 'I.LL.1',
                'descripcion' => 'Dice su nombre completo',
                'orden' => 0,
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', [
                'oferta' => $oferta,
                'area' => $asignatura->area_id,
                'destrezas' => $asignatura->id.'-'.$estructura['grado']->id,
            ]));

        $this->actingAs($admin)
            ->get(route('Admin.asignaturas.edit', [
                'oferta' => $oferta,
                'area' => $asignatura->area_id,
                'destrezas' => $asignatura->id.'-'.$estructura['grado']->id,
            ]))
            ->assertOk()
            ->assertSee('Indicadores')
            ->assertSee('Comunicar datos de su identidad')
            ->assertSee('Dice su nombre completo')
            ->assertSee('abrir-destrezas', false);

        $this->assertDatabaseHas(Sys_IndicadorEvaluacion::class, [
            'destreza_id' => $destreza->id,
            'codigo' => 'I.LL.1',
        ]);
    });

    it('rejects a catalog subject that the offer does not teach', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura();
        $estructura['subnivel']->update(['califica_por_destrezas' => true]);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $otra = catalogoEstructura([
            'nivel' => 'Nivel ajeno',
            'subnivel' => 'Otra básica',
            'grado' => 'Otro grado',
        ]);
        $otra['subnivel']->update(['califica_por_destrezas' => true]);
        $ajena = catalogoAsignatura($otra, ['asignatura' => 'Ajena']);

        $this->actingAs($admin)
            ->post(route('Admin.asignaturas.destrezas.store', [$oferta, $ajena]), [
                'grado_id' => $otra['grado']->id,
                'codigo' => 'X.1',
                'descripcion' => 'Destreza ajena',
                'orden' => 0,
            ])
            ->assertNotFound();
    });

    it('forbids a teacher from registering indicators', function () {
        $establecimiento = Establecimiento::factory()->create();
        $oferta = ofertaDe($establecimiento);
        $estructura = catalogoEstructura();
        $estructura['subnivel']->update(['califica_por_destrezas' => true]);
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);
        $docente = assignRole(User::factory()->create([
            'establecimiento_id' => $establecimiento->id,
        ]), Role::Docente);

        $this->actingAs($docente)
            ->post(route('Admin.asignaturas.destrezas.store', [$oferta, $asignatura]), [
                'grado_id' => $estructura['grado']->id,
                'codigo' => 'LL.1',
                'descripcion' => 'Destreza',
                'orden' => 0,
            ])
            ->assertForbidden();
    });
});

describe('equivalencia de la asignatura', function () {
    it('lists the active subject tables of the period and their ranges', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($oferta);
        $estructura = catalogoEstructura();
        gradoEnOferta($establecimiento, $oferta, $estructura);
        catalogoAsignatura($estructura);
        $tabla = equivalenciaDe($periodo, ['nombre' => 'Escala del establecimiento']);
        EquivalenciaDetalle::query()->create([
            'equivalencia_id' => $tabla->id,
            'nombre' => 'Domina',
            'valor' => 'DA',
            'minimo' => 9,
            'maximo' => 10,
            'jerarquia' => 1,
            'activo' => true,
        ]);
        equivalenciaDe($periodo, [
            'nombre' => 'Escala de comportamiento',
            'uso' => UsoEquivalencia::Comportamiento,
        ]);

        $this->actingAs($admin)
            ->withSession(activeContextSession($oferta, $periodo))
            ->get(route('Admin.asignaturas.edit', $oferta))
            ->assertOk()
            ->assertSee('Escala del establecimiento')
            ->assertSee('Domina')
            ->assertDontSee('Escala de comportamiento');
    });

    it('saves the chosen equivalence table on the subject and its classrooms', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($oferta);
        $estructura = catalogoEstructura();
        $grado = gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);
        $fila = EstablecimientoAsignatura::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'grado_id' => $estructura['grado']->id,
            'asignatura_id' => $asignatura->id,
            'tipo_calificacion' => TipoCalificacion::Cuantitativa,
        ]);
        $aula = EstablecimientoAula::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'establecimiento_periodo_id' => $periodo->id,
            'establecimiento_grado_id' => $grado->id,
            'paralelo' => 'A',
        ]);
        $otroGrado = catalogoEstructura([
            'nivel' => 'Educación General Básica',
            'subnivel' => 'Básica Media',
            'grado' => 'Tercero de EGB',
        ]);
        $gradoAjeno = gradoEnOferta($establecimiento, $oferta, $otroGrado);
        $aulaAjena = EstablecimientoAula::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'establecimiento_periodo_id' => $periodo->id,
            'establecimiento_grado_id' => $gradoAjeno->id,
            'paralelo' => 'B',
        ]);
        $tabla = equivalenciaDe($periodo, ['nombre' => 'Escala del establecimiento']);

        $this->actingAs($admin)
            ->withSession(activeContextSession($oferta, $periodo))
            ->putJson(route('Admin.asignaturas.equivalencia.update', $oferta), [
                'asignatura_id' => $asignatura->id,
                'grado_id' => $estructura['grado']->id,
                'equivalencia_id' => $tabla->id,
            ])
            ->assertOk()
            ->assertJsonPath('nombre', 'Escala del establecimiento');

        $this->assertDatabaseHas('establecimiento_asignaturas', [
            'id' => $fila->id,
            'equivalencia_id' => $tabla->id,
            'usa_tabla_equivalencias' => true,
        ]);
        $this->assertDatabaseHas('establecimiento_aula_asignatura_equivalencias', [
            'establecimiento_aula_id' => $aula->id,
            'establecimiento_asignatura_id' => $fila->id,
            'equivalencia_id' => $tabla->id,
        ]);
        $this->assertDatabaseMissing('establecimiento_aula_asignatura_equivalencias', [
            'establecimiento_aula_id' => $aulaAjena->id,
            'establecimiento_asignatura_id' => $fila->id,
        ]);
    });

    it('returns 422 when the subject is not in the malla yet', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($oferta);
        $estructura = catalogoEstructura();
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);
        $tabla = equivalenciaDe($periodo);

        $this->actingAs($admin)
            ->withSession(activeContextSession($oferta, $periodo))
            ->putJson(route('Admin.asignaturas.equivalencia.update', $oferta), [
                'asignatura_id' => $asignatura->id,
                'grado_id' => $estructura['grado']->id,
                'equivalencia_id' => $tabla->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.malla.0', 'Guarda la malla de este grado antes de asignar la tabla.');

        $this->assertDatabaseMissing('establecimiento_asignaturas', [
            'asignatura_id' => $asignatura->id,
        ]);
    });

    it('keeps the chosen table when the malla is saved afterwards', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($oferta);
        $estructura = catalogoEstructura();
        $grado = gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);
        $tabla = equivalenciaDe($periodo, ['nombre' => 'Escala del establecimiento']);
        $aula = EstablecimientoAula::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'establecimiento_periodo_id' => $periodo->id,
            'establecimiento_grado_id' => $grado->id,
            'paralelo' => 'A',
        ]);

        $this->actingAs($admin)
            ->withSession(activeContextSession($oferta, $periodo))
            ->put(route('Admin.asignaturas.update', $oferta), [
                'asignaturas' => [
                    $asignatura->id => [
                        'grados' => [$estructura['grado']->id],
                        'tipo_calificacion' => [$estructura['grado']->id => TipoCalificacion::Cuantitativa->value],
                        'usa_tabla_equivalencias' => [$estructura['grado']->id => '1'],
                        'equivalencia_id' => [$estructura['grado']->id => $tabla->id],
                    ],
                ],
            ])
            ->assertRedirect(route('Admin.asignaturas.edit', $oferta));

        $fila = EstablecimientoAsignatura::query()
            ->where('asignatura_id', $asignatura->id)
            ->where('grado_id', $estructura['grado']->id)
            ->first();

        expect($fila)->not->toBeNull()
            ->and($fila->equivalencia_id)->toBe($tabla->id)
            ->and($fila->usa_tabla_equivalencias)->toBeTrue();
        $this->assertDatabaseHas('establecimiento_aula_asignatura_equivalencias', [
            'establecimiento_aula_id' => $aula->id,
            'establecimiento_asignatura_id' => $fila->id,
            'equivalencia_id' => $tabla->id,
        ]);
    });

    it('rejects a table that is not an active subject table of this period', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($oferta);
        $estructura = catalogoEstructura();
        gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);
        EstablecimientoAsignatura::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'grado_id' => $estructura['grado']->id,
            'asignatura_id' => $asignatura->id,
        ]);
        $comportamiento = equivalenciaDe($periodo, ['uso' => UsoEquivalencia::Comportamiento]);

        $this->actingAs($admin)
            ->withSession(activeContextSession($oferta, $periodo))
            ->putJson(route('Admin.asignaturas.equivalencia.update', $oferta), [
                'asignatura_id' => $asignatura->id,
                'grado_id' => $estructura['grado']->id,
                'equivalencia_id' => $comportamiento->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.equivalencia_id.0', 'Elige una tabla de equivalencia activa de este periodo.');
    });

    it('clears the equivalence table when the subject no longer uses one', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        $oferta = ofertaDe($establecimiento);
        $periodo = periodoActivoDe($oferta);
        $estructura = catalogoEstructura();
        $grado = gradoEnOferta($establecimiento, $oferta, $estructura);
        $asignatura = catalogoAsignatura($estructura);
        $tabla = equivalenciaDe($periodo);
        $fila = EstablecimientoAsignatura::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'grado_id' => $estructura['grado']->id,
            'asignatura_id' => $asignatura->id,
            'tipo_calificacion' => TipoCalificacion::Cuantitativa,
            'usa_tabla_equivalencias' => true,
            'equivalencia_id' => $tabla->id,
        ]);
        $aula = EstablecimientoAula::factory()->create([
            'establecimiento_id' => $establecimiento->id,
            'establecimiento_modalidad_jornada_id' => $oferta->id,
            'establecimiento_periodo_id' => $periodo->id,
            'establecimiento_grado_id' => $grado->id,
            'paralelo' => 'A',
        ]);
        $fila->update(['usa_tabla_equivalencias' => true, 'equivalencia_id' => $tabla->id]);
        app(SyncEstablecimientoAsignaturas::class)->sincronizarAulasDeEquivalencia($fila->fresh(), null);

        $this->actingAs($admin)
            ->withSession(activeContextSession($oferta, $periodo))
            ->putJson(route('Admin.asignaturas.equivalencia.update', $oferta), [
                'asignatura_id' => $asignatura->id,
                'grado_id' => $estructura['grado']->id,
                'equivalencia_id' => null,
            ])
            ->assertOk()
            ->assertJsonPath('equivalencia_id', null);

        $fila->refresh();

        expect($fila->equivalencia_id)->toBeNull()
            ->and($fila->usa_tabla_equivalencias)->toBeFalse();
        $this->assertDatabaseMissing('establecimiento_aula_asignatura_equivalencias', [
            'establecimiento_aula_id' => $aula->id,
            'establecimiento_asignatura_id' => $fila->id,
        ]);
    });

    it('returns 404 when assigning a table on another establishment', function () {
        $admin = adminOf(Establecimiento::factory()->create());
        $ajena = ofertaDe(Establecimiento::factory()->create());

        $this->actingAs($admin)
            ->putJson(route('Admin.asignaturas.equivalencia.update', $ajena), [
                'asignatura_id' => 1,
                'grado_id' => 1,
            ])
            ->assertNotFound();
    });

    it('redirects guests to login', function () {
        $oferta = ofertaDe(Establecimiento::factory()->create());

        $this->put(route('Admin.asignaturas.equivalencia.update', $oferta), [])
            ->assertRedirect(route('login'));
    });

    it('forbids a teacher from assigning an equivalence table', function () {
        $establecimiento = Establecimiento::factory()->create();
        $oferta = ofertaDe($establecimiento);
        $docente = assignRole(User::factory()->create([
            'establecimiento_id' => $establecimiento->id,
        ]), Role::Docente);

        $this->actingAs($docente)
            ->putJson(route('Admin.asignaturas.equivalencia.update', $oferta), [
                'asignatura_id' => 1,
                'grado_id' => 1,
            ])
            ->assertForbidden();
    });
});
