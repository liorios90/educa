<?php

use App\Enums\Role;
use App\Enums\TipoCalificacion;
use App\Models\Establecimiento;
use App\Models\EstablecimientoModalidadJornada;
use App\Models\Sys_Area;
use App\Models\Sys_Asignatura;
use App\Models\Sys_Grado;
use App\Models\Sys_Nivel;
use App\Models\Sys_Subnivel;
use App\Models\User;
use App\Services\SyncEstablecimientoEstructura;

/**
 * @return array{establecimiento: Establecimiento, admin: User, oferta: EstablecimientoModalidadJornada, nivel: Sys_Nivel, subnivel: Sys_Subnivel, grado: Sys_Grado, area: Sys_Area, asignatura: Sys_Asignatura}
 */
function jornadaSinEstructura(array $nombres = [], bool $ambitos = false): array
{
    $establecimiento = Establecimiento::factory()->create();
    $admin = adminOf($establecimiento);
    $oferta = ofertaDe($establecimiento);
    periodoActivoDe($oferta);
    $catalogo = catalogoEstructura([
        'nivel' => $nombres['nivel'] ?? 'Educación General Básica',
        'subnivel' => $nombres['subnivel'] ?? 'Básica Elemental',
        'grado' => $nombres['grado'] ?? 'Segundo EGB',
    ]);
    $catalogo['subnivel']->update([
        'usa_ambitos' => $ambitos,
        'tipo_calificacion' => $ambitos ? TipoCalificacion::Cualitativa : TipoCalificacion::Cuantitativa,
        'califica_por_destrezas' => $ambitos,
    ]);
    $area = Sys_Area::factory()->for($catalogo['subnivel'], 'subnivel')->create([
        'nombre' => $nombres['area'] ?? 'Matemática',
        'es_tecnica' => false,
    ]);
    $asignatura = Sys_Asignatura::factory()->for($area, 'area')->create([
        'nombre' => $nombres['asignatura'] ?? 'Matemática',
    ]);

    return [
        'establecimiento' => $establecimiento,
        'admin' => $admin,
        'oferta' => $oferta,
        'nivel' => $catalogo['nivel'],
        'subnivel' => $catalogo['subnivel']->fresh(),
        'grado' => $catalogo['grado'],
        'area' => $area,
        'asignatura' => $asignatura,
    ];
}

describe('inicio', function () {
    it('shows the structure assistant when the administrator has not created the offer structure', function () {
        $jornada = jornadaSinEstructura();

        $this->actingAs($jornada['admin'])
            ->get(route('dashboard'))
            ->assertSee('Asistente de estructura')
            ->assertSee('Elija los niveles que ofrece esta jornada.')
            ->assertSee('Elija los subniveles de los niveles marcados.')
            ->assertSee('Marque los grados que ofrece cada subnivel.')
            ->assertSee('Marque las asignaturas del catálogo ministerial')
            ->assertSee('Estos subniveles se organizan por ámbitos.')
            ->assertSee('Educación General Básica')
            ->assertSee('Básica Elemental')
            ->assertSee('Por áreas')
            ->assertSee('Segundo EGB')
            ->assertSee('Matemática');
    });

    it('hides the assistant when the offer already has grades', function () {
        $jornada = jornadaSinEstructura();
        app(SyncEstablecimientoEstructura::class)->handle(
            $jornada['establecimiento'],
            $jornada['oferta'],
            [$jornada['grado']->id],
        );

        $this->actingAs($jornada['admin'])
            ->get(route('dashboard'))
            ->assertDontSee('Asistente de estructura');
    });

    it('hides the assistant from secretaries', function () {
        $jornada = jornadaSinEstructura();
        $secretaria = secretariaOf($jornada['establecimiento']);

        $this->actingAs($secretaria)
            ->get(route('dashboard'))
            ->assertDontSee('Asistente de estructura');
    });

    it('hides the assistant when the establishment has no offer', function () {
        $admin = adminOf(Establecimiento::factory()->create());

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertDontSee('Asistente de estructura');
    });

    it('escapes the catalog name in the assistant', function () {
        $jornada = jornadaSinEstructura([
            'nivel' => "<script>alert('xss')</script>",
        ]);

        $this->actingAs($jornada['admin'])
            ->get(route('dashboard'))
            ->assertSee("<script>alert('xss')</script>")
            ->assertDontSee("<script>alert('xss')</script>", false);
    });

    it('explains when the national catalog is empty', function () {
        $establecimiento = Establecimiento::factory()->create();
        $admin = adminOf($establecimiento);
        periodoActivoDe(ofertaDe($establecimiento));

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertSee('Asistente de estructura')
            ->assertSee('Sistemas aún no ha definido el catálogo nacional de niveles, subniveles y grados.');
    });
});

describe('store', function () {
    it('saves grades, ministerial subjects and an establishment subject', function () {
        $jornada = jornadaSinEstructura();

        $this->actingAs($jornada['admin'])
            ->post(route('Admin.asistente-estructura.store'), [
                'paso' => 'areas',
                'grados' => [$jornada['grado']->id],
                'nombre_grados' => [$jornada['grado']->id => '  Segundo A  '],
                'nombre_subniveles' => [$jornada['subnivel']->id => 'Elemental'],
                'asignaturas' => [
                    $jornada['asignatura']->id => [$jornada['grado']->id],
                ],
                'propias' => [
                    'robotica' => [
                        'nombre' => 'Robótica',
                        'area_id' => $jornada['area']->id,
                        'tipo' => 'optativa',
                        'grados' => [$jornada['grado']->id],
                        'figura_profesional_id' => 999,
                    ],
                ],
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'estructura-inicial-creada');

        $grado = $jornada['oferta']->grados()->whereKey($jornada['grado']->id)->first();
        $subnivel = $jornada['oferta']->subniveles()->whereKey($jornada['subnivel']->id)->first();
        $propia = $jornada['oferta']->asignaturasPropias()->first();

        expect($grado?->pivot->nombre)->toBe('Segundo A')
            ->and($subnivel?->pivot->nombre)->toBe('Elemental')
            ->and($jornada['oferta']->niveles()->whereKey($jornada['nivel']->id)->exists())->toBeTrue()
            ->and($jornada['oferta']->malla()->where('asignatura_id', $jornada['asignatura']->id)->where('grado_id', $jornada['grado']->id)->exists())->toBeTrue()
            ->and($propia?->nombre)->toBe('Robótica')
            ->and($propia?->figura_profesional_id)->toBeNull()
            ->and($jornada['oferta']->malla()->where('asignatura_propia_id', $propia?->id)->where('grado_id', $jornada['grado']->id)->exists())->toBeTrue();
    });

    it('saves ambitos subjects with the subnivel grading scale', function () {
        $jornada = jornadaSinEstructura(['area' => 'Identidad', 'asignatura' => 'Convivencia'], ambitos: true);

        $this->actingAs($jornada['admin'])
            ->post(route('Admin.asistente-estructura.store'), [
                'paso' => 'ambitos',
                'grados' => [$jornada['grado']->id],
                'asignaturas' => [
                    $jornada['asignatura']->id => [$jornada['grado']->id],
                ],
            ])
            ->assertRedirect(route('dashboard'));

        $malla = $jornada['oferta']->malla()->where('asignatura_id', $jornada['asignatura']->id)->first();

        expect($malla?->tipo_calificacion)->toBe(TipoCalificacion::Cualitativa)
            ->and($malla?->califica_por_destrezas)->toBeTrue();
    });

    it('does not change the structure of another establishment', function () {
        $jornada = jornadaSinEstructura();
        $ajena = jornadaSinEstructura([
            'nivel' => 'Bachillerato',
            'subnivel' => 'BGU',
            'grado' => 'Primero BGU',
            'area' => 'Lengua',
            'asignatura' => 'Lengua y Literatura',
        ]);

        $this->actingAs($jornada['admin'])
            ->post(route('Admin.asistente-estructura.store'), [
                'grados' => [$jornada['grado']->id],
                'asignaturas' => [
                    $jornada['asignatura']->id => [$jornada['grado']->id],
                ],
            ])
            ->assertRedirect(route('dashboard'));

        expect($jornada['oferta']->grados()->pluck('sys_grados.id')->all())->toBe([$jornada['grado']->id])
            ->and($ajena['oferta']->grados()->pluck('sys_grados.id')->all())->toBe([]);
    });

    it('saves the same grades on several subjects', function () {
        $jornada = jornadaSinEstructura();
        $lengua = Sys_Asignatura::factory()->for($jornada['area'], 'area')->create(['nombre' => 'Lengua']);

        $this->actingAs($jornada['admin'])
            ->post(route('Admin.asistente-estructura.store'), [
                'grados' => [$jornada['grado']->id],
                'asignaturas' => [
                    $jornada['asignatura']->id => [$jornada['grado']->id],
                    $lengua->id => [$jornada['grado']->id],
                ],
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'estructura-inicial-creada');

        expect($jornada['oferta']->malla()->count())->toBe(2);
    });

    it('rejects a subject from another subnivel', function () {
        $jornada = jornadaSinEstructura();
        $otro = catalogoEstructura([
            'nivel' => 'Bachillerato',
            'subnivel' => 'BGU',
            'grado' => 'Primero BGU',
        ]);
        $area = Sys_Area::factory()->for($otro['subnivel'], 'subnivel')->create(['es_tecnica' => false]);
        $asignatura = Sys_Asignatura::factory()->for($area, 'area')->create();

        $this->actingAs($jornada['admin'])
            ->from(route('dashboard'))
            ->post(route('Admin.asistente-estructura.store'), [
                'grados' => [$jornada['grado']->id],
                'asignaturas' => [
                    $asignatura->id => [$jornada['grado']->id],
                ],
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors([
                'asignaturas' => 'Cada asignatura debe pertenecer al mismo subnivel del grado seleccionado.',
            ]);

        expect($jornada['oferta']->grados()->exists())->toBeFalse();
    });

    it('requires a ministerial or establishment subject when the catalog has areas', function () {
        $jornada = jornadaSinEstructura();

        $this->actingAs($jornada['admin'])
            ->from(route('dashboard'))
            ->post(route('Admin.asistente-estructura.store'), [
                'grados' => [$jornada['grado']->id],
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors([
                'asignaturas' => 'Elija al menos una asignatura del catálogo ministerial o cree una del establecimiento.',
            ]);
    });

    it('requires an ambito when the selected subnivel is organized by ambitos', function () {
        $jornada = jornadaSinEstructura(ambitos: true);

        $this->actingAs($jornada['admin'])
            ->from(route('dashboard'))
            ->post(route('Admin.asistente-estructura.store'), [
                'grados' => [$jornada['grado']->id],
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors([
                'ambitos' => 'Elija al menos un ámbito del catálogo ministerial o cree uno del establecimiento.',
            ]);
    });

    it('requires at least one grade', function () {
        $jornada = jornadaSinEstructura();

        $this->actingAs($jornada['admin'])
            ->from(route('dashboard'))
            ->post(route('Admin.asistente-estructura.store'), [])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors([
                'grados' => 'Elija al menos un grado para continuar.',
            ]);
    });

    it('forbids saving again after the structure exists', function () {
        $jornada = jornadaSinEstructura();
        app(SyncEstablecimientoEstructura::class)->handle(
            $jornada['establecimiento'],
            $jornada['oferta'],
            [$jornada['grado']->id],
        );

        $this->actingAs($jornada['admin'])
            ->post(route('Admin.asistente-estructura.store'), [
                'grados' => [$jornada['grado']->id],
                'asignaturas' => [
                    $jornada['asignatura']->id => [$jornada['grado']->id],
                ],
            ])
            ->assertForbidden();

        expect($jornada['oferta']->malla()->exists())->toBeFalse();
    });

    it('forbids users without the administrator role', function (Role $role) {
        $user = assignRole(User::factory()->create(), $role);

        $this->actingAs($user)
            ->post(route('Admin.asistente-estructura.store'), [])
            ->assertForbidden();
    })->with([
        'secretaría' => Role::Secretaria,
        'sistemas' => Role::Sistemas,
    ]);

    it('forbids an administrator without an establishment', function () {
        $admin = assignRole(User::factory()->create(['establecimiento_id' => null]), Role::Admin);

        $this->actingAs($admin)
            ->post(route('Admin.asistente-estructura.store'), [])
            ->assertForbidden();
    });

    it('redirects guests to login', function () {
        $this->post(route('Admin.asistente-estructura.store'))
            ->assertRedirect(route('login'));
    });
});
