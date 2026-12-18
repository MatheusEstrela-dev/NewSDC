<?php

declare(strict_types=1);

namespace App\Modules\Pae\Console;

use App\Mail\PaeNotificacaoMail;
use App\Models\Municipio;
use App\Models\User;
use App\Modules\Pae\Enums\NivelEmergencia;
use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\EmissaoProtocolo;
use App\Modules\Pae\Support\PrazoNotificacao;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Confere o SMTP do servidor com o e-mail da notificacao PAE: monta um exemplo
 * (protocolo em memoria, nada vai para o banco), envia NA HORA, sem passar pela
 * fila, e mostra o que o servidor de e-mail respondeu. A senha nunca aparece.
 */
class TestarEmailPae extends Command
{
    protected $signature = 'pae:testar-email
        {destino : E-mail que recebe a mensagem de teste}
        {--mailer= : Mailer do config/mail.php; sem ele, o do MAIL_MAILER}
        {--timeout=20 : Segundos de espera pelo servidor SMTP}';

    protected $description = 'Envia na hora, sem fila e sem gravar nada, um e-mail de exemplo da notificacao PAE para conferir o SMTP.';

    public function handle(): int
    {
        $destino = trim((string) $this->argument('destino'));
        if (filter_var($destino, FILTER_VALIDATE_EMAIL) === false) {
            $this->error("Endereco de e-mail invalido: {$destino}");

            return self::INVALID;
        }

        $mailer = (string) ($this->option('mailer') ?: config('mail.default'));
        $config = config("mail.mailers.{$mailer}");
        if (! is_array($config)) {
            $this->error("Mailer '{$mailer}' nao existe em config/mail.php.");

            return self::INVALID;
        }

        $transporte = (string) ($config['transport'] ?? $mailer);
        $smtp = $transporte === 'smtp';
        $servidor = $smtp ? $this->servidor($config) : "transporte {$transporte}";
        $this->line("Mailer: {$mailer} (transporte {$transporte})");
        if ($smtp) {
            // Porta bloqueada por firewall nao responde: sem limite, a espera seria a do PHP (60 s).
            config(["mail.mailers.{$mailer}.timeout" => max(1, (int) $this->option('timeout'))]);
            Mail::purge($mailer);
            $this->line("Servidor: {$servidor}");
            $this->line('Usuario: '.($this->texto($config['username'] ?? null) ?? '(sem autenticacao)')
                .' | Senha: '.($this->texto($config['password'] ?? null) === null ? 'nao definida' : 'definida'));
        } else {
            $this->warn("O mailer '{$mailer}' nao usa SMTP: a mensagem nao sai deste servidor. Use --mailer=smtp para testar o SMTP.");
        }
        $this->line('Remetente: '.($this->texto(config('mail.from.address')) ?? '(MAIL_FROM_ADDRESS vazio)'));
        $this->line("Enviando o exemplo da notificacao PAE para {$destino}...");

        $inicio = microtime(true);
        try {
            $enviado = Mail::mailer($mailer)->to($destino)->sendNow($this->exemplo());
        } catch (Throwable $e) {
            $this->error('Falha no envio por '.$servidor.': '.$this->semSenha($e->getMessage(), $config));

            return self::FAILURE;
        }

        $segundos = number_format(microtime(true) - $inicio, 1, ',', '');
        $this->info("E-mail aceito por {$servidor} em {$segundos} s.");
        if ($enviado !== null) {
            $this->line('Message-ID: '.$enviado->getMessageId());
            $resposta = $smtp ? $this->ultimaResposta((string) $enviado->getDebug()) : null;
            if ($resposta !== null) {
                $this->line('Resposta do servidor: '.$this->semSenha($resposta, $config));
            }
        }

        return self::SUCCESS;
    }

    /** O mesmo e-mail da emissao real, sobre um protocolo de exemplo montado em memoria. */
    private function exemplo(): PaeNotificacaoMail
    {
        $hoje = now();
        $protocolo = new PaeProtocolo([
            'num_protocolo' => 'TESTE-SMTP',
            'status' => PaeProtocoloStatus::NOTIFICACAO->value,
            'dt_entrada' => $hoje->copy()->subDays(10)->toDateString(),
            'barragem_nome' => 'Barragem de exemplo',
            'empreendedor_nome' => 'Empreendedor de exemplo',
            'metodo_construtivo' => 'Jusante',
            'nivel_emergencia' => NivelEmergencia::SemEmergencia->value,
            'num_zas' => 1,
            'coord_pae_nome' => 'Coordenador de exemplo',
            'coord_mun_def_civ' => 'Coordenador municipal de exemplo',
        ]);
        // Relacoes ja resolvidas: a emissao nao vai ao banco.
        $protocolo->setRelation('analistaAtual', new User(['name' => 'Analista de exemplo']));
        $protocolo->setRelation('municipio', new Municipio(['nome' => 'Belo Horizonte', 'uf' => 'MG']));
        $protocolo->setRelation('empreendimento', null);
        $protocolo->setRelation('analise', null);

        return new PaeNotificacaoMail(
            protocoloNumero: 'TESTE-SMTP',
            barragemNome: 'Barragem de exemplo',
            ciclo: 1,
            numSei: '0000000.000000/0000-00',
            dtNotificacao: $hoje->format('d/m/Y'),
            prazoFinal: PrazoNotificacao::vencimento($hoje)->format('d/m/Y'),
            pendencias: [[
                'codigo' => 'A.1',
                'pasta' => 'Anexo A',
                'texto' => 'Exemplo de item do checklist GMG 83 (mensagem de teste do SMTP).',
                'artigos' => null,
                'observacao' => 'Nada a corrigir: este e-mail só confere o envio.',
            ]],
            emissao: EmissaoProtocolo::basica($protocolo),
        );
    }

    /** host:porta, de MAIL_HOST/MAIL_PORT ou do MAIL_URL, sem usuario nem senha. */
    private function servidor(array $config): string
    {
        $url = $this->texto($config['url'] ?? null);
        $partes = $url === null ? [] : (parse_url($url) ?: []);
        $host = $partes['host'] ?? $config['host'] ?? null;
        $porta = $partes['port'] ?? $config['port'] ?? null;

        return ($this->texto($host) ?? '(sem host)').($this->texto($porta) === null ? '' : ':'.$porta);
    }

    /**
     * Ultima linha do servidor na conversa SMTP ("[hora] < 250 ..."); as linhas do
     * cliente (">") ficam de fora porque podem levar a senha.
     */
    private function ultimaResposta(string $conversa): ?string
    {
        $respostas = [];
        foreach (preg_split('/\R/', $conversa) ?: [] as $linha) {
            if (preg_match('/^(?:\[[^\]]*\]\s*)?<\s?(.+)$/', trim($linha), $m) === 1) {
                $respostas[] = trim($m[1]);
            }
        }

        return $respostas === [] ? null : end($respostas);
    }

    /** A senha (e a forma base64 dela, que vai no AUTH) nunca sai na tela. */
    private function semSenha(string $texto, array $config): string
    {
        $senhas = array_filter([
            $this->texto($config['password'] ?? null),
            ($url = $this->texto($config['url'] ?? null)) === null ? null : $this->texto(rawurldecode((string) (parse_url($url, PHP_URL_PASS) ?? ''))),
        ]);
        foreach ($senhas as $senha) {
            $texto = str_replace([$senha, base64_encode($senha)], '***', $texto);
        }

        return $texto;
    }

    private function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }
}
