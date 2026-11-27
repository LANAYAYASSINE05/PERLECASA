<?php

use App\Enums\ModePaiement;
use App\Enums\Role;
use App\Enums\TypeEncaissement;
use App\Filament\Pages\Reporting;
use App\Filament\Resources\VenteResource\Pages\ManageVentes;
use App\Models\Encaissement;
use App\Services\ExportListeExcel;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

it('ouvre le reporting pour admin et comptable, refuse les autres', function (Role $role, int $statut) {
    $this->actingAs(utilisateur($role))->get('/reporting')->assertStatus($statut);
})->with([
    'administrateur' => [Role::Administrateur, 200],
    'comptable' => [Role::Comptable, 200],
    'caissier' => [Role::Caissier, 403],
    'associé' => [Role::Associe, 403],
]);

it('exporte un classeur XLSX depuis le service liste', function () {
    $reponse = ExportListeExcel::telecharger('essai', ['Nom', 'Montant'], [['Alpha', 12.5], ['Beta', 3]]);

    expect($reponse->headers->get('content-type'))
        ->toContain('spreadsheetml')
        ->and($reponse->headers->get('content-disposition'))
        ->toContain('.xlsx');

    ob_start();
    $reponse->sendContent();
    $binaire = ob_get_clean();

    $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($tmp, $binaire);
    $feuille = IOFactory::load($tmp)->getActiveSheet();
    @unlink($tmp);

    expect($feuille->getCell('A1')->getValue())->toBe('Nom')
        ->and($feuille->getCell('B2')->getValue())->toBe(12.5);
});

it('exporte la liste des ventes filtrée en Excel', function () {
    $vente = vente(850000);
    Encaissement::create([
        'type' => TypeEncaissement::VenteAppartement,
        'vente_id' => $vente->id,
        'compte_id' => compte()->id,
        'date_operation' => now(),
        'mode' => ModePaiement::Virement,
        'montant' => 100000,
    ]);

    Livewire::actingAs(utilisateur(Role::Administrateur))
        ->test(ManageVentes::class)
        ->callTableAction('exporter')
        ->assertFileDownloaded();
});

it('exporte l’onglet ventes du reporting', function () {
    vente(500000);

    Livewire::actingAs(utilisateur(Role::Comptable))
        ->test(Reporting::class)
        ->set('filtres.periode', 'tout')
        ->callAction('exporter')
        ->assertFileDownloaded();
});
