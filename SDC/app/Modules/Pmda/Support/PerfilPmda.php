<?php

declare(strict_types=1);

namespace App\Modules\Pmda\Support;

use App\Models\User;
use App\Modules\Compdec\Enums\TipoOrgao;
use App\Support\Perfil\MunicipioVinculado;
use App\Support\Perfil\OrgaoDeLotacao;

/**
 * Perfil do usuario no modulo PMDA.
 *
 * O legado decidia tudo com `user->tipo` (cedec|compdec) e `user->municipio_id`:
 * PmdaController::index() filtrava a listagem por municipio e create() gravava o
 * PMDA no municipio do usuario, sem nenhum seletor. Nenhuma das duas colunas
 * existe no NewSDC -- o perfil institucional vem de `compdec_orgaos.tipo` e o
 * territorio de `compdec_orgaos.municipio_id`.
 *
 * Value object imutavel: resolve uma vez e e passado adiante.
 */
final readonly class PerfilPmda
{
    private function __construct(
        private ?TipoOrgao $tipoOrgao,
        private ?int $municipioId,
        private bool $irrestrito,
        private ?int $municipioVinculado = null,
    ) {}

    public static function deUsuario(User $user): self
    {
        $orgao = OrgaoDeLotacao::resolver($user);

        $tipo = null;
        if ($orgao !== null && $orgao->tipo !== null) {
            $tipo = $orgao->tipo instanceof TipoOrgao
                ? $orgao->tipo
                : TipoOrgao::tryFrom((string) $orgao->tipo);
        }

        return new self(
            tipoOrgao: $tipo,
            municipioId: $orgao?->municipio_id === null ? null : (int) $orgao->municipio_id,
            // Mesmo papel do Gate::before em AuthServiceProvider. O bypass de
            // POLICY nao alcancava a listagem porque o recorte territorial e
            // filtro de QUERY, e nao autorizacao: o super-admin lotado num
            // COMPDEC via so o proprio municipio.
            irrestrito: $user->hasRole('super-admin'),
            // Onde a pessoa grava (users.municipio_id; em COMPDEC, o do orgao): e o que deixa o
            // servidor de REDEC ou CEDEC com municipio vinculado abrir PMDA dele.
            municipioVinculado: MunicipioVinculado::id($user),
        );
    }

    /**
     * Territorio do usuario. Null para CEDEC, REDEC e usuario sem orgao: nenhum
     * dos tres e restrito a um municipio.
     */
    public function municipioId(): ?int
    {
        return $this->eCompdec() ? $this->municipioId : null;
    }

    /**
     * Municipio que RESTRINGE a leitura. Null = ve o estado inteiro.
     *
     * Existe separado de municipioId() porque as duas perguntas so PARECEM a
     * mesma: "de onde eu sou" (onde gravar) e "o que eu posso ver". Para quase
     * todo mundo a resposta coincide, mas nao para o super-admin, que tem
     * municipio proprio para criar E precisa enxergar tudo. Unificar as duas
     * obrigaria a escolher entre o overview e o botao Novo PMDA.
     */
    public function municipioDoEscopo(): ?int
    {
        return $this->irrestrito ? null : $this->municipioId();
    }

    /** Le sem recorte territorial (super-admin). */
    public function eIrrestrito(): bool
    {
        return $this->irrestrito;
    }

    /**
     * Filtros de listagem com o recorte do perfil imposto por cima.
     *
     * O municipio SOBRESCREVE `municipio_id` em vez de so preencher quando
     * vazio: e isso que faz `?municipio_id=<outro>` na URL nao vazar a listagem
     * de outro municipio. Perfil estadual recebe os filtros intactos.
     *
     * Mora aqui, e nao nos controllers, porque a listagem de planos, o export e
     * a fila de analises aplicam a mesma regra.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function aplicarEscopo(array $filtros): array
    {
        if ($this->municipioDoEscopo() !== null) {
            $filtros['municipio_id'] = $this->municipioDoEscopo();
        }

        return $filtros;
    }

    /**
     * Municipio em que o PMDA novo e gravado: o vinculado ao usuario (no legado,
     * Auth::user()->municipio_id). Em COMPDEC e o do orgao; em REDEC e CEDEC, o escolhido na
     * edicao do usuario. Nao restringe a leitura (isso e municipioDoEscopo()).
     */
    public function municipioParaGravar(): ?int
    {
        return $this->eCompdec() && $this->municipioId !== null ? $this->municipioId : $this->municipioVinculado;
    }

    /**
     * Quem cria PMDA e o municipio. No legado nao havia seletor: create()
     * gravava direto em Auth::user()->municipio_id. Sem municipio vinculado
     * (CEDEC ou REDEC que nao escolheu um) nao ha onde gravar.
     */
    public function podeCriarPmda(): bool
    {
        return $this->municipioParaGravar() !== null;
    }

    public function eCedec(): bool
    {
        return $this->tipoOrgao === TipoOrgao::CEDEC;
    }

    public function eCompdec(): bool
    {
        return $this->tipoOrgao === TipoOrgao::COMPDEC;
    }
}
