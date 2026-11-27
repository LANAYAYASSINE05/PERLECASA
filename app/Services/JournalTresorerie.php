<?php

namespace App\Services;

use App\Filament\Resources\DecaissementResource;
use App\Filament\Resources\EncaissementResource;
use App\Models\Decaissement;
use App\Models\Encaissement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Fusion chronologique des encaissements et décaissements pour le journal de trésorerie. */
class JournalTresorerie
{
    /**
     * @param  array{du?: ?string, au?: ?string, sens?: ?string, compte_id?: int|string|null, mode?: ?string, recherche?: ?string}  $filtres
     * @return array{lignes: list<array<string, mixed>>, totaux: array{encaisse: float, decaisse: float, solde: float}}
     */
    public static function mouvements(array $filtres = []): array
    {
        $sens = $filtres['sens'] ?? null;

        $entrees = ($sens === 'sortie' ? collect() : self::encaissements($filtres))
            ->map(fn (Encaissement $e) => self::ligneEntree($e));

        $sorties = ($sens === 'entree' ? collect() : self::decaissements($filtres))
            ->map(fn (Decaissement $d) => self::ligneSortie($d));

        $lignes = $entrees->concat($sorties)
            ->sortByDesc(fn (array $l) => sprintf('%s-%010d', $l['date_tri'], $l['id']))
            ->values()
            ->all();

        $encaisse = round(collect($lignes)->where('sens', 'entree')->sum('montant'), 2);
        $decaisse = round(collect($lignes)->where('sens', 'sortie')->sum('montant'), 2);

        return [
            'lignes' => $lignes,
            'totaux' => [
                'encaisse' => $encaisse,
                'decaisse' => $decaisse,
                'solde' => round($encaisse - $decaisse, 2),
            ],
        ];
    }

    /** @param  array<string, mixed>  $filtres */
    private static function encaissements(array $filtres): Collection
    {
        return self::appliquerFiltres(
            Encaissement::query()->with(['vente.appartement', 'vente.client', 'compte', 'associe']),
            $filtres,
            recherche: fn (Builder $q, string $s) => $q
                ->where('numero', 'like', "%{$s}%")
                ->orWhere('libelle', 'like', "%{$s}%")
                ->orWhere('emetteur', 'like', "%{$s}%")
                ->orWhere('reference', 'like', "%{$s}%")
                ->orWhereHas('associe', fn ($a) => $a->where('name', 'like', "%{$s}%"))
                ->orWhereHas('vente', fn ($v) => $v->where('numero', 'like', "%{$s}%")
                    ->orWhereHas('client', fn ($c) => $c->where('nom', 'like', "%{$s}%")->orWhere('prenom', 'like', "%{$s}%"))),
        )->get();
    }

    /** @param  array<string, mixed>  $filtres */
    private static function decaissements(array $filtres): Collection
    {
        return self::appliquerFiltres(
            Decaissement::query()->with(['chargeFixe', 'fournisseur', 'compte', 'associe']),
            $filtres,
            recherche: fn (Builder $q, string $s) => $q
                ->where('numero', 'like', "%{$s}%")
                ->orWhere('motif', 'like', "%{$s}%")
                ->orWhere('operateur', 'like', "%{$s}%")
                ->orWhere('beneficiaire', 'like', "%{$s}%")
                ->orWhere('reference_facture', 'like', "%{$s}%")
                ->orWhereHas('associe', fn ($a) => $a->where('name', 'like', "%{$s}%"))
                ->orWhereHas('fournisseur', fn ($f) => $f->where('raison_sociale', 'like', "%{$s}%"))
                ->orWhereHas('chargeFixe', fn ($c) => $c->where('libelle', 'like', "%{$s}%")),
        )->get();
    }

    /**
     * @param  array<string, mixed>  $filtres
     * @param  callable(Builder, string): Builder  $recherche
     */
    private static function appliquerFiltres(Builder $query, array $filtres, callable $recherche): Builder
    {
        return $query
            ->when(filled($filtres['du'] ?? null), fn ($q) => $q->whereDate('date_operation', '>=', $filtres['du']))
            ->when(filled($filtres['au'] ?? null), fn ($q) => $q->whereDate('date_operation', '<=', $filtres['au']))
            ->when(filled($filtres['compte_id'] ?? null), fn ($q) => $q->where('compte_id', $filtres['compte_id']))
            ->when(filled($filtres['mode'] ?? null), fn ($q) => $q->where('mode', $filtres['mode']))
            ->when(filled($filtres['recherche'] ?? null), fn ($q) => $q->where(
                fn (Builder $inner) => $recherche($inner, trim((string) $filtres['recherche']))
            ));
    }

    /** @return array<string, mixed> */
    private static function ligneEntree(Encaissement $e): array
    {
        $montant = (float) $e->montant;

        return [
            'id' => $e->id,
            'sens' => 'entree',
            'sens_label' => 'Entrée',
            'date' => $e->date_operation,
            'date_tri' => $e->date_operation?->format('Y-m-d') ?? '',
            'numero' => $e->numero,
            'nature' => $e->type?->getLabel(),
            'tiers' => $e->provenance(),
            'compte' => $e->compte?->nom,
            'mode' => $e->mode,
            'montant' => $montant,
            'montant_signe' => $montant,
            'url' => EncaissementResource::getUrl('index', [
                'tableAction' => 'edit',
                'tableActionRecord' => $e->getKey(),
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private static function ligneSortie(Decaissement $d): array
    {
        $montant = (float) $d->montant;

        return [
            'id' => $d->id,
            'sens' => 'sortie',
            'sens_label' => 'Sortie',
            'date' => $d->date_operation,
            'date_tri' => $d->date_operation?->format('Y-m-d') ?? '',
            'numero' => $d->numero,
            'nature' => $d->type?->getLabel(),
            'tiers' => $d->destinataire(),
            'compte' => $d->compte?->nom,
            'mode' => $d->mode,
            'montant' => $montant,
            'montant_signe' => -$montant,
            'url' => DecaissementResource::getUrl('index', [
                'tableAction' => 'edit',
                'tableActionRecord' => $d->getKey(),
            ]),
        ];
    }
}
