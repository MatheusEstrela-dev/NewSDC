<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services;

use App\Models\User;
use App\Modules\Treinamento\Enums\AcaoAcessoBiblioteca;
use App\Modules\Treinamento\Enums\VisibilidadeMaterial;
use App\Modules\Treinamento\Models\AcessoBiblioteca;
use App\Modules\Treinamento\Models\Cidadao;
use App\Modules\Treinamento\Models\MaterialBiblioteca;
use App\Modules\Treinamento\Support\MunicipioDoInscrito;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Regras da Biblioteca (Integracao de Saberes): quem ve o que, telemetria de
 * visualizacao/download e o ciclo do material (criar, atualizar, retirar).
 * Os controllers so delegam; o disco e o do ArquivoCursoService.
 */
class BibliotecaService
{
    private const CAMPOS = ['titulo', 'descricao', 'tipo', 'tema', 'visibilidade', 'destaque', 'paginas'];

    /** Mimes de imagem que a visualizacao e a capa podem abrir inline. */
    private const IMAGENS = ['image/jpeg', 'image/png', 'image/webp'];

    private const DIRETORIO_ARQUIVOS = 'biblioteca/arquivos';

    private const DIRETORIO_CAPAS = 'biblioteca/capas';

    /** Tamanho da coluna arquivo_nome (varchar). */
    private const TAMANHO_MAX_NOME = 255;

    public function __construct(private readonly ArquivoCursoService $arquivos) {}

    /**
     * Materiais que o ator enxerga: cidadao so PUBLICO, servidor todos. Retirado
     * (soft delete) nunca entra. Traz `downloads` por withCount. A permissao de
     * ver e checada na rota; o servico so separa cidadao de servidor.
     *
     * @return Builder<MaterialBiblioteca>
     */
    public function visiveisPara(User|Cidadao $ator): Builder
    {
        return $this->baseVisivel($ator)
            ->withCount(['acessos as downloads' => fn (Builder $query) => $query->where('acao', AcaoAcessoBiblioteca::DOWNLOAD->value)])
            ->orderByDesc('destaque')
            ->orderByDesc('publicado_em')
            ->orderByDesc('id');
    }

    public function totalVisivelPara(User|Cidadao $ator): int
    {
        return $this->baseVisivel($ator)->count();
    }

    /**
     * Total do card da pasta Integracao de Saberes: servidor sem a permissao de
     * ver nao recebe contagem (0); cidadao segue so PUBLICO.
     */
    public function totalNaPastaPara(User|Cidadao $ator): int
    {
        if ($ator instanceof User && ! $ator->can(MaterialBiblioteca::PERMISSAO_VER)) {
            return 0;
        }

        return $this->totalVisivelPara($ator);
    }

    /** @return Builder<MaterialBiblioteca> */
    private function baseVisivel(User|Cidadao $ator): Builder
    {
        return MaterialBiblioteca::query()->when(
            $ator instanceof Cidadao,
            fn (Builder $query) => $query->where('visibilidade', VisibilidadeMaterial::PUBLICO->value)
        );
    }

    /** @throws \Illuminate\Database\Eloquent\ModelNotFoundException quando invisivel ou retirado */
    public function encontrarPara(User|Cidadao $ator, int $id): MaterialBiblioteca
    {
        return $this->visiveisPara($ator)->findOrFail($id);
    }

    /** Municipio do cadastro de quem acessou (servidor: orgao principal; cidadao: cadastro). */
    public function registrarAcesso(MaterialBiblioteca $material, AcaoAcessoBiblioteca $acao, User|Cidadao $ator): void
    {
        AcessoBiblioteca::query()->create([
            'material_id' => $material->getKey(),
            'acao' => $acao,
            'ator_tipo' => $ator instanceof Cidadao ? AcessoBiblioteca::CIDADAO : AcessoBiblioteca::SERVIDOR,
            'ator_id' => $ator->getKey(),
            'municipio_id' => MunicipioDoInscrito::de($ator),
        ]);
    }

    /**
     * Visualizar abre no navegador (PDF e imagem); baixar entrega como anexo. O
     * acesso so e contado depois de o arquivo existir no disco.
     */
    public function responderArquivo(User|Cidadao $ator, int $id, AcaoAcessoBiblioteca $acao): StreamedResponse
    {
        $material = $this->encontrarPara($ator, $id);
        $download = $acao === AcaoAcessoBiblioteca::DOWNLOAD;
        abort_if(! $download && ! $material->exibivelNoNavegador(), 404);

        $resposta = $this->responder($material->arquivo_path, $material->arquivo_nome, $download, $material->arquivo_mime);
        $this->registrarAcesso($material, $acao, $ator);

        return $resposta;
    }

    /** Capa nao conta como acesso. */
    public function responderCapa(User|Cidadao $ator, int $id): StreamedResponse
    {
        $material = $this->encontrarPara($ator, $id);
        abort_if($material->capa_path === null || $material->capa_path === '', 404);

        return $this->responder($material->capa_path, 'capa-'.$material->getKey(), false, null);
    }

    /**
     * @param  array<string, mixed>  $dados  titulo, descricao, tipo, tema, visibilidade, destaque, paginas
     */
    public function criar(array $dados, UploadedFile $arquivo, ?UploadedFile $capa, int $autorId): MaterialBiblioteca
    {
        $campos = [
            ...Arr::only($dados, self::CAMPOS),
            ...$this->guardarArquivo($arquivo),
            'capa_path' => $capa ? $this->arquivos->guardar($capa, self::DIRETORIO_CAPAS)['arquivo_path'] : null,
            'publicado_em' => now(),
            'created_by' => $autorId,
            'updated_by' => $autorId,
        ];

        return MaterialBiblioteca::query()->create($campos);
    }

    /**
     * Arquivo novo substitui o antigo no disco; os acessos ficam (a tabela de
     * acessos aponta para o material, nao para o arquivo).
     *
     * @param  array<string, mixed>  $dados
     */
    public function atualizar(MaterialBiblioteca $material, array $dados, ?UploadedFile $arquivo, ?UploadedFile $capa, bool $removerCapa, int $autorId): MaterialBiblioteca
    {
        $arquivoAntigo = $material->arquivo_path;
        $capaAntiga = $material->capa_path;
        $campos = Arr::only($dados, self::CAMPOS) + ['updated_by' => $autorId];

        if ($arquivo) {
            $campos = $this->guardarArquivo($arquivo) + $campos;
        }
        if ($capa) {
            $campos['capa_path'] = $this->arquivos->guardar($capa, self::DIRETORIO_CAPAS)['arquivo_path'];
        } elseif ($removerCapa) {
            $campos['capa_path'] = null;
        }

        $material->update($campos);

        if ($arquivo) {
            $this->arquivos->apagar($arquivoAntigo);
        }
        if ($capaAntiga !== null && $capaAntiga !== $material->capa_path) {
            $this->arquivos->apagar($capaAntiga);
        }

        return $material->refresh();
    }

    /**
     * @return array{arquivo_path: string, arquivo_nome: string, arquivo_mime: ?string, arquivo_tamanho: int}
     */
    private function guardarArquivo(UploadedFile $arquivo): array
    {
        $guardado = $this->arquivos->guardar($arquivo, self::DIRETORIO_ARQUIVOS);
        $guardado['arquivo_nome'] = $this->encurtarNome($guardado['arquivo_nome']);

        return $guardado;
    }

    /** Nome acima do limite da coluna perde o meio, mas mantem a extensao. */
    private function encurtarNome(string $nome): string
    {
        if (mb_strlen($nome) <= self::TAMANHO_MAX_NOME) {
            return $nome;
        }

        $extensao = pathinfo($nome, PATHINFO_EXTENSION);
        $sufixo = $extensao !== '' ? '.'.$extensao : '';

        return mb_substr(pathinfo($nome, PATHINFO_FILENAME), 0, self::TAMANHO_MAX_NOME - mb_strlen($sufixo)).$sufixo;
    }

    /** Exclusao logica: some da vitrine, mas o historico de acessos continua. */
    public function retirar(MaterialBiblioteca $material, int $autorId): void
    {
        $material->update(['updated_by' => $autorId]);
        $material->delete();
    }

    /**
     * ArquivoCursoService::responder so abre PDF inline; imagem (capa e
     * visualizacao) tambem abre, desde que o mime seja de imagem conhecida.
     */
    private function responder(string $path, string $nome, bool $download, ?string $mime): StreamedResponse
    {
        $disco = Storage::disk(ArquivoCursoService::DISK);
        abort_unless($disco->exists($path), 404);

        if ($download || ! in_array($mime ?? $disco->mimeType($path), self::IMAGENS, true)) {
            return $this->arquivos->responder($path, $nome, $download, $mime);
        }

        return $disco->response($path, $nome, ['X-Content-Type-Options' => 'nosniff'], 'inline');
    }
}
