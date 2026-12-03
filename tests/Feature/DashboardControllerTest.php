<?php

use App\Enums\Role;
use App\Models\Establecimiento;
use App\Models\EstablecimientoTarea;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

it('shows a card for each child on the parent home and opens that child grades', function () {
    $escenario = escenarioLibreta();
    $primero = alumnoDelEstablecimiento($escenario['establecimiento'], 'Aldaz');
    $segundo = alumnoDelEstablecimiento($escenario['establecimiento'], 'Benítez');
    matricularAlumnoLibreta($escenario['aula'], $primero);
    matricularAlumnoLibreta($escenario['aula'], $segundo);
    alumnoDelEstablecimiento($escenario['establecimiento'], 'Paz');
    $padre = cuentaPadreDe($escenario['establecimiento'], $primero, $segundo);

    $this->actingAs($padre)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Mis hijos')
        ->assertSee('Aldaz Ana')
        ->assertSee('Benítez Ana')
        ->assertSee('8vo Básica A')
        ->assertSee('Ver notas')
        ->assertSee('Comportamiento')
        ->assertSee('Asistencia')
        ->assertSee(route('notas.index', ['alumno_id' => $primero->id]), false)
        ->assertSee(route('notas.index', ['alumno_id' => $segundo->id]), false)
        ->assertSee(route('notas.comportamiento', ['alumno_id' => $primero->id]), false)
        ->assertSee(route('notas.asistencia', ['alumno_id' => $primero->id]), false)
        ->assertDontSee('Paz')
        ->assertDontSee('Tareas de esta semana')
        ->assertSee('Sin tareas que venzan esta semana.');

    $this->actingAs($padre)
        ->get(route('notas.index', ['alumno_id' => $primero->id]))
        ->assertOk()
        ->assertSee('Aldaz Ana')
        ->assertSee('Consultando');
});

it('explains on inicio when a parent has no linked children', function () {
    $establecimiento = Establecimiento::factory()->create();
    $padre = cuentaPadreDe($establecimiento);

    $this->actingAs($padre)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Mis hijos')
        ->assertSee('No encontramos un estudiante vinculado a tu cuenta. Comunícate con el colegio para revisar el registro.');
});

it('does not show children cards on inicio for an administrator', function () {
    $admin = adminOf(Establecimiento::factory()->create(['nombre' => 'UE Los Andes']));

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('UE Los Andes')
        ->assertDontSee('Mis hijos')
        ->assertDontSee('Tareas de esta semana');
});

it('shows the student a card with homework due this week', function () {
    $this->travelTo(Carbon::parse('2026-12-02'));
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Herrera');
    $companero = alumnoDelEstablecimiento($escenario['establecimiento'], 'Castro');
    matricularAlumnoLibreta($escenario['aula'], $alumno);
    matricularAlumnoLibreta($escenario['aula'], $companero);
    $cuenta = cuentaAlumnoDe($alumno, $escenario['establecimiento']);
    $lunes = Carbon::parse('2026-12-02')->startOfWeek(Carbon::MONDAY);
    $domingo = Carbon::parse('2026-12-02')->endOfWeek(Carbon::SUNDAY);
    $deEstaSemana = EstablecimientoTarea::factory()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'empleado_id' => $escenario['empleado']->id,
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'nombre' => 'Ensayo semanal',
        'fecha_inicio' => $lunes->copy()->subDays(10)->toDateString(),
        'fecha_fin' => $lunes->copy()->addDays(2)->toDateString(),
    ]);
    $deEstaSemana->destinatarios()->create(['alumno_id' => $alumno->id]);
    $siguiente = EstablecimientoTarea::factory()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'empleado_id' => $escenario['empleado']->id,
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'nombre' => 'Tarea de la otra semana',
        'fecha_inicio' => $domingo->toDateString(),
        'fecha_fin' => $domingo->copy()->addDay()->toDateString(),
    ]);
    $siguiente->destinatarios()->create(['alumno_id' => $alumno->id]);
    $ajena = EstablecimientoTarea::factory()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'empleado_id' => $escenario['empleado']->id,
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'nombre' => 'Tarea del compañero',
        'fecha_inicio' => $lunes->toDateString(),
        'fecha_fin' => $lunes->copy()->addDays(2)->toDateString(),
    ]);
    $ajena->destinatarios()->create(['alumno_id' => $companero->id]);

    $this->actingAs($cuenta)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Tareas de esta semana')
        ->assertSee('Ensayo semanal')
        ->assertSee('Matemática')
        ->assertSee('Vence el '.$lunes->copy()->addDays(2)->format('d/m/Y'))
        ->assertSee(route('alumno.tareas.show', $deEstaSemana), false)
        ->assertDontSee('Tarea de la otra semana')
        ->assertDontSee('Tarea del compañero')
        ->assertDontSee('Mis hijos');
});

it('shows a parent only the homework due this week for each child', function () {
    $this->travelTo(Carbon::parse('2026-12-02'));
    $escenario = escenarioLibreta();
    $hijo = alumnoDelEstablecimiento($escenario['establecimiento'], 'Aldaz');
    $otro = alumnoDelEstablecimiento($escenario['establecimiento'], 'Benítez');
    matricularAlumnoLibreta($escenario['aula'], $hijo);
    matricularAlumnoLibreta($escenario['aula'], $otro);
    $padre = cuentaPadreDe($escenario['establecimiento'], $hijo, $otro);
    $lunes = Carbon::parse('2026-12-02')->startOfWeek(Carbon::MONDAY);
    $domingo = Carbon::parse('2026-12-02')->endOfWeek(Carbon::SUNDAY);
    $deEstaSemana = EstablecimientoTarea::factory()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'empleado_id' => $escenario['empleado']->id,
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'nombre' => 'Ensayo de Aldaz',
        'descripcion' => '<p>Lee el capítulo 4.</p>',
        'fecha_inicio' => $lunes->copy()->subDays(3)->toDateString(),
        'fecha_fin' => $lunes->copy()->addDays(2)->toDateString(),
    ]);
    $deEstaSemana->destinatarios()->create(['alumno_id' => $hijo->id]);
    $deOtroHijo = EstablecimientoTarea::factory()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'empleado_id' => $escenario['empleado']->id,
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'nombre' => 'Ensayo de Benítez',
        'fecha_inicio' => $lunes->toDateString(),
        'fecha_fin' => $lunes->copy()->addDays(2)->toDateString(),
    ]);
    $deOtroHijo->destinatarios()->create(['alumno_id' => $otro->id]);
    $siguiente = EstablecimientoTarea::factory()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'empleado_id' => $escenario['empleado']->id,
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_asignatura_id' => $escenario['malla']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'nombre' => 'Tarea de la otra semana',
        'fecha_inicio' => $domingo->toDateString(),
        'fecha_fin' => $domingo->copy()->addDay()->toDateString(),
    ]);
    $siguiente->destinatarios()->create(['alumno_id' => $hijo->id]);

    $this->actingAs($padre)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Tareas que vencen esta semana')
        ->assertSee('Ensayo de Aldaz')
        ->assertSee('Ensayo de Benítez')
        ->assertSee('Matemática')
        ->assertSee(route('notas.tareas.show', ['tarea' => $deEstaSemana, 'alumno_id' => $hijo->id]), false)
        ->assertSee(route('notas.tareas.show', ['tarea' => $deOtroHijo, 'alumno_id' => $otro->id]), false)
        ->assertDontSee(route('notas.tareas.show', ['tarea' => $deEstaSemana, 'alumno_id' => $otro->id]), false)
        ->assertDontSee('Tarea de la otra semana')
        ->assertDontSee('Enviar entrega');

    $this->actingAs($padre)
        ->get(route('notas.tareas.show', ['tarea' => $deEstaSemana, 'alumno_id' => $hijo->id]))
        ->assertOk()
        ->assertSee('Ensayo de Aldaz')
        ->assertSee('Aldaz Ana')
        ->assertSee('Lee el capítulo 4.')
        ->assertDontSee('Enviar entrega')
        ->assertDontSee('Actualizar entrega');

    $this->actingAs($padre)
        ->get(route('notas.tareas.show', ['tarea' => $deEstaSemana, 'alumno_id' => $otro->id]))
        ->assertNotFound();

    $this->actingAs($padre)
        ->get(route('notas.tareas.show', ['tarea' => $siguiente, 'alumno_id' => $hijo->id]))
        ->assertNotFound();

    $this->actingAs(cuentaAlumnoDe($hijo, $escenario['establecimiento']))
        ->get(route('notas.tareas.show', ['tarea' => $deEstaSemana, 'alumno_id' => $hijo->id]))
        ->assertForbidden();
});

it('explains when the student has no homework due this week', function () {
    $escenario = escenarioLibreta();
    $alumno = alumnoDelEstablecimiento($escenario['establecimiento'], 'Herrera');
    $cuenta = cuentaAlumnoDe($alumno, $escenario['establecimiento']);

    $this->actingAs($cuenta)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Tareas de esta semana')
        ->assertSee('No tienes tareas que venzan esta semana.');
});

it('redirects guests from the dashboard to login', function () {
    $this->get(route('dashboard'))
        ->assertRedirect(route('login'));
});

it('shows the establishment name and logo on inicio for administrators', function () {
    Storage::fake('public');
    Storage::disk('public')->put('establecimientos/logos/dm2.jpeg', 'sistemas-logo');
    Storage::disk('public')->put('establecimientos/logos/ue-andes.png', 'logo-content');

    $establecimiento = Establecimiento::factory()->create([
        'nombre' => 'UE Los Andes',
        'codigo_amie' => '17H00001',
        'regimen' => 'Sierra',
        'logo' => 'establecimientos/logos/ue-andes.png',
    ]);
    $user = assignRole(User::factory()->create([
        'establecimiento_id' => $establecimiento->id,
    ]), Role::Admin);

    $response = $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('UE Los Andes')
        ->assertSee('Código AMIE 17H00001')
        ->assertSee('Régimen Sierra')
        ->assertSee('/storage/establecimientos/logos/ue-andes.png', false)
        ->assertSee('alt="Logo de UE Los Andes"', false)
        ->assertDontSee('/storage/establecimientos/logos/dm2.jpeg', false);

    expect(substr_count($response->getContent(), '/storage/establecimientos/logos/ue-andes.png'))->toBe(1);
});

it('shows a monogram when the administrator establishment has no logo file', function () {
    Storage::fake('public');

    $establecimiento = Establecimiento::factory()->create([
        'nombre' => 'Unidad Educativa Cotopaxi',
        'logo' => 'establecimientos/logos/faltante.png',
    ]);
    $user = assignRole(User::factory()->create([
        'establecimiento_id' => $establecimiento->id,
    ]), Role::Admin);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Unidad Educativa Cotopaxi')
        ->assertSee('UE')
        ->assertDontSee('/storage/establecimientos/logos/faltante.png', false);
});

it('escapes the establishment name on inicio', function () {
    Storage::fake('public');

    $establecimiento = Establecimiento::factory()->create([
        'nombre' => "<script>alert('xss')</script>",
        'logo' => 'establecimientos/logos/faltante.png',
    ]);
    $user = assignRole(User::factory()->create([
        'establecimiento_id' => $establecimiento->id,
    ]), Role::Admin);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee("<script>alert('xss')</script>")
        ->assertDontSee("<script>alert('xss')</script>", false);
});

it('does not show another establishment on inicio for systems users', function () {
    Establecimiento::factory()->create(['nombre' => 'UE Los Andes']);
    $user = assignRole(User::factory()->create(), Role::Sistemas);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Sistemas')
        ->assertDontSee('UE Los Andes');
});

it('shows the sistemas logo on inicio for systems users', function () {
    Storage::fake('public');
    Storage::disk('public')->put('establecimientos/logos/dm2.jpeg', 'logo-content');
    Storage::disk('public')->put('establecimientos/logos/ue-andes.png', 'school-logo');
    $establecimiento = Establecimiento::factory()->create([
        'nombre' => 'UE Los Andes',
        'logo' => 'establecimientos/logos/ue-andes.png',
    ]);
    $user = assignRole(User::factory()->create([
        'establecimiento_id' => $establecimiento->id,
    ]), Role::Sistemas);

    $response = $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('/storage/establecimientos/logos/dm2.jpeg', false)
        ->assertSee('alt="Logo de Sistemas"', false)
        ->assertSee('Sistemas')
        ->assertDontSee('UE Los Andes')
        ->assertDontSee('/storage/establecimientos/logos/ue-andes.png', false);

    expect(substr_count($response->getContent(), '/storage/establecimientos/logos/dm2.jpeg'))->toBe(1);
});

it('shows the establishment logo on inicio for secretaries', function () {
    Storage::fake('public');
    Storage::disk('public')->put('establecimientos/logos/dm2.jpeg', 'sistemas-logo');
    Storage::disk('public')->put('establecimientos/logos/ue-andes.png', 'school-logo');

    $establecimiento = Establecimiento::factory()->create([
        'nombre' => 'UE Los Andes',
        'logo' => 'establecimientos/logos/ue-andes.png',
    ]);
    $user = assignRole(User::factory()->create([
        'establecimiento_id' => $establecimiento->id,
    ]), Role::Secretaria);

    $response = $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('UE Los Andes')
        ->assertSee('/storage/establecimientos/logos/ue-andes.png', false)
        ->assertDontSee('/storage/establecimientos/logos/dm2.jpeg', false)
        ->assertDontSee('alt="Logo de Sistemas"', false);

    expect(substr_count($response->getContent(), '/storage/establecimientos/logos/ue-andes.png'))->toBe(1);
});

it('shows only the logo of the active role for a multi-role user', function (Role $activeRole, string $visibleLogo, string $hiddenLogo, string $hiddenText) {
    Storage::fake('public');
    Storage::disk('public')->put('establecimientos/logos/dm2.jpeg', 'sistemas-logo');
    Storage::disk('public')->put('establecimientos/logos/ue-andes.png', 'school-logo');

    $establecimiento = Establecimiento::factory()->create([
        'nombre' => 'UE Los Andes',
        'logo' => 'establecimientos/logos/ue-andes.png',
    ]);
    $user = User::factory()->create([
        'establecimiento_id' => $establecimiento->id,
    ]);
    assignRole($user, Role::Admin);
    assignRole($user, Role::Sistemas);

    $this->actingAs($user)
        ->post(route('role.store'), ['role' => $activeRole->value])
        ->assertRedirect();

    $response = $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee($visibleLogo, false)
        ->assertDontSee($hiddenLogo, false)
        ->assertDontSee($hiddenText);

    expect(substr_count($response->getContent(), $visibleLogo))->toBe(1);
})->with([
    'sistemas' => [Role::Sistemas, '/storage/establecimientos/logos/dm2.jpeg', '/storage/establecimientos/logos/ue-andes.png', 'UE Los Andes'],
    'administrador' => [Role::Admin, '/storage/establecimientos/logos/ue-andes.png', '/storage/establecimientos/logos/dm2.jpeg', 'Logo de Sistemas'],
]);
