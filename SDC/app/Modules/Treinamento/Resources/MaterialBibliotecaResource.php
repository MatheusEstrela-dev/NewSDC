<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Resources;

use App\Modules\Treinamento\Enums\TipoMaterial;
use App\Modules\Treinamento\Enums\VisibilidadeMaterial;
use App\Modules\Treinamento\Models\MaterialBiblioteca;
use Illuminate\Support\Collection;

/**
 * Props da vitrine da Biblioteca, iguais para a pagina do SDC e a do portal. O
 * escopo so troca o prefixo das rotas; as URLs de gestao (atualizar, retirar,
 * criar) so saem para quem gerencia; o link dos indicadores (painel principal) so
 * sai para quem tem a permissao do painel. Espera `downloads` (withCount)
 * no material, como entrega BibliotecaService::visiveisPara.
 */
class MaterialBibliotecaResource
{
    public const ESCOPO_SDC = 'sdc';

    public const ESCOPO_PORTAL = 'portal';

    /**
     * @param  Collection<int, MaterialBiblioteca>  $materiais
     * @param  string  $escopo  'sdc' ou 'portal'
     * @return array<string, mixed>
     */
    public static function pagina(Collection $materiais, string $escopo, bool $gerenciar, ?string $urlIndicadores = null): array
    {
        return [
            'materiais' => $materiais->map(fn (MaterialBiblioteca $material) => self::item($material, $escopo, $gerenciar))->values()->all(),
            'tipos' => TipoMaterial::toSelectArray(),
            'visibilidades' => $gerenciar ? VisibilidadeMaterial::toSelectArray() : [],
            'gerenciar' => $gerenciar,
            'url_criar' => $gerenciar ? route('treinamentos.biblioteca.store') : null,
            'url_indicadores' => $urlIndicadores,
        ];
    }

    /** @return array<string, mixed> */
    public static function item(MaterialBiblioteca $material, string $escopo, bool $gerenciar): array
    {
        $rota = $escopo === self::ESCOPO_PORTAL ? 'portal.treinamento.biblioteca.' : 'treinamentos.biblioteca.';
        $exibivel = $material->exibivelNoNavegador();

        return [
            'id' => $material->id,
            'titulo' => $material->titulo,
            'descricao' => $material->descricao,
            'tipo' => $material->tipo->value,
            'tipo_label' => $material->tipo->label(),
            'tema' => $material->tema,
            'visibilidade' => $material->visibilidade->value,
            'visibilidade_label' => $material->visibilidade->label(),
            'destaque' => $material->destaque,
            'publicado_em' => $material->publicado_em?->format('Y-m-d'),
            'publicado_em_rotulo' => $material->publicado_em?->format('d/m/Y'),
            'arquivo_nome' => $material->arquivo_nome,
            'extensao' => strtoupper(pathinfo($material->arquivo_nome, PATHINFO_EXTENSION)),
            'tamanho_rotulo' => self::rotuloDoTamanho($material->arquivo_tamanho),
            'paginas' => $material->paginas,
            'downloads' => (int) ($material->downloads ?? 0),
            'exibivel' => $exibivel,
            'url_capa' => $material->capa_path ? route($rota.'capa', $material->id) : null,
            'url_visualizar' => $exibivel ? route($rota.'visualizar', $material->id) : null,
            'url_baixar' => route($rota.'baixar', $material->id),
            'url_atualizar' => $gerenciar ? route('treinamentos.biblioteca.update', $material->id) : null,
            'url_retirar' => $gerenciar ? route('treinamentos.biblioteca.destroy', $material->id) : null,
        ];
    }

    /** "2,3 MB", "850 KB"; sem tamanho gravado, null. */
    private static function rotuloDoTamanho(?int $bytes): ?string
    {
        if ($bytes === null || $bytes <= 0) {
            return null;
        }

        if ($bytes >= 1024 * 1024) {
            return number_format($bytes / (1024 * 1024), 1, ',', '.').' MB';
        }

        return max(1, (int) round($bytes / 1024)).' KB';
    }
}
