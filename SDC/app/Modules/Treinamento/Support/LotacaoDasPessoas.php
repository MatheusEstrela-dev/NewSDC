<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Models\User;
use App\Support\Perfil\OrgaoDeLotacao;
use Illuminate\Database\Eloquent\Model;
use WeakMap;

/**
 * Entrega a LotacaoDaPessoa de cada pessoa uma vez so por requisicao: a regra de
 * visibilidade roda varias vezes na mesma requisicao (lista, contadores, cartoes)
 * e OrgaoDeLotacao::resolver() faz ate 3 consultas a cada chamada.
 *
 * Registrado como scoped() (resetado a cada requisicao no Octane) e indexado pela
 * instancia da pessoa num WeakMap, entao nada atravessa requisicoes nem usuarios.
 * Se o orgao principal do usuario mudar, a lotacao e refeita.
 */
final class LotacaoDasPessoas
{
    /** @var WeakMap<Model, LotacaoDaPessoa> */
    private WeakMap $porPessoa;

    public function __construct()
    {
        $this->porPessoa = new WeakMap;
    }

    public function de(Model $pessoa): LotacaoDaPessoa
    {
        $chave = $pessoa instanceof User ? $pessoa->orgao_principal_id : null;
        $guardada = $this->porPessoa[$pessoa] ?? null;

        if ($guardada === null || $guardada->chave !== $chave) {
            $orgao = $pessoa instanceof User ? OrgaoDeLotacao::resolver($pessoa) : null;
            $guardada = $this->porPessoa[$pessoa] = new LotacaoDaPessoa($pessoa, $orgao, $chave);
        }

        return $guardada;
    }
}
