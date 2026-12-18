<?php

declare(strict_types=1);

namespace App\Mail;

use App\Services\Mail\VueEmailRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Symfony\Component\Mime\Email;

/**
 * Notificacao do ciclo PAE enviada ao coordenador, com a emissao basica do
 * protocolo e o que precisa ser corrigido. Recebe primitivos (nao models) —
 * mesmo padrao do UserOnboardingMail.
 */
class PaeNotificacaoMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * Emissao basica do protocolo (EmissaoProtocolo::basica): dados do protocolo e
     * informacoes basicas, ja com rotulo. Fica fora da promocao do construtor de
     * proposito: com valor padrao, o e-mail que ja estava na fila antes deste campo
     * abre sem ele, em vez de derrubar o worker com propriedade nao inicializada.
     *
     * @var array{numero?: string, protocolo?: list<array{rotulo: string, valor: string}>, informacoes?: list<array{rotulo: string, valor: string}>}
     */
    public array $emissao = [];

    /**
     * @param  list<array{codigo: string, pasta: string, texto: string, artigos: ?string, observacao: ?string}>  $pendencias
     * @param  array<string, mixed>  $emissao
     */
    public function __construct(
        public string $protocoloNumero,
        public string $barragemNome,
        public int $ciclo,
        public string $numSei,
        public string $dtNotificacao,
        public string $prazoFinal,
        public array $pendencias = [],
        array $emissao = [],
    ) {
        $this->emissao = $emissao;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "PAE {$this->protocoloNumero} - Notificacao {$this->ciclo}",
            using: [
                function (Email $message): void {
                    $logoPath = public_path('imgs/logo_dc.png');
                    if (is_file($logoPath)) {
                        $message->embedFromPath($logoPath, 'logo-cedec', 'image/png');
                    }
                },
            ],
        );
    }

    public function content(): Content
    {
        return new Content(htmlString: app(VueEmailRenderer::class)->render('PaeNotificacao', [
            'protocoloNumero' => $this->protocoloNumero,
            'barragemNome' => $this->barragemNome,
            'ciclo' => $this->ciclo,
            'numSei' => $this->numSei,
            'dtNotificacao' => $this->dtNotificacao,
            'prazoFinal' => $this->prazoFinal,
            'pendencias' => $this->pendencias,
            'emissao' => [
                'protocolo' => $this->emissao['protocolo'] ?? [],
                'informacoes' => $this->emissao['informacoes'] ?? [],
            ],
        ]));
    }
}
