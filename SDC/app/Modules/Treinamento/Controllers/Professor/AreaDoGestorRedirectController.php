<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Professor;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** A Area do Gestor virou a tela de Capacitacoes: links antigos seguem valendo e levam a pasta junto. */
class AreaDoGestorRedirectController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $pasta = $request->query('categoria');

        return redirect()->route('treinamentos.index', is_string($pasta) && $pasta !== '' ? ['pasta' => $pasta] : []);
    }
}
