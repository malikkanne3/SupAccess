<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JournalActivite;
use App\Services\Journal;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Journal d'activité (admin) : qui a fait quoi, quand, depuis quelle adresse IP. */
class JournalController extends Controller
{
    public function index(Request $request)
    {
        $entrees = JournalActivite::with('acteur')
            ->when($request->filled('action') && array_key_exists($request->action, Journal::ACTIONS), fn ($q) => $q->where('action', $request->action))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('description', 'like', '%'.$request->q.'%')
                ->orWhereHas('acteur', fn ($u) => $u->where('name', 'like', '%'.$request->q.'%'))))
            ->when($request->filled('du'), fn ($q) => $q->where('created_at', '>=', $request->du.' 00:00:00'))
            ->when($request->filled('au'), fn ($q) => $q->where('created_at', '<=', $request->au.' 23:59:59'))
            ->latest('id')
            ->paginate(25)->withQueryString()
            ->through(fn ($j) => [
                'id' => $j->id,
                'action' => $j->action,
                'libelle' => Journal::ACTIONS[$j->action] ?? $j->action,
                'description' => $j->description,
                'acteur' => $j->acteur?->name ?? 'Système',
                'role' => $j->acteur?->role,
                'ip' => $j->ip,
                'date' => $j->created_at->format('Y-m-d H:i:s'),
            ]);

        return Inertia::render('Admin/Journal', [
            'entrees' => $entrees,
            'actions' => collect(Journal::ACTIONS)->map(fn ($l, $k) => ['id' => $k, 'libelle' => $l])->values(),
            'filtres' => $request->only('q', 'action', 'du', 'au'),
        ]);
    }
}
