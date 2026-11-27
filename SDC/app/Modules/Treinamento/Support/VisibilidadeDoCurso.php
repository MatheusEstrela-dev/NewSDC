<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Models\User;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Enums\PublicoAlvo;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\ListaVip;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\TreinamentoCompdec;
use App\Modules\Treinamento\Models\TreinamentoProfessor;
use App\Modules\Treinamento\Models\TreinamentoRedec;
use App\Modules\Treinamento\Services\ProfessorService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Regra unica de quem ve um curso (modo de acesso, REDEC e lista VIP). PHP e SQL
 * saem da mesma regra: podeVer() usa restringir() numa consulta de uma linha.
 * Estatico e sem estado, seguro sob Octane.
 *
 * Qualquer clausula basta:
 *  (b) inscricao ativa da pessoa no curso (qualquer modo);
 *  (c) modo ABERTO e publico do ponto (ou sem filtro de publico);
 *  (a) modo restrito e a pessoa gerencia tudo ou e professor designado;
 *  (r) modo REDECS, publico da pessoa e (CEDEC central ou REDEC do curso);
 *  (m) modo COMPDECS, publico da pessoa e (CEDEC central ou municipio da COMPDEC da pessoa entre os do curso);
 *  (d) modo LISTA_VIP e CPF da pessoa na lista do curso.
 * A gestao so levanta restricoes; nunca muda o filtro de publico do curso ABERTO.
 * Ver nao e se inscrever: no LISTA_VIP so a lista se inscreve, nem a gestao escapa.
 */
final class VisibilidadeDoCurso
{
    /** Gestor ou editor de cursos: ve os cursos restritos. */
    public static function gerenciaTudo(?Model $pessoa): bool
    {
        return $pessoa instanceof User
            && ($pessoa->can('treinamento.gestor.acessar') || $pessoa->can(ProfessorService::PERMISSAO_ADMIN));
    }

    public static function restringir(Builder $query, ?Model $pessoa, ?PublicoAlvo $publico = null): Builder
    {
        $tabela = $query->getModel()->getTable();
        $modo = "{$tabela}.modo_acesso";
        $publicoCurso = "{$tabela}.publico_alvo";

        // Decidido em PHP, uma vez, antes de montar a consulta (sem JOIN entre bancos).
        $gerencia = self::gerenciaTudo($pessoa);
        $deDaPessoa = $pessoa !== null ? PublicoAlvo::de($pessoa) : null;
        $central = $pessoa instanceof User
            && $deDaPessoa === PublicoAlvo::SERVIDORES
            && RedecDaPessoa::ehCedecCentral($pessoa);
        $redecId = $pessoa !== null && ! $central ? RedecDaPessoa::redecId($pessoa) : null;
        $municipioId = $pessoa !== null && ! $central ? CompdecDaPessoa::municipioId($pessoa) : null;
        $cpf = $pessoa !== null ? PessoaPorCpf::cpfDe($pessoa) : '';
        $publicoCompativel = $deDaPessoa !== null && ($publico === null || $publico === $deDaPessoa);

        return $query->where(function (Builder $regra) use (
            $tabela, $modo, $publicoCurso, $publico, $pessoa, $gerencia, $deDaPessoa, $central, $redecId, $municipioId, $cpf, $publicoCompativel
        ) {
            // (c) curso aberto, no publico do ponto
            $regra->where(function (Builder $aberto) use ($modo, $publicoCurso, $publico) {
                $aberto->where($modo, ModoAcesso::ABERTO->value);
                if ($publico !== null) {
                    $aberto->where($publicoCurso, $publico->value);
                }
            });

            if ($pessoa === null) {
                return;
            }

            // (b) inscricao ativa
            $regra->orWhereExists(function (QueryBuilder $sub) use ($tabela, $pessoa) {
                $inscricao = (new Inscricao)->getTable();
                $sub->selectRaw('1')->from($inscricao)
                    ->whereColumn("{$inscricao}.treinamento_id", "{$tabela}.id")
                    ->where("{$inscricao}.inscrito_type", $pessoa->getMorphClass())
                    ->where("{$inscricao}.inscrito_id", $pessoa->getKey())
                    ->whereIn("{$inscricao}.status", StatusInscricao::valoresAtivos())
                    ->whereNull("{$inscricao}.deleted_at");
            });

            // (a) gestao levanta qualquer restricao
            if ($gerencia) {
                $regra->orWhere($modo, '<>', ModoAcesso::ABERTO->value);

                return;
            }

            // (a) professor designado
            if ($pessoa instanceof User) {
                $regra->orWhere(function (Builder $professor) use ($tabela, $modo, $pessoa) {
                    $designacao = (new TreinamentoProfessor)->getTable();
                    $professor->where($modo, '<>', ModoAcesso::ABERTO->value)
                        ->whereExists(function (QueryBuilder $sub) use ($tabela, $designacao, $pessoa) {
                            $sub->selectRaw('1')->from($designacao)
                                ->whereColumn("{$designacao}.treinamento_id", "{$tabela}.id")
                                ->where("{$designacao}.user_id", $pessoa->getKey());
                        });
                });
            }

            // (r) REDECS: publico da pessoa e (central ou REDEC do curso)
            if ($publicoCompativel && ($central || $redecId !== null)) {
                $regra->orWhere(function (Builder $redecs) use ($tabela, $modo, $publicoCurso, $deDaPessoa, $central, $redecId) {
                    $redecs->where($modo, ModoAcesso::REDECS->value)
                        ->where($publicoCurso, $deDaPessoa->value);

                    if (! $central) {
                        $redecs->whereExists(function (QueryBuilder $sub) use ($tabela, $redecId) {
                            $liberadas = (new TreinamentoRedec)->getTable();
                            $sub->selectRaw('1')->from($liberadas)
                                ->whereColumn("{$liberadas}.treinamento_id", "{$tabela}.id")
                                ->where("{$liberadas}.redec_id", $redecId);
                        });
                    }
                });
            }

            // (m) COMPDECS: publico da pessoa e (central ou municipio da COMPDEC do curso)
            if ($publicoCompativel && ($central || $municipioId !== null)) {
                $regra->orWhere(function (Builder $compdecs) use ($tabela, $modo, $publicoCurso, $deDaPessoa, $central, $municipioId) {
                    $compdecs->where($modo, ModoAcesso::COMPDECS->value)
                        ->where($publicoCurso, $deDaPessoa->value);

                    if (! $central) {
                        $compdecs->whereExists(function (QueryBuilder $sub) use ($tabela, $municipioId) {
                            $liberadas = (new TreinamentoCompdec)->getTable();
                            $sub->selectRaw('1')->from($liberadas)
                                ->whereColumn("{$liberadas}.treinamento_id", "{$tabela}.id")
                                ->where("{$liberadas}.municipio_id", $municipioId);
                        });
                    }
                });
            }

            // (d) LISTA_VIP: o publico do curso nao importa
            if ($cpf !== '') {
                $regra->orWhere(function (Builder $lista) use ($tabela, $modo, $cpf) {
                    $lista->where($modo, ModoAcesso::LISTA_VIP->value)
                        ->whereExists(self::cpfNaLista($tabela, $cpf));
                });
            }
        });
    }

    public static function podeVer(Treinamento $curso, ?Model $pessoa, ?PublicoAlvo $publico = null): bool
    {
        $aberto = $curso->modo_acesso === ModoAcesso::ABERTO;

        // Atalhos sem consulta: (c) e (a) gestao.
        if ($aberto && ($publico === null || $curso->publico_alvo === $publico)) {
            return true;
        }

        if (! $aberto && self::gerenciaTudo($pessoa)) {
            return true;
        }

        return self::restringir(Treinamento::query()->whereKey($curso->getKey()), $pessoa, $publico)->exists();
    }

    /** Cursos em que a lista VIP nao barra a inscricao da pessoa (os demais modos passam). */
    public static function restringirAInscritiveis(Builder $query, ?Model $pessoa): Builder
    {
        $tabela = $query->getModel()->getTable();
        $cpf = $pessoa !== null ? PessoaPorCpf::cpfDe($pessoa) : '';

        return $query->where(function (Builder $regra) use ($tabela, $cpf) {
            $regra->where("{$tabela}.modo_acesso", '<>', ModoAcesso::LISTA_VIP->value);

            if ($cpf !== '') {
                $regra->orWhereExists(self::cpfNaLista($tabela, $cpf));
            }
        });
    }

    /** Fora da lista VIP ninguem se inscreve, nem quem gerencia o curso. */
    public static function listaPermiteInscricao(Treinamento $curso, ?Model $pessoa): bool
    {
        return $curso->modo_acesso !== ModoAcesso::LISTA_VIP
            || self::restringirAInscritiveis(Treinamento::query()->whereKey($curso->getKey()), $pessoa)->exists();
    }

    /** Fora da regra a resposta e 404, para nao revelar o curso. */
    public static function exigir(Treinamento $curso, ?Model $pessoa, ?PublicoAlvo $publico = null): void
    {
        if (! self::podeVer($curso, $pessoa, $publico)) {
            abort(404);
        }
    }

    private static function cpfNaLista(string $tabela, string $cpf): Closure
    {
        return function (QueryBuilder $sub) use ($tabela, $cpf) {
            $vip = (new ListaVip)->getTable();
            $sub->selectRaw('1')->from($vip)
                ->whereColumn("{$vip}.treinamento_id", "{$tabela}.id")
                ->where("{$vip}.cpf", $cpf);
        };
    }
}
