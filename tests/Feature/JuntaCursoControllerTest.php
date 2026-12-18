<?php

use App\Enums\EstadoAsistencia;
use App\Enums\Role;
use App\Models\EstablecimientoAsistencia;
use App\Models\User;

/**
 * @param  array<string, mixed>  $escenario
 */
function docenteDelActa(array $escenario): User
{
    $docente = assignRole(User::factory()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'name' => 'Ana Perez',
    ]), Role::Docente);
    $escenario['empleado']->persona->update(['user_id' => $docente->id]);

    return $docente;
}

/**
 * @return array<string, mixed>
 */
function actaConNotas(): array
{
    $escenario = escenarioLibreta();
    $docente = docenteDelActa($escenario);
    $bajo = alumnoDelEstablecimiento($escenario['establecimiento'], 'Herrera');
    $alto = alumnoDelEstablecimiento($escenario['establecimiento'], 'Castro');
    matricularAlumnoLibreta($escenario['aula'], $bajo);
    matricularAlumnoLibreta($escenario['aula'], $alto);
    ['detalle' => $detalle] = asignarTipoInsumoLibreta($escenario);
    actividadLibreta($escenario, $detalle, $bajo, 'Tarea 1', '6.00');
    actividadLibreta($escenario, $detalle, $alto, 'Tarea 1', '10.00');
    EstablecimientoAsistencia::factory()->create([
        'establecimiento_id' => $escenario['establecimiento']->id,
        'alumno_id' => $bajo->id,
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'fecha' => '2026-10-01',
        'estado' => EstadoAsistencia::Falta,
    ]);

    return [
        ...$escenario,
        'docente' => $docente,
    ];
}

/**
 * @param  array<string, mixed>  $escenario
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function parametrosActa(array $escenario, array $extra = []): array
{
    return [
        'establecimiento_aula_id' => $escenario['aula']->id,
        'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        'fecha' => '2026-12-17',
        'acuerdos' => 'Refuerzo para Herrera en Matemática.',
        ...$extra,
    ];
}

it('asks the teacher for the classroom and the meeting data', function () {
    $escenario = actaConNotas();

    $this->actingAs($escenario['docente'])
        ->get(route('Docente.juntas.index'))
        ->assertOk()
        ->assertSee('Junta de curso')
        ->assertSee('Fecha de la junta')
        ->assertSee('Acuerdos de la junta')
        ->assertSee('Descargar Excel')
        ->assertSee('8vo Básica')
        ->assertDontSee('Acta de la Junta de Docentes de Grado o Curso');
});

it('prints the course meeting report with the quimestral recommendation', function () {
    $escenario = actaConNotas();
    $sinNota = alumnoDelEstablecimiento($escenario['establecimiento'], 'Naranjo');
    matricularAlumnoLibreta($escenario['aula'], $sinNota);

    $this->actingAs($escenario['docente'])
        ->get(route('Docente.juntas.index', parametrosActa($escenario)))
        ->assertOk()
        ->assertSee('Acta de la Junta de Docentes de Grado o Curso')
        ->assertSee('Ministerio de Educación')
        ->assertSee('17/12/2026')
        ->assertSee('Herrera Ana')
        ->assertSee('4.20')
        ->assertSee('Está próximo a alcanzar los aprendizajes requeridos')
        ->assertSee('Refuerzo pedagógico')
        ->assertSee('Castro Ana')
        ->assertSee('7.00')
        ->assertSee('Alcanza los aprendizajes requeridos')
        ->assertSee('Continúa el proceso')
        ->assertSee('Naranjo Ana')
        ->assertSee('Sin calificaciones registradas')
        ->assertSee('Refuerzo para Herrera en Matemática.')
        ->assertSee('Art. 194')
        ->assertSee('Art. 197')
        ->assertSee('10%')
        ->assertSee('Imprimir');
});

it('downloads the course meeting report as excel', function () {
    $escenario = actaConNotas();

    $filas = filasExcel(
        $this->actingAs($escenario['docente'])
            ->get(route('Docente.juntas.index', parametrosActa($escenario, ['formato' => 'excel']))),
        'acta-junta-de-curso.xlsx',
    );
    $herrera = collect($filas)->first(fn (array $fila): bool => $fila['values']['estudiante'] === 'Herrera Ana');
    $castro = collect($filas)->first(fn (array $fila): bool => $fila['values']['estudiante'] === 'Castro Ana');

    expect($herrera)->not->toBeNull()
        ->and($herrera['values']['promedio'])->toBe('4.20')
        ->and($herrera['values']['recomendación'])->toBe('Refuerzo pedagógico')
        ->and($herrera['values']['faltas_injustificadas'])->toBe('1')
        ->and($herrera['values']['fecha_de_la_junta'])->toBe('17/12/2026')
        ->and($herrera['values']['acuerdos'])->toBe('Refuerzo para Herrera en Matemática.')
        ->and($castro['values']['promedio'])->toBe('7.00')
        ->and($castro['values']['recomendación'])->toBe('Continúa el proceso');
});

it('recommends qualitative follow-up when the grade uses learning areas', function () {
    $escenario = actaConNotas();
    $escenario['aula']->establecimientoGrado->subnivel->update(['usa_ambitos' => true]);

    $this->actingAs($escenario['docente'])
        ->get(route('Docente.juntas.index', parametrosActa($escenario)))
        ->assertOk()
        ->assertSee('Seguimiento cualitativo')
        ->assertViewHas('acta', function (array $acta): bool {
            return $acta['estudiantes'] !== []
                && collect($acta['estudiantes'])->every(
                    fn (array $estudiante): bool => $estudiante['recomendacion'] === 'Seguimiento cualitativo',
                );
        });
});

it('requires the meeting date', function () {
    $escenario = actaConNotas();

    $this->actingAs($escenario['docente'])
        ->from(route('Docente.juntas.index'))
        ->get(route('Docente.juntas.index', [
            'establecimiento_aula_id' => $escenario['aula']->id,
            'establecimiento_periodo_ciclo_id' => $escenario['ciclo']->id,
        ]))
        ->assertRedirect(route('Docente.juntas.index'))
        ->assertSessionHasErrors([
            'fecha' => 'Indica la fecha de la junta.',
        ]);
});

it('rejects agreements longer than 2000 characters', function () {
    $escenario = actaConNotas();

    $this->actingAs($escenario['docente'])
        ->from(route('Docente.juntas.index'))
        ->get(route('Docente.juntas.index', parametrosActa($escenario, [
            'acuerdos' => str_repeat('a', 2001),
        ])))
        ->assertRedirect(route('Docente.juntas.index'))
        ->assertSessionHasErrors([
            'acuerdos' => 'Los acuerdos no pueden pasar de 2000 caracteres.',
        ]);
});

it('redirects guests to the login page', function () {
    $this->get(route('Docente.juntas.index'))
        ->assertRedirect(route('login'));
});

it('forbids a user who is not a teacher', function () {
    $escenario = escenarioLibreta();

    $this->actingAs($escenario['secretaria'])
        ->get(route('Docente.juntas.index'))
        ->assertForbidden();
});

it('hides a classroom that is not assigned to the teacher', function () {
    $escenario = actaConNotas();
    $ajena = escenarioLibreta(['grado' => '9no Básica']);

    $this->actingAs($escenario['docente'])
        ->get(route('Docente.juntas.index', parametrosActa($ajena)))
        ->assertNotFound();
});
