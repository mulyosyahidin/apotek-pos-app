<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MenuTourController extends Controller
{
    /**
     * Remember that the cashier skipped or finished the menu tour, so it no
     * longer starts by itself. Replaying it keeps the first date.
     */
    public function store(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->menu_tour_seen_at === null) {
            $user->forceFill(['menu_tour_seen_at' => now()])->save();
        }

        return response()->noContent();
    }
}
