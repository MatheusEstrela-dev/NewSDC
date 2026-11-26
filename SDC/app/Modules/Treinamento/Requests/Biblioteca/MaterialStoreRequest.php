<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Biblioteca;

use App\Modules\Treinamento\Enums\TipoMaterial;
use App\Modules\Treinamento\Enums\VisibilidadeMaterial;
use App\Modules\Treinamento\Models\MaterialBiblioteca;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Cadastro de material da Biblioteca. A edicao herda e relaxa o arquivo. */
class MaterialStoreRequest extends FormRequest
{
    private const EXTENSOES = 'pdf,jpg,jpeg,png,webp,doc,docx,ppt,pptx,xls,xlsx,odt,odp,ods,zip,mp4';

    public function authorize(): bool
    {
        return $this->user()?->can(MaterialBiblioteca::PERMISSAO_GERENCIAR) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:160'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'tipo' => ['required', Rule::enum(TipoMaterial::class)],
            'tema' => ['nullable', 'string', 'max:80'],
            'visibilidade' => ['required', Rule::enum(VisibilidadeMaterial::class)],
            'destaque' => ['boolean'],
            'paginas' => ['nullable', 'integer', 'min:1'],
            'arquivo' => $this->regrasDoArquivo(),
            'capa' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }

    /** @return list<string> */
    protected function regrasDoArquivo(): array
    {
        return ['required', 'file', 'max:51200', 'mimes:'.self::EXTENSOES];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'titulo' => 'título',
            'descricao' => 'descrição',
            'tipo' => 'tipo',
            'tema' => 'tema',
            'visibilidade' => 'visibilidade',
            'destaque' => 'destaque',
            'paginas' => 'número de páginas',
            'arquivo' => 'arquivo',
            'capa' => 'capa',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'arquivo.required' => 'Envie o arquivo do material.',
            'arquivo.max' => 'O arquivo pode ter no máximo 50 MB.',
            'arquivo.mimes' => 'Formato não aceito. Use PDF, imagem (JPG, PNG, WebP), documento do Office ou OpenDocument, ZIP ou MP4.',
            'arquivo.uploaded' => 'Não foi possível enviar o arquivo. Ele pode exceder o limite de 50 MB.',
            'capa.image' => 'A capa deve ser uma imagem.',
            'capa.mimes' => 'A capa deve ser JPG, PNG ou WebP.',
            'capa.max' => 'A capa pode ter no máximo 4 MB.',
        ];
    }
}
