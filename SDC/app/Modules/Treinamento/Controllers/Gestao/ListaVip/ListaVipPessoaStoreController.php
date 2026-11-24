<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Gestao\ListaVip;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Requests\Gestao\ListaVip\AdicionarPessoaListaVipRequest;
use App\Modules\Treinamento\Services\ListaVip\ListaVipComandos;
use DomainException;
use Illuminate\Http\RedirectResponse;

class ListaVipPessoaStoreController extends Controller
{
    public function __construct(private readonly ListaVipComandos $comandos) {}

    public function __invoke(AdicionarPessoaListaVipRequest $request, Treinamento $treinamento): RedirectResponse
    {
        try {
            $entrou = $this->comandos->adicionarConta(
                $treinamento,
                $request->tipo(),
                (int) $request->validated('id'),
                $request->user(),
            );
        } catch (DomainException $e) {
            return back()->withErrors(['pessoa' => $e->getMessage()]);
        }

        return $entrou
            ? back()->with('success', 'Pessoa adicionada à lista VIP.')
            : back()->with('info', 'Essa pessoa já estava na lista VIP.');
    }
}
