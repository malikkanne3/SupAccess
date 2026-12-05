<?php

namespace App\Http\Controllers;

use App\Models\Equipement;
use App\Models\Panne;
use App\Models\Reservation;
use App\Models\User;
use App\Services\RapportService;
use App\Services\RecommendationService;
use App\Services\ReservationService;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(ReservationService $service, RecommendationService $ia, RapportService $rapports)
    {
        $service->cloturerExpirees(); // filet de sécurité si le planificateur n'est pas lancé
        $user = auth()->user();

        $data = match ($user->role) {
            User::GESTIONNAIRE => $this->gestionnaire($ia),
            User::ADMIN => $this->admin($rapports, $service),
            default => $this->demandeur($user, $service, $ia),
        };

        return Inertia::render('Dashboard', ['role' => $user->role, 'data' => $data]);
    }

    private function demandeur(User $user, ReservationService $service, RecommendationService $ia): array
    {
        $mes = $user->reservations()->with('equipement')->get();
        $compte = fn (string $s) => $mes->where('statut', $s)->count();
        $maintenant = now();

        return [
            'actives' => $user->reservationsActives()->count(),
            'limite' => $service->limite(),
            'bloque' => $ia->estBloque($user->id),
            'favoris' => $user->favoris()->with('categorie')->orderBy('nom')->take(6)->get()->map->toPublic()->values(),
            'en_attente' => $compte(Reservation::EN_ATTENTE),
            'acceptees' => $compte(Reservation::ACCEPTEE),
            'total' => $mes->count(),
            'rendues' => $compte(Reservation::RENDUE),
            'a_rendre' => $mes->where('statut', Reservation::TERMINEE)->map->dto()->values(),
            'alternatives' => $mes->where('statut', Reservation::ALTERNATIVE)->count(),
            // Réservations acceptées dont la période est en cours : « à utiliser maintenant ».
            'en_cours' => $mes->where('statut', Reservation::ACCEPTEE)
                ->filter(fn ($r) => $r->date_debut->lte($maintenant) && $r->date_fin->gte($maintenant))
                ->sortBy('date_fin')->map->dto()->values(),
            'prochaines' => $mes->whereIn('statut', [Reservation::ACCEPTEE, Reservation::EN_ATTENTE, Reservation::ALTERNATIVE])
                ->filter(fn ($r) => $r->date_fin->gte($maintenant))
                ->sortBy('date_debut')->take(5)->map->dto()->values(),
            'photo_manquante' => ! $user->photo,
            'notifications' => $user->notifications()->take(4)->get()->map(fn ($n) => [
                'id' => $n->id, 'type' => $n->type, 'message' => $n->message, 'lien' => $n->lien,
                'lu' => (bool) $n->lu_at, 'date' => $n->created_at->format('Y-m-d H:i:s'),
            ])->values(),
            // Aperçu du catalogue : pas de stock, pas d'état, et aucun équipement masqué selon sa disponibilité.
            'catalogue' => Equipement::with('categorie')->orderBy('nom')->take(6)->get()->map->toPublic()->values(),
            'nb_catalogue' => Equipement::count(),
        ];
    }

    private function gestionnaire(RecommendationService $ia): array
    {
        $unites = ['total' => 0, 'panne' => 0, 'reserve' => 0, 'dispo' => 0];
        $etats = ['DISPO' => 0, 'RESERVE' => 0, 'PANNE' => 0];
        foreach (Equipement::withSum('pannesActives as panne_qty', 'quantite')->get() as $e) {
            $dispo = $e->quantiteDisponible();
            $panne = min($e->quantiteEnPanne(), $e->quantite_totale);
            $unites['total'] += $e->quantite_totale;
            $unites['panne'] += $panne;
            $unites['dispo'] += $dispo;
            $unites['reserve'] += max(0, $e->quantite_totale - $panne - $dispo);
            $etats[$e->etat($dispo)]++;
        }

        $attente = Reservation::with(['equipement.categorie', 'demandeur'])->where('statut', Reservation::EN_ATTENTE)->orderBy('created_at')->get();

        return [
            'unites' => $unites,
            'etats' => $etats,
            'nb_attente' => $attente->count(),
            'nb_cours' => Reservation::where('statut', Reservation::ACCEPTEE)->count(),
            'nb_retours' => Reservation::where('statut', Reservation::TERMINEE)->count(),
            'nb_pannes' => Panne::whereNull('resolue_at')->count(),
            'attente' => $attente->take(5)->map(fn ($r) => $r->dto() + [
                'demandeur' => $r->demandeur->name,
                'service' => $r->demandeur->service,
                'photo_url' => $r->demandeur->photo_url,
                'ia' => $ia->analyser($r)['type'],
            ])->values(),
            'retours' => Reservation::with(['equipement', 'demandeur'])->where('statut', Reservation::TERMINEE)->orderBy('date_fin')->take(5)->get()
                ->map(fn ($r) => $r->dto() + ['demandeur' => $r->demandeur->name, 'service' => $r->demandeur->service, 'photo_url' => $r->demandeur->photo_url, 'email' => $r->demandeur->email])->values(),
        ];
    }

    private function admin(RapportService $rapports, ReservationService $service): array
    {
        $r = $rapports->calculer(now()->subDays(29), now());

        return [
            'utilisateurs' => [
                'demandeur' => User::where('role', User::DEMANDEUR)->count(),
                'gestionnaire' => User::where('role', User::GESTIONNAIRE)->count(),
                'admin' => User::where('role', User::ADMIN)->count(),
                'inactifs' => User::where('actif', false)->count(),
            ],
            'nb_equipements' => Equipement::count(),
            'sans_photo' => User::where('role', User::DEMANDEUR)->whereNull('photo')->count(),
            'recents' => User::latest()->take(5)->get()->map(fn ($u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'service' => $u->service,
                'actif' => $u->actif, 'photo_url' => $u->photo_url, 'initiales' => $u->initiales,
            ])->values(),
            'retards' => Reservation::with(['equipement', 'demandeur'])->where('statut', Reservation::TERMINEE)->orderBy('date_fin')->take(5)->get()
                ->map(fn ($r) => $r->dto() + [
                    'demandeur' => $r->demandeur->name, 'email' => $r->demandeur->email, 'service' => $r->demandeur->service,
                    'photo_url' => $r->demandeur->photo_url, 'initiales' => $r->demandeur->initiales, 'actif' => $r->demandeur->actif,
                ])->values(),
            'resume' => $r['resume'],
            'top' => array_slice($r['equipements'], 0, 5),
            'limite' => $service->limite(),
            'duree_max' => $service->dureeMaxJours(),
        ];
    }
}
