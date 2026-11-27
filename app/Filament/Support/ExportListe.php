<?php

namespace App\Filament\Support;

use App\Models\User;
use App\Services\ExportListeExcel;
use Closure;
use Filament\Tables\Actions\Action;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Bouton d'en-tête « Exporter » : télécharge le résultat filtré de la table en XLSX.
 *
 * @param  Closure(Model): array<string, mixed>  $ligne
 */
class ExportListe
{
    public static function action(string $ecran, string $fichier, Closure $ligne): Action
    {
        $autorise = fn (): bool => ($u = auth()->user()) instanceof User && $u->accede($ecran);

        return Action::make('exporter')
            ->label('Exporter')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->visible($autorise)
            ->action(function ($livewire) use ($fichier, $ligne) {
                /** @var Builder $query */
                $query = $livewire->getFilteredTableQuery();
                $entetes = [];
                $lignes = [];

                foreach ($query->cursor() as $record) {
                    $map = $ligne($record);
                    if ($entetes === []) {
                        $entetes = array_keys($map);
                    }
                    $lignes[] = array_values($map);
                }

                return ExportListeExcel::telecharger($fichier, $entetes, $lignes);
            });
    }
}
