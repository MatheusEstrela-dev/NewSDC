<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\Acesso;

use App\Models\User;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Enums\TipoEventoCurso;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\TreinamentoCompdec;
use App\Modules\Treinamento\Models\TreinamentoRedec;
use App\Modules\Treinamento\Services\HistoricoDoCursoService;
use App\Modules\Treinamento\Services\ListaVip\ListaVipComandos;
use App\Modules\Treinamento\Support\AvisoDeCursos;
use App\Modules\Treinamento\Support\ColagemDeCpfs;
use App\Modules\Treinamento\Support\ConexaoTreinamento;

/** Grava o acesso do curso vindo do formulario: modo, REDECs e CPFs colados da lista VIP. */
class AcessoDoCursoService
{
    public function __construct(
        private readonly ListaVipComandos $lista,
        private readonly HistoricoDoCursoService $historico,
    ) {
    }

    /**
     * REDECs e COMPDECs so existem no seu modo (nos outros sao apagadas); a lista VIP
     * nunca e apagada aqui, fica guardada ao sair do modo LISTA_VIP.
     *
     * @param  list<int>  $redecIds
     * @param  list<int>  $compdecIds  municipios.id
     * @return array{adicionados: int, ja_estavam: int}
     */
    public function definir(Treinamento $curso, ModoAcesso $modo, array $redecIds, ?string $cpfs, ?User $autor, array $compdecIds = []): array
    {
        $resultado = ConexaoTreinamento::transacao(function () use ($curso, $modo, $redecIds, $compdecIds, $cpfs, $autor): array {
            $modoAntes = $curso->modo_acesso;
            $redecsAntes = $this->redecsGravadas($curso);
            $redecsDepois = $modo === ModoAcesso::REDECS ? $this->ordenar($redecIds) : [];
            $compdecsAntes = $this->ordenar($curso->compdecsDeAcesso()->pluck('municipio_id')->all());
            $compdecsDepois = $modo === ModoAcesso::COMPDECS ? $this->ordenar($compdecIds) : [];

            $curso->forceFill(['modo_acesso' => $modo])->save();

            if ($redecsDepois !== $redecsAntes) {
                $this->regravar(TreinamentoRedec::class, 'redec_id', $curso, $redecsDepois);
            }
            if ($compdecsDepois !== $compdecsAntes) {
                $this->regravar(TreinamentoCompdec::class, 'municipio_id', $curso, $compdecsDepois);
            }

            $resultado = ['adicionados' => 0, 'ja_estavam' => 0];
            if ($modo === ModoAcesso::LISTA_VIP && trim((string) $cpfs) !== '') {
                $resultado = $this->lista->adicionarCpfs($curso, ColagemDeCpfs::analisar((string) $cpfs)['validos'], $autor);
            }

            // Curso criado nesta requisicao nao tinha acesso anterior: o CURSO_CRIADO ja conta a
            // historia (sem isso, o modo nao lido do DEFAULT do banco virava uma "alteracao").
            $mudou = $modoAntes !== $modo || $redecsDepois !== $redecsAntes || $compdecsDepois !== $compdecsAntes;
            if ($mudou && ! $curso->wasRecentlyCreated) {
                $this->historico->registrar(
                    (int) $curso->id,
                    TipoEventoCurso::CURSO_ATUALIZADO,
                    'Acesso ao curso alterado para '.$modo->getLabel().'.',
                    ['modo_acesso' => $modo->value, 'redecs' => $redecsDepois, 'compdecs' => $compdecsDepois],
                    $autor?->id,
                );
            }

            return $resultado;
        });

        AvisoDeCursos::avisarCursos();

        return $resultado;
    }

    /** Texto do flash `info` da colagem; null quando nada foi colado. */
    public function avisoDaLista(ModoAcesso $modo, ?string $cpfs, array $resultado): ?string
    {
        if ($modo !== ModoAcesso::LISTA_VIP || trim((string) $cpfs) === '') {
            return null;
        }

        return "Lista VIP: {$resultado['adicionados']} adicionado(s), {$resultado['ja_estavam']} já estava(m).";
    }

    /**
     * Troca as linhas do curso na tabela de acesso (REDEC ou COMPDEC).
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelo
     * @param  list<int>  $ids
     */
    private function regravar(string $modelo, string $coluna, Treinamento $curso, array $ids): void
    {
        $modelo::query()->where('treinamento_id', $curso->id)->delete();
        foreach ($ids as $id) {
            $modelo::query()->create(['treinamento_id' => $curso->id, $coluna => $id]);
        }
    }

    /** @return list<int> */
    private function redecsGravadas(Treinamento $curso): array
    {
        return $this->ordenar(TreinamentoRedec::query()->where('treinamento_id', $curso->id)->pluck('redec_id')->all());
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private function ordenar(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return $ids;
    }
}
