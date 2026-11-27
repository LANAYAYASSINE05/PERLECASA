<?php

use App\Enums\ModePaiement;
use App\Enums\Role;
use App\Enums\TypeDecaissement;
use App\Enums\TypeEncaissement;
use App\Filament\Pages\JournalTresorerie;
use App\Models\Decaissement;
use App\Models\Encaissement;
use App\Models\Fournisseur;
use App\Services\JournalTresorerie as JournalService;
use Livewire\Livewire;

it('ouvre le journal pour admin et comptable, refuse les autres', function (Role $role, int $statut) {
    $this->actingAs(utilisateur($role))->get('/journal-tresorerie')->assertStatus($statut);
})->with([
    'administrateur' => [Role::Administrateur, 200],
    'comptable' => [Role::Comptable, 200],
    'caissier' => [Role::Caissier, 403],
    'associé' => [Role::Associe, 403],
]);

it('fusionne encaissements et décaissements avec un solde cohérent', function () {
    $this->actingAs(utilisateur(Role::Administrateur));
    $banque = compte();

    Encaissement::create([
        'type' => TypeEncaissement::VenteAppartement,
        'vente_id' => vente(500000)->id,
        'compte_id' => $banque->id,
        'date_operation' => now(),
        'mode' => ModePaiement::Virement,
        'montant' => 200000,
    ]);

    Decaissement::create([
        'type' => TypeDecaissement::Fournisseur,
        'fournisseur_id' => Fournisseur::create(['raison_sociale' => 'Sotravaux'])->id,
        'date_operation' => now(),
        'compte_id' => $banque->id,
        'mode' => ModePaiement::Virement,
        'montant' => 50000,
    ]);

    $journal = JournalService::mouvements([
        'du' => now()->startOfMonth()->toDateString(),
        'au' => now()->toDateString(),
    ]);

    expect($journal['lignes'])->toHaveCount(2)
        ->and($journal['totaux']['encaisse'])->toBe(200000.0)
        ->and($journal['totaux']['decaisse'])->toBe(50000.0)
        ->and($journal['totaux']['solde'])->toBe(150000.0);
});

it('filtre le journal sur les entrées seules', function () {
    $this->actingAs(utilisateur(Role::Comptable));
    $banque = compte();

    Encaissement::create([
        'type' => TypeEncaissement::VirementRecu,
        'emetteur' => 'Notaire',
        'compte_id' => $banque->id,
        'date_operation' => now(),
        'mode' => ModePaiement::Virement,
        'montant' => 1000,
    ]);

    Decaissement::create([
        'type' => TypeDecaissement::Fournisseur,
        'fournisseur_id' => Fournisseur::create(['raison_sociale' => 'Fournisseur filtre'])->id,
        'date_operation' => now(),
        'compte_id' => $banque->id,
        'mode' => ModePaiement::Cheque,
        'montant' => 300,
    ]);

    $journal = JournalService::mouvements(['sens' => 'entree']);

    expect($journal['lignes'])->toHaveCount(1)
        ->and($journal['lignes'][0]['sens'])->toBe('entree')
        ->and($journal['totaux']['decaisse'])->toBe(0.0);
});

it('exporte le journal en Excel', function () {
    $this->actingAs(utilisateur(Role::Administrateur));
    $banque = compte();

    Encaissement::create([
        'type' => TypeEncaissement::VirementRecu,
        'emetteur' => 'Client',
        'compte_id' => $banque->id,
        'date_operation' => now(),
        'mode' => ModePaiement::Virement,
        'montant' => 2500,
    ]);

    Livewire::test(JournalTresorerie::class)
        ->callAction('exporter')
        ->assertFileDownloaded();
});
