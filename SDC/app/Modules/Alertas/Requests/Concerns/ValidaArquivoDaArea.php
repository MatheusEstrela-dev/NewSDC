<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Requests\Concerns;

/**
 * Regra do KML/KMZ da area, comum a previa e ao salvamento: o arquivo que a
 * previa aceitou nao pode ser recusado ao salvar, e vice-versa.
 */
trait ValidaArquivoDaArea
{
    /** @return array<string, list<string>> */
    protected function regrasDoArquivo(): array
    {
        return [
            // Mesmo teto do upload de camadas: e o mesmo tipo de arquivo, e o
            // limite descomprimido do KmlExtrator vale para os dois.
            'arquivo' => [
                'required', 'file',
                'max:'.(int) config('geoespacial.upload_max_kb'),
                'extensions:kml,kmz',
            ],
        ];
    }

    /** @return array<string, string> */
    protected function mensagensDoArquivo(): array
    {
        return [
            'arquivo.required' => 'Selecione o arquivo da area.',
            'arquivo.extensions' => 'O arquivo precisa ser .kml ou .kmz.',
            'arquivo.max' => 'Arquivo acima do limite de envio.',
        ];
    }
}
