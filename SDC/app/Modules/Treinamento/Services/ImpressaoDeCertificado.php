<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services;

use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Support\DataPorExtenso;
use App\Modules\Treinamento\Support\VersoesDoCurso;
use Carbon\CarbonInterface;

/**
 * Dados da pagina de impressao do certificado (aluno ou instrutor), no
 * formato do modelo da DEPDC: curso com a versao, periodo e data por extenso,
 * e o QR que leva a validacao publica.
 */
class ImpressaoDeCertificado
{
    public const CONCLUINTE = 'CONCLUINTE';

    public const INSTRUTOR = 'INSTRUTOR';

    public function __construct(
        private readonly GeradorQrCodeService $qrCode,
        private readonly TurmaService $turmas,
    ) {}

    /** @return array<string, mixed> */
    public function dados(
        string $papel,
        Treinamento $treinamento,
        string $nome,
        string $codigo,
        ?CarbonInterface $emitidoEm,
        ?float $aproveitamento = null,
        ?Inscricao $inscricao = null,
    ): array {
        $versao = VersoesDoCurso::rotuloDe($treinamento);
        $urlValidacao = route('certificados.validar', $codigo);
        $evento = $treinamento->tipo?->ehEvento() ?? false;

        return [
            'papel' => $papel,
            'nome' => $nome,
            'curso' => $treinamento->titulo.($versao ? ' - '.$versao : ''),
            'artigoCurso' => $evento ? 'o evento' : 'a capacitação',
            'realizado' => $evento ? 'realizado' : 'realizada',
            // Concorda com o artigo acima: "o evento ... promovido", "a capacitacao ... promovida".
            'promovido' => $evento ? 'promovido' : 'promovida',
            'periodo' => $this->periodo($treinamento, $inscricao),
            'cargaHoraria' => $treinamento->carga_horaria,
            'aproveitamento' => $papel === self::CONCLUINTE ? $aproveitamento : null,
            'codigoVerificacao' => $codigo,
            'enderecoValidacao' => preg_replace('#^https?://#', '', route('certificados.validar')),
            'qrValidacao' => 'data:image/png;base64,'.base64_encode($this->qrCode->gerarPng($urlValidacao)),
            'dataEmissao' => DataPorExtenso::data($emitidoEm ?? now()),
        ];
    }

    /**
     * Com a inscricao, o periodo e o das aulas da turma dela; sem ela (instrutor),
     * o da versao inteira (da primeira a ultima turma ativa). Sem datas de
     * turma, as do curso (com turma unica o resultado e o de sempre).
     */
    private function periodo(Treinamento $treinamento, ?Inscricao $inscricao): ?string
    {
        if ($inscricao !== null) {
            $turma = $this->turmas->daInscricao($inscricao);
            $inicio = $turma->aulas_inicio;
            $fim = $turma->aulas_fim;
        } else {
            ['inicio' => $inicio, 'fim' => $fim] = $this->turmas->periodoDaVersao($treinamento);
        }

        return DataPorExtenso::periodo($inicio ?? $treinamento->data_inicio, $fim ?? $treinamento->data_fim);
    }
}
