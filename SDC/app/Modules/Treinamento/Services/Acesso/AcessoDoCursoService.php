<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\Acesso;

use App\Models\User;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Enums\TipoEventoCurso;
use App\Modules\Treinamento\Models\Treinamento;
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
     * REDECs so existem no modo REDECS (nos outros sao apagadas); a lista VIP nunca e
     * apagada aqui, fica guardada ao sair do modo LISTA_VIP.
     *
     * @param  list<int>  $redecIds
     * @return array{adicionados: int, ja_estavam: int}
     */
    public function definir(Treinamento $curso, ModoAcesso $modo, array $redecIds, ?string $cpfs, ?User $autor): array
    {
        $resultado = ConexaoTreinamento::transacao(function () use ($curso, $modo, $redecIds, $cpfs, $autor): array {
            $modoAntes = $curso->modo_acesso;
            $redecsAntes = $this->redecsGravadas($curso);
            $redecsDepois = $modo === ModoAcesso::REDECS ? $this->ordenar($redecIds) : [];

            $curso->forceFill(['modo_acesso' => $modo])->save();

            if ($redecsDepois !== $redecsAntes) {
                TreinamentoRedec::query()->where('treinamento_id', $curso->id)->delete();
                foreach ($redecsDepois as $redecId) {
                    TreinamentoRedec::query()->create(['treinamento_id' => $curso->id, 'redec_id' => $redecId]);
                }
            }

            $resultado = ['adicionados' => 0, 'ja_estavam' => 0];
            if ($modo === ModoAcesso::LISTA_VIP && trim((string) $cpfs) !== '') {
                $resultado = $this->lista->adicionarCpfs($curso, ColagemDeCpfs::analisar((string) $cpfs)['validos'], $autor);
            }

            if ($modoAntes !== $modo || $redecsDepois !== $redecsAntes) {
                $this->historico->registrar(
                    (int) $curso->id,
                    TipoEventoCurso::CURSO_ATUALIZADO,
                    'Acesso ao curso alterado para '.$modo->getLabel().'.',
                    ['modo_acesso' => $modo->value, 'redecs' => $redecsDepois],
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
