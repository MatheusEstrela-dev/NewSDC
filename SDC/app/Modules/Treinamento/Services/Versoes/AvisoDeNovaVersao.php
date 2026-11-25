<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\Versoes;

use App\Models\User;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Mail\NovaVersaoDisponivelMail;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Support\VisibilidadeDoCurso;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Enfileira o aviso "versao nova disponivel" para o servidor que se formou
 * (inscricao concluida) numa versao anterior do mesmo curso e tem e-mail
 * cadastrado. Cidadao fica de fora: a atualizacao so existe em Meus cursos.
 *
 * Quem nao ve a versao nova nao recebe o aviso (VisibilidadeDoCurso::podeVer, com
 * publico nulo). Versao ABERTA nao consulta nada por pessoa; so a versao restrita (REDEC ou lista)
 * faz 1 a 2 consultas por pessoa, e nunca uma por pessoa nas demais.
 * Papeis, permissoes e orgao dos inscritos sao carregados em lote antes do laco.
 */
class AvisoDeNovaVersao
{
    /** @return int quantidade de e-mails enfileirados */
    public function avisar(Treinamento $nova): int
    {
        if ($nova->curso_id === null || $nova->versao <= 1) {
            return 0;
        }

        $curso = (string) $nova->titulo;
        $rotulo = $nova->rotuloDeVersao();
        $urlMeusCursos = route('treinamentos.aluno.index');
        $enviados = [];
        $restrita = $nova->modo_acesso !== ModoAcesso::ABERTO;

        foreach ($this->formadosEmVersaoAnterior($nova) as $inscricao) {
            $inscrito = $inscricao->inscrito;
            $email = $inscrito === null ? '' : trim((string) $inscrito->email);
            $chave = mb_strtolower($email);
            if ($email === '' || isset($enviados[$chave])) {
                continue;
            }
            if ($restrita && ! VisibilidadeDoCurso::podeVer($nova, $inscrito)) {
                continue;
            }

            $enviados[$chave] = true;
            Mail::to($email)->queue(new NovaVersaoDisponivelMail((string) $inscrito->name, $curso, $rotulo, $nova->versao_notas, $urlMeusCursos));
        }

        return count($enviados);
    }

    /**
     * Uma consulta para as inscricoes; o morphTo carrega um lote por modalidade de
     * inscrito, nunca uma consulta por pessoa.
     *
     * @return Collection<int, Inscricao>
     */
    private function formadosEmVersaoAnterior(Treinamento $nova): Collection
    {
        $anteriores = Treinamento::query()
            ->where('curso_id', $nova->curso_id)
            ->where('modalidade', ModalidadeTreinamento::EAD->value)
            ->where('versao', '<', $nova->versao)
            ->select('id');

        return Inscricao::query()
            ->whereIn('treinamento_id', $anteriores)
            ->whereNotNull('concluido_em')
            ->where('inscrito_type', (new User)->getMorphClass())
            ->with(['inscrito' => fn ($q) => $q->with(['roles', 'permissions', 'orgaoPrincipal'])])
            ->get();
    }
}
