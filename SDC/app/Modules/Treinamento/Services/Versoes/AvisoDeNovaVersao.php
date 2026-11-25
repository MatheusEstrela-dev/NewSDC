<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\Versoes;

use App\Models\User;
use App\Modules\Notificacoes\DTO\NotificacaoSpec;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Jobs\AvisarNovaVersaoNoSinoJob;
use App\Modules\Treinamento\Mail\NovaVersaoDisponivelMail;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Support\VisibilidadeDoCurso;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Enfileira o aviso "versao nova disponivel" para o servidor que se formou
 * (inscricao concluida) numa versao anterior do mesmo curso e tem e-mail
 * cadastrado. Cidadao fica de fora: a atualizacao so existe em Meus cursos.
 *
 * Quem recebe o e-mail recebe tambem o card no sino (se o sino do modulo estiver
 * ligado na preferencia), por um job so na fila de notificacoes
 * (AvisarNovaVersaoNoSinoJob): o publicar paga um push a mais, nunca uma
 * escrita por pessoa.
 *
 * Quem nao ve a versao nova nao recebe o aviso (VisibilidadeDoCurso::podeVer, com
 * publico nulo). Versao ABERTA nao consulta nada por pessoa; so a versao restrita (REDEC ou lista)
 * faz 1 a 2 consultas por pessoa, e nunca uma por pessoa nas demais.
 * Papeis, permissoes e orgao dos inscritos sao carregados em lote antes do laco.
 */
class AvisoDeNovaVersao
{
    private const MODULO = 'treinamento';

    private const ROTA_MEUS_CURSOS = 'treinamentos.aluno.index';

    /** Titulo do curso no card: com o prefixo e o rotulo, cabe nos 120 do TextoSeguro sem cortar a versao. */
    private const LIMITE_TITULO_DO_CURSO = 90;

    /** Comeco do "O que mudou" no card (o painel mostra duas linhas); o texto inteiro vai no e-mail. */
    private const LIMITE_TRECHO_DAS_NOTAS = 200;

    /** @return int quantidade de e-mails enfileirados */
    public function avisar(Treinamento $nova): int
    {
        if ($nova->curso_id === null || $nova->versao <= 1) {
            return 0;
        }

        $curso = (string) $nova->titulo;
        $rotulo = $nova->rotuloDeVersao();
        $urlMeusCursos = route(self::ROTA_MEUS_CURSOS);
        $enviados = [];
        $noSino = [];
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
            $noSino[] = (int) $inscrito->getKey();
            Mail::to($email)->queue(new NovaVersaoDisponivelMail((string) $inscrito->name, $curso, $rotulo, $nova->versao_notas, $urlMeusCursos));
        }

        if ($noSino !== []) {
            AvisarNovaVersaoNoSinoJob::dispatch((int) $nova->getKey(), $noSino);
        }

        return count($enviados);
    }

    /**
     * Card do sino da versao publicada. So o canal do sino: o e-mail desta versao
     * ja e o NovaVersaoDisponivelMail, e o despachante nao manda outro generico.
     * Sanitizacao e limites finais ficam no modulo de notificacoes (TextoSeguro).
     */
    public function cardDoSino(Treinamento $nova): NotificacaoSpec
    {
        $notas = Str::squish((string) $nova->versao_notas);

        return new NotificacaoSpec(
            modulo: self::MODULO,
            titulo: 'Nova versão: '.Str::limit((string) $nova->titulo, self::LIMITE_TITULO_DO_CURSO).' '.$nova->rotuloDeVersao(),
            mensagem: $notas === ''
                ? 'Atualize para a versão nova em Meus cursos.'
                : Str::limit($notas, self::LIMITE_TRECHO_DAS_NOTAS),
            tipo: 'info',
            // Um card por curso: versoes publicadas em sequencia somam no mesmo card.
            groupKey: self::MODULO.':versao:'.$nova->curso_id,
            // Relativa, como nos demais cards: o worker nao conhece o host de quem clica.
            acaoUrl: route(self::ROTA_MEUS_CURSOS, [], false),
            acaoTexto: 'Abrir Meus cursos',
            canais: ['canal_sistema'],
        );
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
