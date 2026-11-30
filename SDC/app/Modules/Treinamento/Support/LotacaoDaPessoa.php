<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Modules\Compdec\Enums\TipoOrgao;
use App\Modules\Compdec\Models\Orgao;
use App\Modules\Treinamento\Models\Cidadao;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Lotacao ja resolvida de uma pessoa: orgao, municipio e REDEC. Resolve cada
 * dado so quando pedido e o guarda; quem entrega a mesma instancia para toda
 * a requisicao e LotacaoDasPessoas. Servidor de orgao REDEC tem a REDEC pelo
 * numero do proprio orgao; os demais, pelo municipio (ponte cedec_municipio.Codmundv
 * = municipios.codigo_ibge, so MG, uma consulta de uma linha).
 */
final class LotacaoDaPessoa
{
    /** Codigo das REDECs de MG em compdec_orgaos: o numero e o mesmo de dec_redecs.id. */
    private const CODIGO_REDEC = '/^REDEC-MG-(\d{2})$/';

    private ?int $redecId = null;

    private bool $redecResolvido = false;

    /**
     * @param ?Orgao $orgao  orgao de lotacao (servidor); null para cidadao e servidor sem orgao
     * @param mixed  $chave  estado do usuario de que a lotacao depende; mudou, a instancia nao vale mais
     */
    public function __construct(
        private readonly Model $pessoa,
        private readonly ?Orgao $orgao,
        public readonly mixed $chave,
    ) {
    }

    public function tipo(): ?TipoOrgao
    {
        return $this->orgao?->tipo;
    }

    /** Municipio da lotacao (servidor) ou do cadastro (cidadao); null sem um dos dois. */
    public function municipioId(): ?int
    {
        $municipioId = $this->pessoa instanceof Cidadao ? $this->pessoa->municipio_id : $this->orgao?->municipio_id;

        return $municipioId !== null ? (int) $municipioId : null;
    }

    /** REDEC da pessoa, ou null quando a lotacao ou o municipio nao levam a nenhuma. */
    public function redecId(): ?int
    {
        if (! $this->redecResolvido) {
            $this->redecId = $this->buscarRedecId();
            $this->redecResolvido = true;
        }

        return $this->redecId;
    }

    private function buscarRedecId(): ?int
    {
        if ($this->tipo() === TipoOrgao::REDEC) {
            return preg_match(self::CODIGO_REDEC, (string) $this->orgao?->codigo, $partes) === 1 ? (int) $partes[1] : null;
        }

        $municipioId = $this->municipioId();

        if ($municipioId === null) {
            return null;
        }

        $redecId = DB::table('municipios')
            ->join('cedec_municipio', 'cedec_municipio.Codmundv', '=', 'municipios.codigo_ibge')
            ->where('municipios.id', $municipioId)
            ->where('municipios.uf', 'MG')
            ->value('cedec_municipio.redec_id');

        return $redecId !== null ? (int) $redecId : null;
    }
}
