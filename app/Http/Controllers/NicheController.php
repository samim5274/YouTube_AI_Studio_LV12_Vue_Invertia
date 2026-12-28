<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Niche;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class NicheController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Niches/Index', ['niches' => Niche::query()->orderBy('name')->get(['id', 'name', 'description', 'keywords', 'is_active'])]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        Niche::query()->create($this->validated($request, $context));

        return back()->with('success', 'Niche added.');
    }

    public function update(Request $request, Niche $niche, TenantContext $context): RedirectResponse
    {
        $niche->update($this->validated($request, $context, $niche));

        return back()->with('success', 'Niche saved.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, TenantContext $context, ?Niche $niche = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('niches')->where('tenant_id', $context->id())->ignore($niche?->id)],
            'description' => ['nullable', 'string', 'max:500'], 'keywords' => ['nullable', 'array', 'max:20'], 'keywords.*' => ['string', 'max:50'], 'is_active' => ['required', 'boolean'],
        ]);
    }
}
