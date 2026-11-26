<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Console;

use App\Models\User;
use App\Modules\Treinamento\Models\MaterialBiblioteca;
use App\Modules\Treinamento\Requests\Biblioteca\MaterialStoreRequest;
use App\Modules\Treinamento\Services\BibliotecaService;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use JsonException;

/**
 * Carga de materiais na Biblioteca (Integracao de Saberes) a partir de uma pasta
 * com manifesto.json: uma lista de objetos com arquivo, capa (opcional) e
 * nome_download (opcional), caminhos relativos a pasta, e os mesmos campos do
 * cadastro pela tela (titulo, descricao, tipo, tema, visibilidade, destaque,
 * paginas).
 *
 * Grava pelo mesmo BibliotecaService da tela de gestao. Valida o manifesto
 * inteiro antes de gravar o primeiro material (erro em um item nao deixa carga
 * pela metade). Arquivo e capa passam pelas mesmas regras da tela (tipo e
 * tamanho) e tem de estar dentro da pasta. Material com o mesmo titulo ja na
 * Biblioteca, inclusive retirado, e pulado: rodar de novo nao duplica nem
 * ressuscita o que foi retirado.
 */
class ImportarBibliotecaCommand extends Command
{
    protected $signature = 'treinamento:biblioteca-importar
        {diretorio : Pasta com manifesto.json e os arquivos}
        {--autor= : users.id registrado como autor dos materiais}';

    protected $description = 'Importa materiais para a Biblioteca (Integracao de Saberes) a partir de um manifesto';

    /** Campos do cadastro que vem do manifesto (as regras sao as da tela). */
    private const CAMPOS = ['titulo', 'descricao', 'tipo', 'tema', 'visibilidade', 'destaque', 'paginas'];

    public function handle(BibliotecaService $biblioteca): int
    {
        $pasta = rtrim((string) $this->argument('diretorio'), '/\\');
        $autor = (int) $this->option('autor');

        if ($autor <= 0 || ! User::query()->whereKey($autor)->exists()) {
            $this->error('Informe --autor com o id de um usuario existente: ele fica como autor dos materiais.');

            return self::FAILURE;
        }

        $itens = $this->lerManifesto($pasta);
        if ($itens === null) {
            return self::FAILURE;
        }

        $erros = $this->validar($itens, $pasta);
        if ($erros !== []) {
            foreach ($erros as $erro) {
                $this->error($erro);
            }
            $this->error('Nada foi importado.');

            return self::FAILURE;
        }

        foreach ($itens as $item) {
            if (MaterialBiblioteca::query()->withTrashed()->where('titulo', $item['titulo'])->exists()) {
                $this->line("ja existe, pulado: {$item['titulo']}");

                continue;
            }

            $arquivo = $this->arquivo($pasta, $item['arquivo'], $item['nome_download'] ?? null);
            $capa = empty($item['capa']) ? null : $this->arquivo($pasta, $item['capa']);
            $biblioteca->criar(Arr::only($item, self::CAMPOS), $arquivo, $capa, $autor);
            $this->info("importado: {$item['titulo']}");
        }

        return self::SUCCESS;
    }

    /** @return list<array<string, mixed>>|null */
    private function lerManifesto(string $pasta): ?array
    {
        $caminho = $pasta.'/manifesto.json';
        if (! is_file($caminho)) {
            $this->error("Manifesto nao encontrado: {$caminho}");

            return null;
        }

        try {
            $itens = json_decode((string) file_get_contents($caminho), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->error('Manifesto invalido: '.$e->getMessage());

            return null;
        }

        if (! is_array($itens) || ! array_is_list($itens)) {
            $this->error('O manifesto deve ser uma lista de materiais.');

            return null;
        }

        return $itens;
    }

    /**
     * Mesmas regras de dados do cadastro pela tela (MaterialStoreRequest), mais a
     * existencia dos arquivos na pasta.
     *
     * @param  list<array<string, mixed>>  $itens
     * @return list<string>
     */
    private function validar(array $itens, string $pasta): array
    {
        $regras = Arr::only((new MaterialStoreRequest())->rules(), self::CAMPOS);
        $erros = [];

        foreach ($itens as $i => $item) {
            $rotulo = 'item '.($i + 1).' ('.($item['titulo'] ?? 'sem titulo').')';
            $validador = Validator::make(is_array($item) ? $item : [], $regras);

            foreach ($validador->errors()->all() as $mensagem) {
                $erros[] = "{$rotulo}: {$mensagem}";
            }
            foreach (['arquivo', 'capa'] as $campo) {
                $erros = [...$erros, ...$this->errosDoArquivo($campo, $item[$campo] ?? null, $pasta, $rotulo)];
            }
        }

        return $erros;
    }

    /**
     * Existencia, contencao na pasta e as regras de arquivo/capa da tela.
     *
     * @return list<string>
     */
    private function errosDoArquivo(string $campo, mixed $relativo, string $pasta, string $rotulo): array
    {
        if (empty($relativo) || ! is_string($relativo)) {
            return $campo === 'arquivo' ? ["{$rotulo}: falta o campo arquivo."] : [];
        }

        $caminho = $this->caminhoNaPasta($pasta, $relativo);
        if ($caminho === null) {
            return ["{$rotulo}: arquivo nao encontrado ou fora da pasta: {$relativo}"];
        }

        $regras = Arr::only((new MaterialStoreRequest())->rules(), [$campo]);
        $validador = Validator::make([$campo => $this->arquivo($pasta, $relativo)], $regras, (new MaterialStoreRequest())->messages(), (new MaterialStoreRequest())->attributes());

        return array_map(fn (string $mensagem) => "{$rotulo}: {$mensagem}", $validador->errors()->all());
    }

    /** Caminho real do arquivo, so se existir e ficar dentro da pasta do manifesto. */
    private function caminhoNaPasta(string $pasta, string $relativo): ?string
    {
        $base = realpath($pasta);
        $real = realpath($pasta.'/'.$relativo);

        if ($base === false || $real === false || ! is_file($real)) {
            return null;
        }

        return str_starts_with($real, $base.DIRECTORY_SEPARATOR) ? $real : null;
    }

    /** Arquivo local como upload (modo teste: sem exigir is_uploaded_file). */
    private function arquivo(string $pasta, string $relativo, ?string $nome = null): UploadedFile
    {
        $caminho = $pasta.'/'.$relativo;

        return new UploadedFile($caminho, $nome ?? basename($caminho), null, null, true);
    }
}
