<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Models;

use App\Modules\Treinamento\Enums\AcaoAcessoBiblioteca;
use App\Support\Database\UsaConexaoDeTreinamento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma visualizacao ou download de material da Biblioteca. O municipio e o do
 * cadastro de quem acessou no momento do acesso (NULL = sem vinculo).
 */
class AcessoBiblioteca extends Model
{
    use UsaConexaoDeTreinamento;

    public const SERVIDOR = 'SERVIDOR';

    public const CIDADAO = 'CIDADAO';

    public const UPDATED_AT = null;

    protected $table = 'treinamento.biblioteca_acessos';

    protected $fillable = ['material_id', 'acao', 'ator_tipo', 'ator_id', 'municipio_id'];

    protected $casts = [
        'acao' => AcaoAcessoBiblioteca::class,
        'material_id' => 'integer',
        'ator_id' => 'integer',
        'municipio_id' => 'integer',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(MaterialBiblioteca::class, 'material_id')->withTrashed();
    }
}
