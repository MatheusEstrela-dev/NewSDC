<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\Versoes;

use App\Models\User;
use App\Modules\Treinamento\Enums\SituacaoCurso;
use App\Modules\Treinamento\Enums\StatusTreinamento;
use App\Modules\Treinamento\Enums\TipoEventoCurso;
use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Models\Curso;
use App\Modules\Treinamento\Models\ListaVip;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\TreinamentoProfessor;
use App\Modules\Treinamento\Models\TreinamentoCompdec;
use App\Modules\Treinamento\Models\TreinamentoRedec;
use App\Modules\Treinamento\Services\CatalogoService;
use App\Modules\Treinamento\Services\HistoricoDoCursoService;
use App\Modules\Treinamento\Support\ConexaoTreinamento;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Cria a proxima versao (rascunho) de um curso EAD copiando o conteudo da vigente.
 * Inscricoes, progresso, tentativas, entregas, frequencias, certificados, cronogramas
 * e historico NAO sao copiados: pertencem a versao em que aconteceram. Dados da turma
 * (datas, horario, vagas, local, municipio e instrutor) tambem ficam de fora: so vao o
 * conteudo pedagogico e os dados estruturais do curso. Os professores vao junto: quem
 * conduz o conteudo e o mesmo. O acesso (modo, REDECs e lista VIP) tambem vai junto, em
 * lote (INSERT ... SELECT), nunca uma consulta por linha. Se ja existe rascunho,
 * ele e retomado (nunca duplicado).
 */
class NovaVersaoDoCursoService
{
    private const CAMPOS_COPIADOS = [
        'titulo', 'descricao', 'carga_horaria', 'tipo', 'modalidade', 'pasta_id', 'publico_alvo',
        'inscricao_aprovacao_automatica', 'percentual_frequencia_minimo', 'com_tutoria',
    ];

    public function __construct(
        private readonly CopiaDeConteudo $copia,
        private readonly CatalogoService $catalogo,
        private readonly HistoricoDoCursoService $historico,
    ) {}

    /** Rascunho (versao nao publicada) em andamento do curso do catalogo, se houver. */
    public function rascunhoDe(int $cursoId): ?Treinamento
    {
        return Treinamento::query()
            ->where('curso_id', $cursoId)
            ->where('modalidade', ModalidadeTreinamento::EAD->value)
            ->whereNull('publicado_em')
            ->orderByDesc('versao')
            ->first();
    }

    public function criar(Treinamento $vigente, User $autor): ResultadoNovaVersao
    {
        if ($vigente->modalidade !== ModalidadeTreinamento::EAD) {
            throw new DomainException('So cursos EAD podem ter nova versao.');
        }
        if ($vigente->publicado_em === null) {
            throw new DomainException('So um curso publicado pode ter nova versao.');
        }

        try {
            return $this->criarEmTransacao($vigente, $autor);
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('Ja existe uma versao com este numero neste curso. Tente novamente.');
        }
    }

    private function criarEmTransacao(Treinamento $vigente, User $autor): ResultadoNovaVersao
    {
        return ConexaoTreinamento::transacao(function () use ($vigente, $autor): ResultadoNovaVersao {
            $curso = $this->cursoTravado($vigente, $autor);

            $vigente->refresh();
            if (! $vigente->eVigente()) {
                throw new DomainException('Somente a versao vigente do curso pode gerar uma nova versao.');
            }

            $existente = $this->rascunhoDe($curso->id);
            if ($existente !== null) {
                return new ResultadoNovaVersao($existente, retomado: true);
            }

            $rascunho = $this->criarRascunho($vigente, $curso, $autor);
            $this->copia->copiar($vigente, $rascunho);
            $this->copiarProfessores($vigente, $rascunho);
            $this->copiarAcesso($vigente, $rascunho);

            $this->historico->registrar(
                $rascunho->id,
                TipoEventoCurso::VERSAO_CRIADA,
                "Versao {$rascunho->rotuloDeVersao()} criada a partir da {$vigente->rotuloDeVersao()}.",
                ['versao_origem_id' => $vigente->id, 'versao' => $rascunho->versao],
                $autor->id,
            );

            return new ResultadoNovaVersao($rascunho, retomado: false);
        });
    }

    /** Curso do catalogo da turma (criado/vinculado se faltar), com a linha travada ate o fim da transacao. */
    private function cursoTravado(Treinamento $vigente, User $autor): Curso
    {
        $cursoId = $vigente->curso_id ?? $this->vincularAoCatalogo($vigente, $autor)->id;

        return Curso::query()->lockForUpdate()->findOrFail($cursoId);
    }

    private function vincularAoCatalogo(Treinamento $vigente, User $autor): Curso
    {
        $curso = $this->catalogo->doTitulo($vigente->titulo, $autor->id);

        if ($this->catalogo->cursoTemEad($curso->id, $vigente->id)) {
            throw new DomainException("Já existe outro EAD com o título \"{$curso->nome}\". Ajuste o título desta turma antes de criar a nova versão.");
        }

        $vigente->update(['curso_id' => $curso->id]);

        return $curso;
    }

    private function criarRascunho(Treinamento $vigente, Curso $curso, User $autor): Treinamento
    {
        $proxima = (int) Treinamento::withTrashed()->where('curso_id', $curso->id)->max('versao') + 1;

        $rascunho = new Treinamento($vigente->only(self::CAMPOS_COPIADOS));
        $rascunho->forceFill([
            'capa_path' => $vigente->capa_path,
            'curso_id' => $curso->id,
            'versao' => $proxima,
            'versao_origem_id' => $vigente->id,
            'modo_acesso' => $vigente->modo_acesso->value,
            'publicado_em' => null,
            'link_publico_slug' => null,
            'situacao' => SituacaoCurso::ATIVO->value,
            'status' => $this->statusInicial($vigente),
            'created_by' => $autor->id,
        ])->save();

        return $rascunho;
    }

    /** Status copiado so se ainda recebe inscricao; senao o rascunho nasceria impublicavel. */
    private function statusInicial(Treinamento $vigente): string
    {
        return ($vigente->status->podeReceberInscricoes() ? $vigente->status : StatusTreinamento::PLANEJADO)->value;
    }

    private function copiarProfessores(Treinamento $origem, Treinamento $destino): void
    {
        TreinamentoProfessor::query()
            ->where('treinamento_id', $origem->id)
            ->pluck('user_id')
            ->each(fn ($userId) => TreinamentoProfessor::query()->create([
                'treinamento_id' => $destino->id,
                'user_id' => $userId,
            ]));
    }

    /** REDECs, COMPDECs e lista VIP da origem para o destino, em INSERT ... SELECT (sem consulta por linha). */
    private function copiarAcesso(Treinamento $origem, Treinamento $destino): void
    {
        $destinoId = (int) $destino->id;
        $agora = now()->toDateTimeString();

        ListaVip::query()->insertUsing(
            ['treinamento_id', 'cpf', 'adicionado_por', 'created_at', 'updated_at'],
            ListaVip::query()
                ->where('treinamento_id', $origem->id)
                ->selectRaw("{$destinoId}, cpf, adicionado_por, CAST(? AS timestamp), CAST(? AS timestamp)", [$agora, $agora]),
        );

        TreinamentoRedec::query()->insertUsing(
            ['treinamento_id', 'redec_id'],
            TreinamentoRedec::query()
                ->where('treinamento_id', $origem->id)
                ->selectRaw("{$destinoId}, redec_id"),
        );

        TreinamentoCompdec::query()->insertUsing(
            ['treinamento_id', 'municipio_id'],
            TreinamentoCompdec::query()
                ->where('treinamento_id', $origem->id)
                ->selectRaw("{$destinoId}, municipio_id"),
        );
    }
}
