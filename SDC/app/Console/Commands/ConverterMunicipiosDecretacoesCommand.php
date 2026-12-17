<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Decretacoes\Services\MunicipiosDoProcessoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Troca, em Decretacoes, o id de municipio do sistema antigo (`cedec_municipio`) pelo
 * de `municipios`: vinculos, blocos e valores de dano, inclusive os da lixeira.
 *
 * Comando, e nao migration: precisa rodar DEPOIS da carga do dump, que nao acontece no
 * deploy. Rodar de novo nao muda nada. Enquanto nao roda, cada processo e convertido
 * quando alguem salva a edicao ou os danos dele.
 */
class ConverterMunicipiosDecretacoesCommand extends Command
{
    protected $signature = 'migracao:converter-municipios-decretacoes
        {--dry-run : So mostra o que faria, sem alterar o banco}';

    protected $description = 'Troca o id de municipio do sistema antigo pelo de municipios nos processos de decretacao e nos danos.';

    public function handle(MunicipiosDoProcessoService $municipios): int
    {
        if (DB::table('municipios')->doesntExist() || DB::table('cedec_municipio')->doesntExist()) {
            $this->error('Carregue antes municipios e cedec_municipio (legado:importar-cedec-municipio).');

            return self::FAILURE;
        }

        $antigos = $municipios->antigos();

        if ($antigos === []) {
            $this->info('Nenhum id do sistema antigo. Nada a fazer.');

            return self::SUCCESS;
        }

        $this->line(sprintf(
            '%d municipio(s) com id antigo, em %d processo(s).',
            count($antigos),
            count(array_unique(array_column($antigos, 'processo_id'))),
        ));
        $this->avisarSemProva($municipios->semProva());

        if ($this->option('dry-run')) {
            $this->info('Dry-run: nada foi alterado. Rode sem --dry-run para aplicar.');

            return self::SUCCESS;
        }

        $feito = $municipios->converter();

        $this->info(sprintf(
            'Convertidos: %d vinculo(s), %d bloco(s) e %d valor(es) de dano.',
            $feito['vinculos'],
            $feito['blocos'],
            $feito['valores'],
        ));
        $this->line('Com o Power BI materializado, recarregue: powerbi:materializar decretacoes --desde=2000-01-01');

        return self::SUCCESS;
    }

    /** @param list<array{processo_id: int, antigo: int, atual: int}> $casos */
    private function avisarSemProva(array $casos): void
    {
        if ($casos === []) {
            return;
        }

        $processos = array_values(array_unique(array_column($casos, 'processo_id')));

        $this->warn(sprintf(
            '%d ficam como estao: o id existe nos dois cadastros e nao ha protocolo com IBGE que decida. Processos: %s%s',
            count($casos),
            implode(', ', array_slice($processos, 0, 20)),
            count($processos) > 20 ? '...' : '',
        ));
    }
}
