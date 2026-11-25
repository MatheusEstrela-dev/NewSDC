<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Models\Pasta;

/**
 * Issue #86, bloco 4.2: modalidade SEMI_PRESENCIAL aceita no Store/Update do
 * curso (bloco 1 pedia a troca de `in:PRESENCIAL,ONLINE,EAD` por
 * `new Enum(ModalidadeTreinamento::class)` em StoreTreinamentoRequest e
 * UpdateTreinamentoRequest), `requerLocal()` true e nao e EAD.
 */
class ModalidadeSemiPresencialTest extends TreinamentoGestorTestCase
{
    public function test_enum_semi_presencial_requer_local_e_nao_tem_sala_de_aula(): void
    {
        $modalidade = ModalidadeTreinamento::SEMI_PRESENCIAL;

        $this->assertTrue($modalidade->requerLocal());
        $this->assertFalse($modalidade->temSalaDeAula());
    }

    public function test_curso_semi_presencial_nao_e_tratado_como_ead(): void
    {
        $curso = $this->criarCurso(['modalidade' => ModalidadeTreinamento::SEMI_PRESENCIAL->value]);

        $this->assertFalse($curso->isEad());
    }

    public function test_store_do_curso_aceita_semi_presencial(): void
    {
        $admin = $this->logarComo($this->usuarioComCargo('admin'));

        $resposta = $this->post(route('treinamentos.admin.store'), [
            'titulo' => 'Curso semi-presencial de teste',
            'carga_horaria' => 20,
            'tipo' => 'CURSO',
            'pasta_id' => Pasta::query()->where('chave', Pasta::LIVRE)->firstOrFail()->id,
            'modalidade' => 'SEMI_PRESENCIAL',
            'publico_alvo' => 'SERVIDORES',
        ]);

        $resposta->assertSessionHasNoErrors();
        $resposta->assertRedirect();

        $this->assertDatabaseHas('treinamento.treinamentos', [
            'titulo' => 'Curso semi-presencial de teste',
            'modalidade' => 'SEMI_PRESENCIAL',
        ], $this->conexaoDoTreinamento());
    }

    public function test_update_do_curso_aceita_semi_presencial(): void
    {
        $admin = $this->logarComo($this->usuarioComCargo('admin'));
        $curso = $this->criarCurso(['modalidade' => ModalidadeTreinamento::PRESENCIAL->value]);

        $resposta = $this->put(route('treinamentos.update', $curso->id), [
            'modalidade' => 'SEMI_PRESENCIAL',
        ]);

        $resposta->assertSessionHasNoErrors();
        $this->assertSame(ModalidadeTreinamento::SEMI_PRESENCIAL, $curso->fresh()->modalidade);
    }

    private function conexaoDoTreinamento(): string
    {
        return \App\Modules\Treinamento\Support\ConexaoTreinamento::nome();
    }
}
