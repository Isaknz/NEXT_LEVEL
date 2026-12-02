<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\Caja;
use App\Models\CicloAcademia;
use App\Models\ConceptoCobro;
use App\Models\CuentaPorCobrar;
use App\Models\Facultad;
use App\Models\Grado;
use App\Models\Matricula;
use App\Models\Nivel;
use App\Models\Pago;
use App\Models\PeriodoAcademico;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MatriculaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_can_create_matricula(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $nivel = Nivel::factory()->create();

        $response = $this->post('/matriculas', [
            'codigo' => 'MAT-TEST-001',
            'id_alumno' => Alumno::factory()->create()->id_alumno,
            'id_periodo' => PeriodoAcademico::factory()->create()->id_periodo,
            'id_nivel' => $nivel->id_nivel,
            'modalidad' => 'ESCOLAR',
            'id_grado' => Grado::factory()->create(['id_nivel' => $nivel->id_nivel])->id_grado,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'NUEVO',
            'estado' => 'ACTIVA',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('matriculas', ['codigo' => 'MAT-TEST-001']);
    }

    public function test_los_pagos_iniciales_enviados_por_post_no_crean_pagos_huerfanos(): void
    {
        $this->actingAs(User::factory()->create());

        $nivel = Nivel::factory()->create();

        $response = $this->post('/matriculas', [
            'codigo' => 'MAT-PAGO-INICIAL',
            'id_alumno' => Alumno::factory()->create()->id_alumno,
            'id_periodo' => PeriodoAcademico::factory()->create()->id_periodo,
            'id_nivel' => $nivel->id_nivel,
            'modalidad' => 'ESCOLAR',
            'id_grado' => Grado::factory()->create(['id_nivel' => $nivel->id_nivel])->id_grado,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'NUEVO',
            'estado' => 'ACTIVA',
            'pagos_iniciales' => [
                ['id_caja' => 999999, 'monto' => -50, 'metodo_pago' => 'EFECTIVO'],
            ],
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('matriculas', ['codigo' => 'MAT-PAGO-INICIAL']);
        $this->assertSame(0, Pago::count());
    }

    public function test_crea_al_alumno_y_la_matricula_en_una_sola_transaccion(): void
    {
        $this->actingAs(User::factory()->create());

        $nivel = Nivel::factory()->create();

        $response = $this->post('/matriculas', [
            'codigo' => 'MAT-ALUMNO-NUEVO',
            'alumno_nombres' => 'Ana',
            'alumno_apellidos' => 'Pérez',
            'alumno_dni' => '87654321',
            'id_periodo' => PeriodoAcademico::factory()->create()->id_periodo,
            'id_nivel' => $nivel->id_nivel,
            'modalidad' => 'ESCOLAR',
            'id_grado' => Grado::factory()->create(['id_nivel' => $nivel->id_nivel])->id_grado,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'NUEVO',
            'estado' => 'ACTIVA',
        ]);

        $response->assertSessionHasNoErrors();

        $alumno = Alumno::where('dni', '87654321')->firstOrFail();
        $matricula = Matricula::where('codigo', 'MAT-ALUMNO-NUEVO')->firstOrFail();

        $this->assertSame($alumno->id_alumno, $matricula->id_alumno);
    }

    public function test_matricula_with_two_modalities(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $nivel = Nivel::factory()->create();
        $nivelAcademia = Nivel::factory()->create(['codigo' => 'ACA']);
        $periodo = PeriodoAcademico::factory()->create();
        $gradoEscolar = Grado::factory()->create(['id_nivel' => $nivel->id_nivel]);
        $gradoAcademia = Grado::factory()->create(['id_nivel' => $nivel->id_nivel]);

        $alumno = Alumno::factory()->create();

        // El ciclo debe pertenecer al mismo periodo que la matricula: la FK
        // fk_matriculas_ciclo_periodo es compuesta (id_ciclo, id_periodo).
        $ciclo = CicloAcademia::factory()->create([
            'id_periodo' => $periodo->id_periodo,
        ]);

        $this->post('/matriculas', [
            'codigo' => 'MAT-ESC-001',
            'id_alumno' => $alumno->id_alumno,
            'id_periodo' => $periodo->id_periodo,
            'id_nivel' => $nivel->id_nivel,
            'modalidad' => 'ESCOLAR',
            'id_grado' => $gradoEscolar->id_grado,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'NUEVO',
            'estado' => 'ACTIVA',
        ]);

        $alumnoAcademia = Alumno::factory()->create(['modalidad' => 'ACADEMIA']);

        $this->post('/matriculas', [
            'codigo' => 'MAT-ACA-001',
            'id_alumno' => $alumnoAcademia->id_alumno,
            'id_periodo' => $periodo->id_periodo,
            'id_nivel' => $nivelAcademia->id_nivel,
            'modalidad' => 'ACADEMIA',
            'id_ciclo' => $ciclo->id_ciclo,
            'id_grado' => null,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'NUEVO',
            'estado' => 'ACTIVA',
        ]);

        $this->assertDatabaseHas('matriculas', ['codigo' => 'MAT-ESC-001']);
        $this->assertDatabaseHas('matriculas', ['codigo' => 'MAT-ACA-001']);
        $this->assertCount(1, Matricula::where('id_alumno', $alumno->id_alumno)->get());
        $this->assertCount(1, Matricula::where('id_alumno', $alumnoAcademia->id_alumno)->get());
    }

    public function test_rechaza_un_ciclo_de_otro_periodo_en_vez_de_romper_la_fk(): void
    {
        $this->actingAs(User::factory()->create());

        $nivel = Nivel::factory()->create(['codigo' => 'ACA']);
        $periodo = PeriodoAcademico::factory()->create();
        $otroPeriodo = PeriodoAcademico::factory()->create();
        $cicloDeOtroPeriodo = CicloAcademia::factory()->create([
            'id_periodo' => $otroPeriodo->id_periodo,
        ]);

        $this->post('/matriculas', [
            'codigo' => 'MAT-CICLO-CRUZADO',
            'id_alumno' => Alumno::factory()->create(['modalidad' => 'ACADEMIA'])->id_alumno,
            'id_periodo' => $periodo->id_periodo,
            'id_nivel' => $nivel->id_nivel,
            'modalidad' => 'ACADEMIA',
            'id_ciclo' => $cicloDeOtroPeriodo->id_ciclo,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'NUEVO',
            'estado' => 'ACTIVA',
        ])->assertSessionHasErrors('id_ciclo');

        $this->assertDatabaseMissing('matriculas', ['codigo' => 'MAT-CICLO-CRUZADO']);
    }

    public function test_rechaza_un_grado_de_otro_nivel_en_vez_de_romper_la_fk(): void
    {
        $this->actingAs(User::factory()->create());

        $nivel = Nivel::factory()->create();
        $otroNivel = Nivel::factory()->create();
        $gradoDeOtroNivel = Grado::factory()->create([
            'id_nivel' => $otroNivel->id_nivel,
        ]);

        $this->post('/matriculas', [
            'codigo' => 'MAT-GRADO-CRUZADO',
            'id_alumno' => Alumno::factory()->create()->id_alumno,
            'id_periodo' => PeriodoAcademico::factory()->create()->id_periodo,
            'id_nivel' => $nivel->id_nivel,
            'modalidad' => 'ESCOLAR',
            'id_grado' => $gradoDeOtroNivel->id_grado,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'NUEVO',
            'estado' => 'ACTIVA',
        ])->assertSessionHasErrors('id_grado');

        $this->assertDatabaseMissing('matriculas', ['codigo' => 'MAT-GRADO-CRUZADO']);
    }

    public function test_una_matricula_pagada_puede_editarse_sin_cambiar_de_estado(): void
    {
        $this->actingAs(User::factory()->create());

        $matricula = Matricula::factory()->create(['estado' => 'PAGADA']);

        $this->put("/matriculas/{$matricula->id_matricula}", [
            'codigo' => $matricula->codigo,
            'id_alumno' => $matricula->id_alumno,
            'id_periodo' => $matricula->id_periodo,
            'id_nivel' => $matricula->id_nivel,
            'modalidad' => $matricula->modalidad,
            'id_grado' => $matricula->id_grado,
            'id_ciclo' => $matricula->id_ciclo,
            'fecha_matricula' => $matricula->fecha_matricula instanceof \DateTimeInterface
                ? $matricula->fecha_matricula->format('Y-m-d')
                : $matricula->fecha_matricula,
            'tipo_matricula' => $matricula->tipo_matricula,
            'estado' => 'PAGADA',
            'observaciones' => $matricula->observaciones,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('matriculas', [
            'id_matricula' => $matricula->id_matricula,
            'estado' => 'PAGADA',
        ]);
    }

    public function test_no_se_puede_crear_una_matricula_directamente_pagada(): void
    {
        $this->actingAs(User::factory()->create());

        $nivel = Nivel::factory()->create();

        // PAGADA solo la asigna el sistema al saldar las cuentas por cobrar;
        // aceptarla en el formulario falseaba el estado sin pagos reales.
        $response = $this->post('/matriculas', [
            'codigo' => 'MAT-PAGADA-001',
            'id_alumno' => Alumno::factory()->create()->id_alumno,
            'id_periodo' => PeriodoAcademico::factory()->create()->id_periodo,
            'id_nivel' => $nivel->id_nivel,
            'modalidad' => 'ESCOLAR',
            'id_grado' => Grado::factory()->create(['id_nivel' => $nivel->id_nivel])->id_grado,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'NUEVO',
            'estado' => 'PAGADA',
        ]);

        $response->assertSessionHasErrors('estado');
        $this->assertDatabaseMissing('matriculas', ['codigo' => 'MAT-PAGADA-001']);
    }

    public function test_no_se_puede_duplicar_matricula_activa_mismo_alumno_periodo(): void
    {
        $this->actingAs(User::factory()->create());

        $matricula = Matricula::factory()->create(['estado' => 'ACTIVA']);

        $response = $this->post('/matriculas', [
            'codigo' => 'MAT-DUPLICADO-001',
            'id_alumno' => $matricula->id_alumno,
            'id_periodo' => $matricula->id_periodo,
            'id_nivel' => $matricula->id_nivel,
            'modalidad' => 'ESCOLAR',
            'id_grado' => $matricula->id_grado,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'NUEVO',
            'estado' => 'ACTIVA',
        ]);

        $response->assertSessionHasErrors('id_alumno');
        $this->assertDatabaseMissing('matriculas', ['codigo' => 'MAT-DUPLICADO-001']);
    }

    public function test_una_matricula_retirada_no_bloquea_una_nueva(): void
    {
        $this->actingAs(User::factory()->create());

        $matricula = Matricula::factory()->create(['estado' => 'RETIRADA']);

        $response = $this->post('/matriculas', [
            'codigo' => 'MAT-REINGRESO-001',
            'id_alumno' => $matricula->id_alumno,
            'id_periodo' => $matricula->id_periodo,
            'id_nivel' => $matricula->id_nivel,
            'modalidad' => 'ESCOLAR',
            'id_grado' => $matricula->id_grado,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'REINGRESO',
            'estado' => 'ACTIVA',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('matriculas', ['codigo' => 'MAT-REINGRESO-001']);
    }

    public function test_no_se_puede_eliminar_matricula_con_cuentas_por_cobrar(): void
    {
        $this->actingAs(User::factory()->create());

        $matricula = Matricula::factory()->create();

        CuentaPorCobrar::factory()->create([
            'id_matricula' => $matricula->id_matricula,
        ]);

        $this->from(route('matriculas.index'))
            ->delete('/matriculas/'.$matricula->id_matricula)
            ->assertSessionHas('error');

        $this->assertDatabaseHas('matriculas', ['id_matricula' => $matricula->id_matricula]);
    }

    public function test_no_se_puede_eliminar_matricula_con_pagos(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $matricula = Matricula::factory()->create();

        Pago::create([
            'codigo' => 'PAG-DELETE-001',
            'id_matricula' => $matricula->id_matricula,
            'id_caja' => Caja::factory()->create()->id_caja,
            'fecha_pago' => now(),
            'metodo_pago' => 'EFECTIVO',
            'monto_total' => 100,
            'estado' => 'CONFIRMADO',
            'registrado_por' => $user->id,
        ]);

        $response = $this->delete('/matriculas/'.$matricula->id_matricula);

        $response->assertSessionHas('error');
        $this->assertDatabaseHas('matriculas', ['id_matricula' => $matricula->id_matricula]);
    }

    public function test_matricula_academia_requiere_nivel_aca(): void
    {
        $this->actingAs(User::factory()->create());

        $nivelEscolar = Nivel::factory()->create(['codigo' => 'PRI']);
        $periodo = PeriodoAcademico::factory()->create();
        $ciclo = CicloAcademia::factory()->create(['id_periodo' => $periodo->id_periodo]);

        $this->post('/matriculas', [
            'codigo' => 'MAT-NIVEL-MAL',
            'id_alumno' => Alumno::factory()->create(['modalidad' => 'ACADEMIA'])->id_alumno,
            'id_periodo' => $periodo->id_periodo,
            'id_nivel' => $nivelEscolar->id_nivel,
            'modalidad' => 'ACADEMIA',
            'id_ciclo' => $ciclo->id_ciclo,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'NUEVO',
            'estado' => 'ACTIVA',
        ])->assertSessionHasErrors('id_nivel');

        $this->assertDatabaseMissing('matriculas', ['codigo' => 'MAT-NIVEL-MAL']);
    }

    public function test_matricula_escolar_rechaza_nivel_aca(): void
    {
        $this->actingAs(User::factory()->create());

        $nivelAcademia = Nivel::factory()->create(['codigo' => 'ACA']);
        $periodo = PeriodoAcademico::factory()->create();
        $grado = Grado::factory()->create(['id_nivel' => $nivelAcademia->id_nivel]);

        $this->post('/matriculas', [
            'codigo' => 'MAT-NIVEL-ACA-ESCOLAR',
            'id_alumno' => Alumno::factory()->create(['modalidad' => 'ESCOLAR'])->id_alumno,
            'id_periodo' => $periodo->id_periodo,
            'id_nivel' => $nivelAcademia->id_nivel,
            'modalidad' => 'ESCOLAR',
            'id_grado' => $grado->id_grado,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'NUEVO',
            'estado' => 'ACTIVA',
        ])->assertSessionHasErrors('id_nivel');

        $this->assertDatabaseMissing('matriculas', ['codigo' => 'MAT-NIVEL-ACA-ESCOLAR']);
    }

    public function test_matricula_genera_cuentas_por_cobrar_segun_modalidad(): void
    {
        $this->actingAs(User::factory()->create());

        $periodo = PeriodoAcademico::factory()->create([
            'fecha_inicio' => '2026-03-01',
            'fecha_fin' => '2026-05-31',
        ]);
        $nivel = Nivel::factory()->create();
        $grado = Grado::factory()->create(['id_nivel' => $nivel->id_nivel]);

        $matriculaConcepto = ConceptoCobro::create([
            'codigo' => 'MATRICULA', 'nombre' => 'Matricula', 'tipo' => 'MATRICULA',
            'modalidad_aplicable' => 'AMBOS', 'monto_referencial' => 500, 'estado' => 'ACTIVO',
        ]);
        $mensualidad = ConceptoCobro::create([
            'codigo' => 'MENSUALIDAD', 'nombre' => 'Mensualidad', 'tipo' => 'MENSUALIDAD',
            'modalidad_aplicable' => 'ESCOLAR', 'monto_referencial' => 350, 'estado' => 'ACTIVO',
        ]);
        $cicloConcepto = ConceptoCobro::create([
            'codigo' => 'PENSION_CICLO', 'nombre' => 'Pension ciclo', 'tipo' => 'CICLO',
            'modalidad_aplicable' => 'ACADEMIA', 'monto_referencial' => 1500, 'estado' => 'ACTIVO',
        ]);

        $alumno = Alumno::factory()->create(['modalidad' => 'ESCOLAR']);

        $this->post('/matriculas', [
            'codigo' => 'MAT-CXC-001',
            'id_alumno' => $alumno->id_alumno,
            'id_periodo' => $periodo->id_periodo,
            'id_nivel' => $nivel->id_nivel,
            'modalidad' => 'ESCOLAR',
            'id_grado' => $grado->id_grado,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'NUEVO',
            'estado' => 'ACTIVA',
        ])->assertRedirect();

        $matricula = Matricula::where('codigo', 'MAT-CXC-001')->firstOrFail();

        $this->assertSame(4, CuentaPorCobrar::where('id_matricula', $matricula->id_matricula)->count());
        $this->assertDatabaseHas('cuentas_por_cobrar', [
            'id_matricula' => $matricula->id_matricula,
            'id_concepto' => $matriculaConcepto->id_concepto,
            'referencia' => 'AUTO-MAT',
            'monto_original' => 500,
        ]);
        $this->assertDatabaseHas('cuentas_por_cobrar', [
            'id_matricula' => $matricula->id_matricula,
            'id_concepto' => $mensualidad->id_concepto,
            'referencia' => 'AUTO-MEN-2026-03',
        ]);
        $this->assertDatabaseHas('cuentas_por_cobrar', [
            'id_matricula' => $matricula->id_matricula,
            'id_concepto' => $mensualidad->id_concepto,
            'referencia' => 'AUTO-MEN-2026-05',
        ]);
        $this->assertDatabaseMissing('cuentas_por_cobrar', [
            'id_matricula' => $matricula->id_matricula,
            'id_concepto' => $cicloConcepto->id_concepto,
        ]);
    }

    public function test_matricula_academia_genera_pension_de_ciclo(): void
    {
        $this->actingAs(User::factory()->create());

        $periodo = PeriodoAcademico::factory()->create();
        $nivelAcademia = Nivel::factory()->create(['codigo' => 'ACA']);
        $facultad = Facultad::factory()->create();
        $ciclo = CicloAcademia::factory()->create([
            'id_periodo' => $periodo->id_periodo,
            'id_facultad' => $facultad->id_facultad,
            'monto_referencial' => 1800,
        ]);

        ConceptoCobro::create([
            'codigo' => 'MATRICULA', 'nombre' => 'Matricula', 'tipo' => 'MATRICULA',
            'modalidad_aplicable' => 'AMBOS', 'monto_referencial' => 500, 'estado' => 'ACTIVO',
        ]);
        ConceptoCobro::create([
            'codigo' => 'PENSION_CICLO', 'nombre' => 'Pension ciclo', 'tipo' => 'CICLO',
            'modalidad_aplicable' => 'ACADEMIA', 'monto_referencial' => 1500, 'estado' => 'ACTIVO',
        ]);

        $alumno = Alumno::factory()->create(['modalidad' => 'ACADEMIA']);

        $this->post('/matriculas', [
            'codigo' => 'MAT-CXC-ACA',
            'id_alumno' => $alumno->id_alumno,
            'id_periodo' => $periodo->id_periodo,
            'id_nivel' => $nivelAcademia->id_nivel,
            'modalidad' => 'ACADEMIA',
            'id_ciclo' => $ciclo->id_ciclo,
            'fecha_matricula' => now()->format('Y-m-d'),
            'tipo_matricula' => 'NUEVO',
            'estado' => 'ACTIVA',
        ])->assertRedirect();

        $matricula = Matricula::where('codigo', 'MAT-CXC-ACA')->firstOrFail();

        $this->assertSame(2, CuentaPorCobrar::where('id_matricula', $matricula->id_matricula)->count());
        $this->assertDatabaseHas('cuentas_por_cobrar', [
            'id_matricula' => $matricula->id_matricula,
            'referencia' => 'AUTO-CICLO',
            'monto_original' => 1800,
        ]);
    }
}
