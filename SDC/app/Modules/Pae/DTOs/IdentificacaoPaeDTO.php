<?php

declare(strict_types=1);

namespace App\Modules\Pae\DTOs;

/** De qual PAE o protocolo trata: barragem, empreendedor, municipio e coordenador. */
final readonly class IdentificacaoPaeDTO
{
    public function __construct(
        public ?string $barragemNome = null,
        public ?string $empreendedorNome = null,
        public ?int $municipioId = null,
        public ?string $coordPaeNome = null,
        public ?string $coordPaeEmail = null,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $texto = static fn (string $campo): ?string => trim((string) ($data[$campo] ?? '')) ?: null;

        return new self(
            barragemNome: $texto('barragem_nome'),
            empreendedorNome: $texto('empreendedor_nome'),
            municipioId: empty($data['municipio_id']) ? null : (int) $data['municipio_id'],
            coordPaeNome: $texto('coord_pae_nome'),
            coordPaeEmail: $texto('coord_pae_email'),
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
        ];
    }
}
