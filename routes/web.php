<?php

use App\Http\Controllers\Admin\JournalController;
use App\Http\Controllers\Admin\ParametreController;
use App\Http\Controllers\Admin\RapportController;
use App\Http\Controllers\Admin\UtilisateurController;
use App\Http\Controllers\AttenteController;
use App\Http\Controllers\DoubleAuthController;
use App\Http\Controllers\EtiquetteController;
use App\Http\Controllers\FavoriController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CalendrierController;
use App\Http\Controllers\CategorieController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EquipementController;
use App\Http\Controllers\GestionReservationController;
use App\Http\Controllers\MotDePasseController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PanneController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\ProlongationController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\ReservationController;
use App\Models\User;
use App\Services\DoubleAuthentification;
use App\Services\Portails;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/tableau-de-bord');

/* Visiteur : s'inscrire / se connecter (use cases du demandeur) */
Route::middleware('guest')->group(function () {
    // Demandeur : connexion + inscription libre
    Route::get('/connexion', [AuthController::class, 'showLogin'])->name('login')->defaults('portail', User::DEMANDEUR);
    Route::post('/connexion', [AuthController::class, 'login'])->defaults('portail', User::DEMANDEUR);
    Route::get('/inscription', [AuthController::class, 'showRegister']);
    Route::post('/inscription', [AuthController::class, 'register']);

    // Gestionnaire et administrateur : un portail secret chacun (/portail/<segment>), sans inscription (comptes créés par l'administration)
    Route::get(Portails::url(User::GESTIONNAIRE), [AuthController::class, 'showLogin'])->name('login.gestionnaire')->defaults('portail', User::GESTIONNAIRE);
    Route::post(Portails::url(User::GESTIONNAIRE), [AuthController::class, 'login'])->defaults('portail', User::GESTIONNAIRE);
    Route::get(Portails::url(User::ADMIN), [AuthController::class, 'showLogin'])->name('login.admin')->defaults('portail', User::ADMIN);
    Route::post(Portails::url(User::ADMIN), [AuthController::class, 'login'])->defaults('portail', User::ADMIN);

    // Administrateur : 2e étape de connexion (code reçu par e-mail), sur l'adresse secrète du portail
    Route::get(DoubleAuthentification::url(), [DoubleAuthController::class, 'formulaire']);
    Route::post(DoubleAuthentification::url(), [DoubleAuthController::class, 'verifier'])->middleware('throttle:10,1');
    Route::post(DoubleAuthentification::url().'/renvoyer', [DoubleAuthController::class, 'renvoyer'])->middleware('throttle:5,1');

    // Mot de passe oublié (tous les rôles) : lien envoyé par e-mail
    Route::get('/mot-de-passe-oublie', [MotDePasseController::class, 'formulaire']);
    Route::post('/mot-de-passe-oublie', [MotDePasseController::class, 'envoyer'])->middleware('throttle:5,1');
    Route::get('/reinitialiser-mot-de-passe/{token}', [MotDePasseController::class, 'reinitialiser']);
    Route::post('/reinitialiser-mot-de-passe', [MotDePasseController::class, 'enregistrer'])->middleware('throttle:10,1');
});

Route::middleware(['auth', 'actif', 'session_unique'])->group(function () {
    Route::post('/deconnexion', [AuthController::class, 'logout']);
    Route::get('/tableau-de-bord', [DashboardController::class, 'index'])->name('dashboard');

    // Profil + notifications : tous les rôles
    Route::get('/profil', [ProfilController::class, 'edit']);
    Route::put('/profil', [ProfilController::class, 'update']);
    Route::post('/profil/photo', [ProfilController::class, 'photo']);
    Route::delete('/profil/photo', [ProfilController::class, 'supprimerPhoto']);
    Route::put('/profil/mot-de-passe', [ProfilController::class, 'motDePasse']);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/live', [NotificationController::class, 'live']);
    Route::get('/scan/{code}', [ScanController::class, 'show']);
    Route::get('/push/cle', [PushController::class, 'cle']);
    Route::post('/push/abonner', [PushController::class, 'abonner']);
    Route::post('/push/desabonner', [PushController::class, 'desabonner']);
    Route::post('/push/test', [PushController::class, 'test']);
    Route::post('/notifications/tout-lire', [NotificationController::class, 'toutLire']);
    Route::post('/notifications/{notification}/lire', [NotificationController::class, 'lire']);

    /* Gestionnaire d'équipements (déclaré avant les routes partagées pour /equipements/creer) */
    Route::middleware('role:gestionnaire')->group(function () {
        Route::get('/equipements/creer', [EquipementController::class, 'create']);
        Route::post('/equipements', [EquipementController::class, 'store']);
        Route::get('/equipements/{equipement}/modifier', [EquipementController::class, 'edit']);
        Route::put('/equipements/{equipement}', [EquipementController::class, 'update']);
        Route::delete('/equipements/{equipement}', [EquipementController::class, 'destroy']);

        Route::get('/categories', [CategorieController::class, 'index']);
        Route::post('/categories', [CategorieController::class, 'store']);
        Route::put('/categories/{categorie}', [CategorieController::class, 'update']);
        Route::delete('/categories/{categorie}', [CategorieController::class, 'destroy']);

        Route::get('/pannes', [PanneController::class, 'index']);
        Route::post('/equipements/{equipement}/pannes', [PanneController::class, 'store']);
        Route::post('/pannes/{panne}/resoudre', [PanneController::class, 'resoudre']);

        Route::get('/demandes', [GestionReservationController::class, 'index']);
        Route::get('/demandes/{reservation}/alternatives', [GestionReservationController::class, 'alternatives']);
        Route::post('/demandes/{reservation}/accepter', [GestionReservationController::class, 'accepter']);
        Route::post('/demandes/{reservation}/refuser', [GestionReservationController::class, 'refuser']);
        Route::post('/demandes/{reservation}/alternative', [GestionReservationController::class, 'alternative']);
        Route::post('/demandes/{reservation}/rendu', [GestionReservationController::class, 'rendu']);
        Route::post('/demandes/{reservation}/relancer', [GestionReservationController::class, 'relancer']);
        Route::post('/demandes/{reservation}/remise', [GestionReservationController::class, 'remise']);
        Route::post('/demandes/{reservation}/amende-payee', [GestionReservationController::class, 'amendePayee']);
        Route::get('/etiquettes', [EtiquetteController::class, 'index']);
        Route::get('/equipements/{equipement}/etiquette', [EtiquetteController::class, 'show'])->whereNumber('equipement');
        Route::post('/prolongations/{prolongation}/accepter', [ProlongationController::class, 'accepter']);
        Route::post('/prolongations/{prolongation}/refuser', [ProlongationController::class, 'refuser']);
    });

    /* Demandeur + Gestionnaire : consulter les équipements et le calendrier */
    Route::middleware('role:demandeur,gestionnaire')->group(function () {
        Route::get('/equipements', [EquipementController::class, 'index']);
        Route::get('/equipements/{equipement}', [EquipementController::class, 'show'])->whereNumber('equipement');
        Route::get('/equipements/{equipement}/disponibilite', [EquipementController::class, 'disponibilite'])->whereNumber('equipement');
        Route::get('/calendrier', [CalendrierController::class, 'index']);
        Route::get('/calendrier/evenements', [CalendrierController::class, 'evenements']);
    });

    /* Demandeur */
    Route::middleware('role:demandeur')->group(function () {
        Route::get('/mes-reservations', [ReservationController::class, 'mes']);
        Route::get('/reservations/nouvelle', [ReservationController::class, 'create']);
        Route::post('/reservations', [ReservationController::class, 'store']);
        Route::get('/reservations/{reservation}/modifier', [ReservationController::class, 'edit']);
        Route::put('/reservations/{reservation}', [ReservationController::class, 'update']);
        Route::post('/reservations/{reservation}/annuler', [ReservationController::class, 'annuler']);
        Route::post('/reservations/{reservation}/alternative', [ReservationController::class, 'alternative']);
        Route::post('/reservations/{reservation}/prolongation', [ProlongationController::class, 'store']);
        Route::post('/prolongations/{prolongation}/annuler', [ProlongationController::class, 'annuler']);
        Route::post('/liste-attente', [AttenteController::class, 'store']);
        Route::post('/favoris/{equipement}', [FavoriController::class, 'basculer'])->whereNumber('equipement');
        Route::delete('/liste-attente/{attente}', [AttenteController::class, 'destroy']);
    });

    /* Admin (séparé du gestionnaire : aucune généralisation) */
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('/utilisateurs', [UtilisateurController::class, 'index']);
        Route::post('/utilisateurs', [UtilisateurController::class, 'store']);
        Route::put('/utilisateurs/{user}', [UtilisateurController::class, 'update']);
        Route::delete('/utilisateurs/{user}', [UtilisateurController::class, 'destroy']);
        Route::post('/utilisateurs/{user}/debloquer', [UtilisateurController::class, 'debloquer']);
        Route::post('/utilisateurs/{user}/mot-de-passe', [UtilisateurController::class, 'reinitialiserMotDePasse']);
        Route::get('/journal', [JournalController::class, 'index']);
        Route::get('/rapports', [RapportController::class, 'index']);
        Route::get('/rapports/export', [RapportController::class, 'export']);
        Route::get('/rapports/pdf', [RapportController::class, 'pdf']);
        Route::get('/parametres', [ParametreController::class, 'edit']);
        Route::put('/parametres', [ParametreController::class, 'update']);
    });
});
