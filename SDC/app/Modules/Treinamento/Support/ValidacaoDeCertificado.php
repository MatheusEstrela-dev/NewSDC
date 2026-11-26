<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Models\User;
use App\Modules\Treinamento\Models\Certificado;
use App\Modules\Treinamento\Models\CertificadoInstrutor;
use App\Modules\Treinamento\Models\Cidadao;
use App\Modules\Treinamento\Services\TurmaService;

/**
 * Dados do certificado expostos na validacao publica (spec 8.6): nome
 * completo e CPF mascarado, nada alem disso de dado pessoal.
 *
 * A exclusao logica da inscricao ou do treinamento (8.7: historico preservado)
 * nao invalida um certificado ja emitido: ele segue validando com os dados
 * preservados, e o cancelamento e o unico caminho para invalida-lo. Titular
 * que nao existe mais (usuario ou cidadao excluido) responde como nao encontrado
 * (8.5/8.7): nao se valida um certificado sem dizer de quem e.
 */
final class ValidacaoDeCertificado
{
    public const VALIDO = 'VALIDO';

    public const REEMITIDO = 'REEMITIDO';

    public const CANCELADO = 'CANCELADO';

    public const CONCLUINTE = 'CONCLUINTE';

    public const INSTRUTOR = 'INSTRUTOR';

    public function __construct(private readonly TurmaService $turmas) {}

    /** @return array<string, mixed>|null null = codigo desconhecido ou certificado nao emitido */
    public function buscar(string $codigo): ?array
    {
        $certificado = Certificado::query()
            ->with([
                'inscricao' => fn ($q) => $q->withTrashed(),
                'inscricao.inscrito',
                'treinamento' => fn ($q) => $q->withTrashed(),
            ])
            ->where('codigo_verificacao', $codigo)
            ->first();

        if ($certificado === null) {
            return $this->buscarDeInstrutor($codigo);
        }

        $inscricao = $certificado->inscricao;
        $treinamento = $certificado->treinamento;

        if ($certificado->emitido_em === null || $inscricao === null || $treinamento === null || $inscricao->inscrito === null) {
            return null;
        }

        $inscrito = $inscricao->inscrito;
        $conclusao = $treinamento->isEad() ? ($inscricao->concluido_em ?? $certificado->emitido_em) : $certificado->emitido_em;

        return [
            'papel' => self::CONCLUINTE,
            'situacao' => $this->situacao($certificado),
            'nome' => $inscrito?->name,
            'cpf_mascarado' => $this->mascararCpf($inscrito instanceof User || $inscrito instanceof Cidadao ? $inscrito->cpf : null),
            'curso' => $treinamento->titulo,
            'versao_rotulo' => VersoesDoCurso::rotuloDe($treinamento),
            'carga_horaria' => $treinamento->carga_horaria,
            'modalidade' => $treinamento->modalidade->getLabel(),
            'concluido_em' => $conclusao->toDateString(),
            'turma' => $treinamento->admiteVariasTurmas() ? $this->turmas->daInscricao($inscricao)->nome : null,
            'aproveitamento' => $certificado->aproveitamento,
        ];
    }

    /**
     * Certificado de quem ministrou o curso. O instrutor do presencial pode
     * ser so um nome (sem usuario): valida sem CPF. Professor cujo usuario foi
     * excluido responde como nao encontrado, como no do aluno.
     *
     * @return array<string, mixed>|null
     */
    private function buscarDeInstrutor(string $codigo): ?array
    {
        $certificado = CertificadoInstrutor::query()
            ->with(['usuario', 'treinamento' => fn ($q) => $q->withTrashed()])
            ->where('codigo_verificacao', $codigo)
            ->first();

        $treinamento = $certificado?->treinamento;

        if ($certificado === null || $treinamento === null || ($certificado->user_id !== null && $certificado->usuario === null)) {
            return null;
        }

        return [
            'papel' => self::INSTRUTOR,
            'situacao' => self::VALIDO,
            'nome' => $certificado->nome,
            'cpf_mascarado' => $this->mascararCpf($certificado->usuario?->cpf),
            'curso' => $treinamento->titulo,
            'versao_rotulo' => VersoesDoCurso::rotuloDe($treinamento),
            'carga_horaria' => $treinamento->carga_horaria,
            'modalidade' => $treinamento->modalidade->getLabel(),
            'concluido_em' => ($this->turmas->periodoDaVersao($treinamento)['fim'] ?? $certificado->emitido_em)->toDateString(),
            'turma' => null,
            'aproveitamento' => null,
        ];
    }

    private function situacao(Certificado $certificado): string
    {
        return match (true) {
            $certificado->estaCancelado() => self::CANCELADO,
            $certificado->reemitido_em !== null => self::REEMITIDO,
            default => self::VALIDO,
        };
    }

    /** 12345678901 vira ***.456.789-** */
    private function mascararCpf(?string $cpf): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $cpf);

        return strlen($digitos) === 11
            ? '***.'.substr($digitos, 3, 3).'.'.substr($digitos, 6, 3).'-**'
            : null;
    }
}
