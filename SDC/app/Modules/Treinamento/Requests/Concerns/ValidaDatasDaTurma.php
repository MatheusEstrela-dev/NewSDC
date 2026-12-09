<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Concerns;

/**
 * Regras e nomes de campo de data e vaga da turma, compartilhados entre o
 * cadastro e a edicao (DRY). Todas as datas sao opcionais: a turma pode nascer sem
 * elas (o gestor nem sempre as tem) e o TurmaService decide o que isso significa
 * (turma extra fica "Sem datas"; aulas so com inicio e fim juntos).
 */
trait ValidaDatasDaTurma
{
    /** @return array<string, list<string>> */
    protected function regrasDaTurma(): array
    {
        return [
            'nome' => ['nullable', 'string', 'max:80'],
            'inscricoes_inicio' => ['nullable', 'date'],
            'inscricoes_fim' => ['nullable', 'date', 'after_or_equal:inscricoes_inicio'],
            'aulas_inicio' => ['nullable', 'date'],
            'aulas_fim' => ['nullable', 'date', 'after_or_equal:aulas_inicio'],
            'vagas' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Dados prontos para o TurmaService: nome em branco sai (vale o padrao
     * "Turma N" ou o nome atual) e vagas vira inteiro ou null.
     *
     * @return array<string, mixed>
     */
    public function dadosDaTurma(): array
    {
        $dados = $this->validated();

        if (array_key_exists('nome', $dados) && trim((string) $dados['nome']) === '') {
            unset($dados['nome']);
        }

        if (array_key_exists('vagas', $dados)) {
            $dados['vagas'] = $dados['vagas'] === null ? null : (int) $dados['vagas'];
        }

        return $dados;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'nome' => 'nome da turma',
            'inscricoes_inicio' => 'início das inscrições',
            'inscricoes_fim' => 'fim das inscrições',
            'aulas_inicio' => 'início das aulas',
            'aulas_fim' => 'fim das aulas',
            'vagas' => 'vagas',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'aulas_fim.after_or_equal' => 'O fim das aulas não pode ser antes do início.',
            'inscricoes_fim.after_or_equal' => 'O fim das inscrições não pode ser antes do início.',
            'vagas.min' => 'As vagas precisam ser pelo menos 1 (deixe em branco para vagas ilimitadas).',
            'vagas.integer' => 'As vagas precisam ser um número inteiro.',
        ];
    }
}
