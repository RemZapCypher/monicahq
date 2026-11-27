<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Vaults;

use App\Http\Controllers\Controller;
use App\Models\Vault;
use App\ViewModels\Vaults\ContactGraphViewModel;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactGraphController extends Controller
{
    public function index(Request $request, Vault $vault): View
    {
        abort_unless($vault->shows_people, 404);

        return view('app.vaults.graph.index', [
            'viewModel' => new ContactGraphViewModel(user: $request->user(), vault: $vault),
        ]);
    }
}
