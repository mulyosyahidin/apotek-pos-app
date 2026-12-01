<?php

namespace App\Http\Controllers;

use App\Models\CustomerType;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index()
    {
        return Inertia::render('Dashboard/Index', [
            'success' => session('success'),
            // The types the cashier can pick; the default one is preselected.
            'customerTypes' => CustomerType::active()->ordered()->get(['id', 'name', 'is_default']),
        ]);
    }
}
