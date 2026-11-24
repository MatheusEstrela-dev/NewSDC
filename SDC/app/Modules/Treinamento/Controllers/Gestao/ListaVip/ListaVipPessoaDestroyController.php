<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Gestao\ListaVip;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\ListaVip\ListaVipComandos;
use Illuminate\Http\RedirectResponse;

class ListaVipPessoaDestroyController extends Controller
{
    public function __construct(private readonly ListaVipComandos $comandos) {}

    public function __invoke(Treinamento $treinamento, int $entrada): RedirectResponse
    {
        $this->comandos->remover($treinamento, $entrada);

        return back()->with('success', 'Pessoa removida da lista VIP.');
    }
}
