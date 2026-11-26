<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Models;

use App\Modules\Treinamento\Enums\TipoMaterial;
use App\Modules\Treinamento\Enums\VisibilidadeMaterial;
use App\Support\Database\UsaConexaoDeTreinamento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Material do acervo da Biblioteca (Integracao de Saberes). Retirar e exclusao
 * logica: o historico de acessos continua para os indicadores.
 */
class MaterialBiblioteca extends Model
{
    use SoftDeletes, UsaConexaoDeTreinamento;

    /** Permissoes da Biblioteca (rotas, Requests, controllers e servico leem daqui). */
    public const PERMISSAO_VER = 'treinamento.biblioteca.view';

    public const PERMISSAO_GERENCIAR = 'treinamento.biblioteca.manage';

    /** Mimes que o navegador abre na propria aba (Visualizar). */
    private const MIMES_EXIBIVEIS = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    protected $table = 'treinamento.biblioteca_materiais';

    protected $fillable = [
        'titulo',
        'descricao',
        'tipo',
        'tema',
        'visibilidade',
        'destaque',
        'arquivo_path',
        'arquivo_nome',
        'arquivo_mime',
        'arquivo_tamanho',
        'paginas',
        'capa_path',
        'publicado_em',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'tipo' => TipoMaterial::class,
        'visibilidade' => VisibilidadeMaterial::class,
        'destaque' => 'boolean',
        'publicado_em' => 'datetime',
        'arquivo_tamanho' => 'integer',
        'paginas' => 'integer',
    ];

    public function acessos(): HasMany
    {
        return $this->hasMany(AcessoBiblioteca::class, 'material_id');
    }

    public function exibivelNoNavegador(): bool
    {
        return in_array($this->arquivo_mime, self::MIMES_EXIBIVEIS, true);
    }
}
