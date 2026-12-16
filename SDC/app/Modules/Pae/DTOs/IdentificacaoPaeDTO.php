<?php

declare(strict_types=1);

namespace App\Modules\Pae\DTOs;

/** Informacoes basicas do protocolo: de qual PAE ele trata e com quem falar. */
final readonly class IdentificacaoPaeDTO
{
    public function __construct(
        public ?string $barragemNome = null,
        public ?string $empreendedorNome = null,
        public ?int $municipioId = null,
        public ?string $coordPaeNome = null,
        public ?string $coordPaeEmail = null,
        public ?string $coordMunDefCiv = null,
        public ?string $coordMunCompdec = null,
        public ?string $metodoConstrutivo = null,
        public ?int $numZas = null,
        public ?int $nivelEmergencia = null,
    ) {}

    /** Colunas de pae_protocolos que guardam estas informacoes. */
    public static function campos(): array
    {
        return array_keys((new self())->toArray());
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $texto = static fn (string $campo): ?string => ($valor = trim((string) ($data[$campo] ?? ''))) === '' ? null : $valor;
        // Zero e valor: "sem emergencia" e "nenhuma ZAS" nao podem virar vazio.
        $numero = static fn (string $campo): ?int => is_numeric($data[$campo] ?? null) ? (int) $data[$campo] : null;

        return new self(
            barragemNome: $texto('barragem_nome'),
            empreendedorNome: $texto('empreendedor_nome'),
            municipioId: empty($data['municipio_id']) ? null : (int) $data['municipio_id'],
            coordPaeNome: $texto('coord_pae_nome'),
            coordPaeEmail: $texto('coord_pae_email'),
            coordMunDefCiv: $texto('coord_mun_def_civ'),
            coordMunCompdec: $texto('coord_mun_compdec'),
            metodoConstrutivo: $texto('metodo_construtivo'),
            numZas: $numero('num_zas'),
            nivelEmergencia: $numero('nivel_emergencia'),
        );
    }

    /**
     * Sugestao (ex.: leitura do PDF) que so ocupa o que ainda esta vazio: o que
     * o analista ja escreveu prevalece.
     *
     * @param  array<string, mixed>  $atual
     */
    public function semSobrescrever(array $atual): self
    {
        return self::fromArray([
            ...$this->toArray(),
            ...array_filter($atual, static fn ($valor): bool => $valor !== null),
        ]);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'barragem_nome' => $this->barragemNome,
            'empreendedor_nome' => $this->empreendedorNome,
            'municipio_id' => $this->municipioId,
            'coord_pae_nome' => $this->coordPaeNome,
            'coord_pae_email' => $this->coordPaeEmail,
            'coord_mun_def_civ' => $this->coordMunDefCiv,
            'coord_mun_compdec' => $this->coordMunCompdec,
            'metodo_construtivo' => $this->metodoConstrutivo,
            'num_zas' => $this->numZas,
            'nivel_emergencia' => $this->nivelEmergencia,
        ];
    }
}
