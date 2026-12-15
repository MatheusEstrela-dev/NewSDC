<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Notificacao do PAE</title>
</head>
<body style="margin:0;padding:0;background:#0B1F3A;font-family:Arial,Helvetica,sans-serif;color:#0B1F3A;">
    <table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#0B1F3A;padding:40px 0;">
        <tr><td align="center">
            <table width="560" cellpadding="0" cellspacing="0" border="0" style="background:#FFFFFF;border-radius:8px;overflow:hidden;">
                <tr><td align="center" style="background:#0B1F3A;padding:24px;">
                    <img src="cid:logo-cedec" alt="CEDEC" width="64" style="display:block;border:0;">
                </td></tr>
                <tr><td style="padding:32px;">
                    <h1 style="margin:0 0 16px;font-size:20px;color:#0B1F3A;">Notificação {{ $ciclo }} do protocolo PAE</h1>
                    <p style="margin:0 0 16px;font-size:15px;line-height:1.5;">Prezado(a) Coordenador(a) do PAE,</p>
                    <p style="margin:0 0 16px;font-size:15px;line-height:1.5;">
                        A análise do protocolo <strong>{{ $protocoloNumero }}</strong>@if ($barragemNome !== ''), da barragem <strong>{{ $barragemNome }}</strong>@endif, encontrou pontos a corrigir. A notificação foi emitida em {{ $dtNotificacao }}, no processo SEI {{ $numSei }}.
                    </p>
                    <p style="margin:0 0 16px;font-size:15px;line-height:1.5;">Prazo para resposta: <strong>{{ $prazoFinal }}</strong>.</p>
                    @if ($pendencias !== [])
                        <p style="margin:0 0 8px;font-size:16px;font-weight:bold;line-height:1.5;">O que precisa ser corrigido</p>
                        @foreach ($pendencias as $item)
                            <p style="margin:0 0 12px;font-size:14px;line-height:1.5;">
                                <strong>{{ $item['pasta'] }}, item {{ $item['codigo'] }}:</strong> {{ $item['texto'] }}<br>
                                {{ $item['observacao'] }}@if ($item['artigos']) ({{ $item['artigos'] }} da Resolução GMG nº 83/2024)@endif
                            </p>
                        @endforeach
                    @endif
                    <p style="margin:0 0 16px;font-size:15px;line-height:1.5;">Responda pelo processo SEI indicado acima.</p>
                    <p style="margin:0;font-size:12px;color:#64748B;line-height:1.5;">Mensagem enviada pelo SDC - Defesa Civil de Minas Gerais.</p>
                </td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
