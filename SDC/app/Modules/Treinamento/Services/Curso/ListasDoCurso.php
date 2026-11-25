<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\Curso;

use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Resources\CertificadoResource;
use App\Modules\Treinamento\Resources\InscricaoResource;
use App\Modules\Treinamento\Services\InscricaoService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Listas paginadas do curso (inscritos e certificados): uma montagem so, usada
 * pela pagina de cada lista e pelas abas da pagina do curso.
 *
 * O nome do parametro de pagina e do chamador: na pagina do curso as duas listas
 * convivem na mesma URL e cada uma precisa do seu. Quem chama decide a permissao.
 */
class ListasDoCurso
{
    private const POR_PAGINA = 15;

    public function __construct(
        private readonly InscricaoService $inscricoes,
    ) {}

    /** @param  array{status?: string|null}  $filtros */
    public function inscritos(Treinamento $treinamento, array $filtros = [], string $nomeDaPagina = 'page', ?string $caminho = null): AnonymousResourceCollection
    {
        $pagina = $this->inscricoes->listPorTreinamento($treinamento->id, $filtros, self::POR_PAGINA, $nomeDaPagina);

        // Frequencia da pagina em lote (2 consultas), em vez de 3 por inscricao.
        Inscricao::precarregarFrequencia($pagina->getCollection(), $treinamento);

        return InscricaoResource::collection($caminho === null ? $pagina : $pagina->withPath($caminho));
    }

    public function certificados(Treinamento $treinamento, string $nomeDaPagina = 'page', ?string $caminho = null): AnonymousResourceCollection
    {
        $pagina = $treinamento->certificados()
            ->with(['inscricao.inscrito', 'treinamento'])
            ->orderBy('created_at', 'desc')
            ->paginate(self::POR_PAGINA, ['*'], $nomeDaPagina);

        return CertificadoResource::collection($caminho === null ? $pagina : $pagina->withPath($caminho));
    }
}
