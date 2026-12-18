<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support\Checklist;

use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Enums\RespostaChecklist;
use App\Modules\Pae\Enums\TipoItemChecklist;

/**
 * Regras do checklist GMG 83 sobre as respostas de um protocolo: o que e
 * pendencia, o que falta e o que impede cada avanco de etapa. Fonte unica: o
 * guard da maquina de estados, a triagem, a notificacao e a tela leem daqui.
 *
 * Classe pura: recebe os itens prontos (ver LeitorChecklist) e nao consulta nada.
 *
 * @phpstan-type Item array{codigo: string, texto: string, pasta: string, pasta_slug: string, tipo: string, gravidade: ?string, artigos: ?string, desfavoravel: ?string, resposta: ?string, observacao: ?string}
 * @phpstan-type Impedimento array{mensagem: string, itens: list<array{codigo: string, pasta: string, pasta_slug: string}>}
 */
final class AvaliacaoChecklist
{
    private const APTA = 'CP.1';

    private const APTA_COM_RESSALVAS = 'CP.2';

    private const PASSIVEL_DE_REPROVACAO = 'CP.5';

    /** Conclusoes que negam que a documentacao esta apta. */
    private const CONCLUSOES_DE_PENDENCIA = ['CP.3', 'CP.4', self::PASSIVEL_DE_REPROVACAO];

    /** "Todos os requisitos aplicaveis foram atendidos?" */
    private const TODOS_ATENDIDOS = 'R.1';

    /** "Existem itens Nao que exigem notificacao do empreendedor?" */
    private const EXIGE_NOTIFICACAO = 'R.2';

    /**
     * "Ha inconsistencia capaz de comprometer imediatamente a aprovacao?" Conclusao do
     * analista, como R.1 e R.2, e nao item a corrigir: com Sim, o empreendedor e
     * notificado das pendencias apontadas nos itens, e o protocolo nao segue para a
     * analise final nem e aprovado enquanto ela continuar Sim.
     */
    private const INCONSISTENCIA = 'R.3';

    private const IMPEDEM_APROVACAO = ['sumaria', 'reprovacao'];

    private const IMPEDEM_CCPAE = ['sumaria', 'reprovacao', 'ccpae'];

    /**
     * Entrega na CEDEC dentro do prazo (art. 120): fato passado, que o empreendedor
     * nao tem como corrigir. Pesa na decisao de admissibilidade; admitido o PAE
     * apesar do atraso, vira ressalva em vez de barrar a aprovacao para sempre.
     */
    private const RESOLVIDO_NA_ADMISSAO = 'J.3';

    /** @var array<string, Item> */
    private readonly array $itens;

    /** @param list<Item> $itens */
    public function __construct(array $itens)
    {
        $this->itens = array_column($itens, null, 'codigo');
    }

    /**
     * Itens respondidos de forma desfavoravel ao PAE.
     *
     * @return list<Item>
     */
    public function pendencias(): array
    {
        return $this->filtrar(static fn (array $i): bool => $i['desfavoravel'] !== null && $i['resposta'] === $i['desfavoravel']);
    }

    /**
     * Pendencias que o empreendedor tem como corrigir: o que se notifica e o que
     * segura a analise final.
     *
     * @return list<Item>
     */
    public function cobraveis(): array
    {
        return array_values(array_filter($this->pendencias(), static fn (array $i): bool => $i['codigo'] !== self::RESOLVIDO_NA_ADMISSAO));
    }

    /**
     * Perguntas respondidas sobre o total: marcacao e texto livre ficam fora, como no ProgressoChecklist.
     *
     * @return array{respondidos: int, total: int}
     */
    public function progresso(): array
    {
        $perguntas = $this->filtrar(static fn (array $i): bool => $i['tipo'] === TipoItemChecklist::Resposta->value);

        return [
            'respondidos' => count(array_filter($perguntas, static fn (array $i): bool => $i['resposta'] !== null)),
            'total' => count($perguntas),
        ];
    }

    /**
     * "Nao se aplica", com a justificativa na observacao.
     *
     * @return list<Item>
     */
    public function naoAplicaveis(): array
    {
        return $this->filtrar(static fn (array $i): bool => $i['resposta'] === RespostaChecklist::NaoAplicavel->value);
    }

    /**
     * Opcoes marcadas da conclusao preliminar (CP).
     *
     * @return list<Item>
     */
    public function conclusoesMarcadas(): array
    {
        return $this->filtrar(static fn (array $i): bool => $i['tipo'] === TipoItemChecklist::Marcacao->value
            && $i['resposta'] === RespostaChecklist::Sim->value);
    }

    /**
     * Textos livres escritos, como as observacoes gerais (OG).
     *
     * @return list<Item>
     */
    public function textosLivres(): array
    {
        return $this->filtrar(static fn (array $i): bool => $i['tipo'] === TipoItemChecklist::Texto->value
            && trim((string) $i['observacao']) !== '');
    }

    /** @return list<Item> */
    public function semResposta(): array
    {
        return $this->filtrar(static fn (array $i): bool => $i['tipo'] === TipoItemChecklist::Resposta->value && $i['resposta'] === null);
    }

    /**
     * Pendencia sem dizer o que corrigir e "Nao se aplica" sem justificativa.
     *
     * @return list<Item>
     */
    public function semDescricao(): array
    {
        return $this->filtrar(static fn (array $i): bool => trim((string) $i['observacao']) === ''
            && ($i['resposta'] === RespostaChecklist::NaoAplicavel->value
                || ($i['desfavoravel'] !== null && $i['resposta'] === $i['desfavoravel'])));
    }

    /**
     * Para decidir a admissao basta responder: descrever cada falta e cobrado adiante,
     * na notificacao e no parecer.
     *
     * @return list<Impedimento>
     */
    public function impedimentosDaTriagem(): array
    {
        return $this->completude('Responda todos os itens do Anexo J.');
    }

    /** @return list<Impedimento> */
    public function impedimentosDaNotificacao(): array
    {
        $pendencias = $this->cobraveis();
        if ($pendencias === []) {
            return [$this->marcado(self::INCONSISTENCIA)
                ? $this->impedimentoDoCodigo('R.3 aponta inconsistência: marque como pendência o item que o empreendedor precisa corrigir e descreva o que corrigir.', self::INCONSISTENCIA)
                : self::impedimento('Nenhuma pendência no checklist: não há o que notificar ao empreendedor.')];
        }

        $semTexto = array_values(array_filter($pendencias, static fn (array $i): bool => trim((string) $i['observacao']) === ''));

        return $semTexto === [] ? [] : [self::impedimento('Descreva o que o empreendedor precisa corrigir em cada pendência.', $semTexto)];
    }

    /** @return list<Impedimento> */
    public function impedimentosPara(PaeProtocoloStatus $novo): array
    {
        return match ($novo) {
            PaeProtocoloStatus::ANALISE => [
                ...$this->completude(),
                ...$this->descricoes(),
                ...$this->pendenciasAbertas('Há pendências no checklist: notifique o empreendedor antes da análise final.'),
                ...$this->inconsistencia('R.3 aponta inconsistência que compromete a aprovação: notifique o empreendedor antes da análise final.'),
                ...$this->contradicoes(),
            ],
            PaeProtocoloStatus::APROVADO => $this->impedimentosDoParecerFavoravel(self::IMPEDEM_APROVACAO, 'Há pendências que impedem a aprovação.'),
            PaeProtocoloStatus::CCPAE => $this->impedimentosDoParecerFavoravel(self::IMPEDEM_CCPAE, 'Há pendências que impedem a emissão do CCPAE.'),
            PaeProtocoloStatus::REPROVADO => $this->impedimentosDaReprovacao(),
            default => [],
        };
    }

    /**
     * Retrato das respostas para guardar junto de uma decisao, notificacao ou
     * certificado: o checklist pode mudar depois, o retrato nao.
     *
     * @param  list<Item>|null  $itens
     * @return list<array{codigo: string, resposta: ?string, observacao: ?string}>
     */
    public function retrato(?array $itens = null): array
    {
        $respondidos = $itens ?? $this->filtrar(static fn (array $i): bool => $i['resposta'] !== null || $i['observacao'] !== null);

        return array_map(static fn (array $i): array => [
            'codigo' => $i['codigo'],
            'resposta' => $i['resposta'],
            'observacao' => $i['observacao'],
        ], $respondidos);
    }

    /**
     * @param  list<string>  $gravidades
     * @return list<Impedimento>
     */
    private function impedimentosDoParecerFavoravel(array $gravidades, string $mensagem): array
    {
        $impeditivas = array_values(array_filter(
            $this->cobraveis(),
            static fn (array $i): bool => in_array($i['gravidade'], $gravidades, true),
        ));

        $apta = $this->marcado(self::APTA);
        $impedimentos = [...$this->completude(), ...$this->descricoes()];
        if ($impeditivas !== []) {
            $impedimentos[] = self::impedimento($mensagem, $impeditivas);
        }
        array_push($impedimentos, ...$this->inconsistencia('R.3 aponta inconsistência que compromete a aprovação.'));
        if (! $apta && ! $this->marcado(self::APTA_COM_RESSALVAS)) {
            $impedimentos[] = $this->impedimentoDoCodigo('Marque a conclusão: documentação apta (CP.1) ou apta com ressalvas (CP.2).', self::APTA);
        }

        return [...$impedimentos, ...$this->contradicoes()];
    }

    /** @return list<Impedimento> */
    private function impedimentosDaReprovacao(): array
    {
        $impedimentos = [];
        if ($this->pendencias() === [] && ! $this->marcado(self::INCONSISTENCIA)) {
            $impedimentos[] = self::impedimento('A reprovação exige ao menos uma pendência registrada no checklist.');
        }
        if (! $this->marcado(self::PASSIVEL_DE_REPROVACAO)) {
            $impedimentos[] = $this->impedimentoDoCodigo('Marque a conclusão "Situação passível de reprovação" (CP.5).', self::PASSIVEL_DE_REPROVACAO);
        }

        return [...$impedimentos, ...$this->descricoes(), ...$this->contradicoes()];
    }

    /** @return list<Impedimento> */
    private function completude(string $mensagem = 'Responda todos os itens do checklist.'): array
    {
        $faltam = $this->semResposta();

        return $faltam === [] ? [] : [self::impedimento($mensagem, $faltam)];
    }

    /** @return list<Impedimento> */
    private function descricoes(): array
    {
        $faltam = $this->semDescricao();

        return $faltam === [] ? [] : [self::impedimento('Descreva as pendências e justifique os itens "Não se aplica".', $faltam)];
    }

    /** @return list<Impedimento> */
    private function inconsistencia(string $mensagem): array
    {
        return $this->marcado(self::INCONSISTENCIA) ? [$this->impedimentoDoCodigo($mensagem, self::INCONSISTENCIA)] : [];
    }

    /** @return list<Impedimento> */
    private function pendenciasAbertas(string $mensagem): array
    {
        $pendencias = $this->cobraveis();

        return $pendencias === [] ? [] : [self::impedimento($mensagem, $pendencias)];
    }

    /**
     * Conclusoes que se desmentem entre si ou desmentem as respostas.
     *
     * @return list<Impedimento>
     */
    private function contradicoes(): array
    {
        // R.3 com Sim desmente "apta", R.1 Sim e R.2 Nao do mesmo jeito que uma pendencia.
        $haPendencia = $this->pendencias() !== [] || $this->marcado(self::INCONSISTENCIA);
        $apta = $this->marcado(self::APTA);
        $comRessalvas = $this->marcado(self::APTA_COM_RESSALVAS);
        $conflitantes = array_values(array_filter(self::CONCLUSOES_DE_PENDENCIA, $this->marcado(...)));
        $resultado = [];

        if ($apta && $comRessalvas) {
            $resultado[] = $this->impedimentoDoCodigo('Escolha uma só conclusão: apta (CP.1) ou apta com ressalvas (CP.2).', self::APTA, self::APTA_COM_RESSALVAS);
        }
        if (($apta || $comRessalvas) && $conflitantes !== []) {
            $resultado[] = $this->impedimentoDoCodigo(
                'A conclusão "apta" não convive com '.implode(', ', $conflitantes).'.',
                $apta ? self::APTA : self::APTA_COM_RESSALVAS,
                ...$conflitantes,
            );
        }
        if ($apta && $haPendencia) {
            $resultado[] = $this->impedimentoDoCodigo('Com pendência em aberto a conclusão não pode ser "apta" (CP.1); use "apta com ressalvas" (CP.2) se couber.', self::APTA);
        }
        if ($haPendencia && $this->resposta(self::TODOS_ATENDIDOS) === RespostaChecklist::Sim->value) {
            $resultado[] = $this->impedimentoDoCodigo('R.1 diz que todos os requisitos foram atendidos, mas há pendências.', self::TODOS_ATENDIDOS);
        }
        // Ressalva e justamente a pendencia que nao exige notificacao.
        if ($haPendencia && ! $comRessalvas && $this->resposta(self::EXIGE_NOTIFICACAO) === RespostaChecklist::Nao->value) {
            $resultado[] = $this->impedimentoDoCodigo('R.2 diz que não há itens a notificar, mas há pendências.', self::EXIGE_NOTIFICACAO);
        }

        return $resultado;
    }

    private function marcado(string $codigo): bool
    {
        return $this->resposta($codigo) === RespostaChecklist::Sim->value;
    }

    private function resposta(string $codigo): ?string
    {
        return $this->itens[$codigo]['resposta'] ?? null;
    }

    /** @return Impedimento */
    private function impedimentoDoCodigo(string $mensagem, string ...$codigos): array
    {
        return self::impedimento($mensagem, array_values(array_intersect_key($this->itens, array_flip($codigos))));
    }

    /**
     * @param  list<Item>  $itens
     * @return Impedimento
     */
    private static function impedimento(string $mensagem, array $itens = []): array
    {
        return [
            'mensagem' => $mensagem,
            'itens' => array_map(static fn (array $i): array => ['codigo' => $i['codigo'], 'pasta' => $i['pasta'], 'pasta_slug' => $i['pasta_slug']], $itens),
        ];
    }

    /** @return list<Item> */
    private function filtrar(callable $criterio): array
    {
        return array_values(array_filter($this->itens, $criterio));
    }
}
