<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Modules\Treinamento\Enums\PublicoAlvo;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use Illuminate\Database\Eloquent\Model;

/**
 * Porta de entrada do aluno na sala de aula, igual para os dois escopos
 * (servidor no SDC, cidadao no portal): decide quem pode ver o curso.
 */
final class InscricaoDoAluno
{
    /**
     * 404 se o curso nao e EAD, nao esta publicado ou (sem inscricao aprovada)
     * a pessoa nem ve o curso; 403 se nao ha inscricao APROVADA. Com inscricao
     * aprovada o acesso nao reconfere publico, modo nem lista.
     */
    public static function aprovada(Treinamento $treinamento, ?Model $inscrito): Inscricao
    {
        abort_if($inscrito === null || ! $treinamento->isEad() || ! $treinamento->estaPublicado(), 404);

        $inscricao = self::inscricaoAprovadaOu403($treinamento, $inscrito);
        $bloqueio = $treinamento->bloqueioDoAluno();
        abort_if($bloqueio !== null, 403, (string) $bloqueio);

        // O curso ja esta em maos: quem seguir pela inscricao nao o le de novo.
        return $inscricao->setRelation('treinamento', $treinamento);
    }

    /**
     * Inscricao aprovada do proprio aluno, para avaliar o curso (qualquer
     * tipo, nao so EAD). Se a avaliacao ja esta liberada (requisitos cumpridos,
     * curso que ainda permite concluir) decide o AvaliacaoCursoService. A
     * inscricao vem sempre do usuario autenticado, nunca da URL: nao ha como
     * avaliar a inscricao de outra pessoa.
     */
    public static function paraAvaliar(Treinamento $treinamento, ?Model $inscrito): Inscricao
    {
        abort_if($inscrito === null || ! $treinamento->exigeAvaliacaoParaConcluir(), 404);

        $inscricao = self::inscricaoAprovadaOu403($treinamento, $inscrito);

        return $inscricao->setRelation('treinamento', $treinamento);
    }

    /**
     * Inscricao APROVADA da pessoa: com ela o acesso esta garantido. Sem ela,
     * 404 se a pessoa nem ve o curso (nao o revela) e 403 se ve.
     */
    private static function inscricaoAprovadaOu403(Treinamento $treinamento, Model $inscrito): Inscricao
    {
        $inscricao = Inscricao::query()
            ->porTreinamento($treinamento->id)
            ->where('inscrito_type', $inscrito->getMorphClass())
            ->where('inscrito_id', $inscrito->getKey())
            ->where('status', StatusInscricao::APROVADA->value)
            ->first();

        if ($inscricao !== null) {
            return $inscricao;
        }

        abort_unless(VisibilidadeDoCurso::podeVer($treinamento, $inscrito, PublicoAlvo::de($inscrito)), 404);
        abort(403, 'Você não tem inscrição aprovada neste curso.');
    }

    /**
     * Curso publicado pelo slug do link publico (escopo do portal).
     */
    public static function cursoPublicado(string $slug): Treinamento
    {
        return Treinamento::query()->publicado()->where('link_publico_slug', $slug)->firstOrFail();
    }

    /**
     * Item que pertence ao curso (e a uma pasta ativa); 404 caso contrario.
     */
    public static function item(Treinamento $treinamento, int $itemId): ModuloItem
    {
        return ModuloItem::query()
            ->whereKey($itemId)
            ->whereIn('modulo_id', Modulo::query()->where('treinamento_id', $treinamento->id)->select('id'))
            ->firstOrFail();
    }
}
