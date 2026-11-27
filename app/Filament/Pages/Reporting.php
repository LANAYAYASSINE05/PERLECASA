<?php

namespace App\Filament\Pages;

use App\Enums\ModePaiement;
use App\Enums\StatutAppartement;
use App\Models\Decaissement;
use App\Models\Encaissement;
use App\Models\Programme;
use App\Models\Vente;
use App\Services\ExportListeExcel;
use App\Support\Montant;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Reporting extends Page implements Forms\Contracts\HasForms
{
    use Forms\Concerns\InteractsWithForms;

    protected static string $view = 'filament.pages.reporting';

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationGroup = 'Pilotage';

    protected static ?string $navigationLabel = 'Reporting';

    protected static ?string $title = 'Reporting';

    protected static ?string $slug = 'reporting';

    protected static ?int $navigationSort = 1;

    public string $onglet = 'ventes';

    public ?array $filtres = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->accede('rapports');
    }

    public function mount(): void
    {
        $this->form->fill([
            'periode' => 'mois',
            'du' => null,
            'au' => null,
            'programme_id' => null,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('periode')->label('Période')->options([
                    'mois' => 'Ce mois',
                    'annee' => 'Cette année',
                    'tout' => 'Tout',
                    'custom' => 'Plage personnalisée',
                ])->live()->required(),
                Forms\Components\DatePicker::make('du')->label('Du')->live()
                    ->visible(fn (Forms\Get $get) => $get('periode') === 'custom'),
                Forms\Components\DatePicker::make('au')->label('Au')->live()
                    ->visible(fn (Forms\Get $get) => $get('periode') === 'custom'),
                Forms\Components\Select::make('programme_id')->label('Programme')
                    ->options(fn () => Programme::query()->orderBy('nom')->pluck('nom', 'id'))
                    ->placeholder('Tous les programmes')
                    ->searchable()
                    ->live(),
            ])
            ->columns(4)
            ->statePath('filtres');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exporter')->label('Exporter Excel')
                ->icon('heroicon-o-arrow-down-tray')->color('success')
                ->action(fn () => $this->exporter()),
        ];
    }

    public function changerOnglet(string $onglet): void
    {
        if (in_array($onglet, ['ventes', 'encaissements', 'flux', 'programmes'], true)) {
            $this->onglet = $onglet;
        }
    }

    /** @return array{entetes: list<string>, lignes: list<list<mixed>>, resume: ?string} */
    public function donnees(): array
    {
        return match ($this->onglet) {
            'encaissements' => $this->donneesEncaissements(),
            'flux' => $this->donneesFlux(),
            'programmes' => $this->donneesProgrammes(),
            default => $this->donneesVentes(),
        };
    }

    public function exporter()
    {
        $data = $this->donnees();

        if ($data['lignes'] === []) {
            Notification::make()->warning()->title('Aucune ligne à exporter')->send();

            return null;
        }

        return ExportListeExcel::telecharger('reporting-'.$this->onglet, $data['entetes'], $data['lignes']);
    }

    /** @return array{entetes: list<string>, lignes: list<list<mixed>>, resume: ?string} */
    private function donneesVentes(): array
    {
        $ventes = $this->queryVentes()
            ->with(['appartement.programme', 'client'])
            ->withSum('encaissements', 'montant')
            ->orderByDesc('date_vente')
            ->get();

        $lignes = $ventes->map(function (Vente $v) {
            $encaisse = (float) ($v->encaissements_sum_montant ?? 0);
            $reste = round((float) $v->prix_vente - $encaisse, 2);

            return [
                $v->date_vente?->format('d/m/Y'),
                $v->numero,
                $v->appartement?->programme?->nom,
                $v->appartement?->reference,
                $v->client?->nomComplet(),
                (float) $v->prix_vente,
                $encaisse,
                $reste,
            ];
        })->all();

        $total = $ventes->sum(fn (Vente $v) => (float) $v->prix_vente);

        return [
            'entetes' => ['Date', 'N°', 'Programme', 'Lot', 'Client', 'Prix TTC', 'Encaissé', 'Reste dû'],
            'lignes' => $lignes,
            'resume' => $ventes->count().' vente(s) — total '.Montant::mad($total),
        ];
    }

    /** @return array{entetes: list<string>, lignes: list<list<mixed>>, resume: ?string} */
    private function donneesEncaissements(): array
    {
        $mois = $this->moisGlissants(12);
        $depuis = $mois->first()->copy()->startOfMonth();
        $modes = ModePaiement::cases();

        $query = Encaissement::query()
            ->where('date_operation', '>=', $depuis)
            ->when($this->programmeId(), fn ($q, $id) => $q->whereHas(
                'vente.appartement',
                fn ($a) => $a->where('programme_id', $id)
            ));

        $exprMois = self::expressionMois('date_operation');

        $parMois = $query
            ->selectRaw("{$exprMois} as mois")
            ->selectRaw('count(*) as nb')
            ->selectRaw('sum(montant) as total')
            ->tap(function ($q) use ($modes) {
                foreach ($modes as $mode) {
                    $q->selectRaw(
                        'sum(case when mode = ? then montant else 0 end) as m_'.$mode->value,
                        [$mode->value]
                    );
                }
            })
            ->groupBy('mois')
            ->get()
            ->keyBy('mois');

        $lignes = $mois->map(function (Carbon $m) use ($parMois, $modes) {
            $cle = $m->format('Y-m');
            $row = $parMois->get($cle);
            $vals = [
                ucfirst($m->translatedFormat('F Y')),
                (int) ($row->nb ?? 0),
            ];
            foreach ($modes as $mode) {
                $vals[] = round((float) ($row->{'m_'.$mode->value} ?? 0), 2);
            }
            $vals[] = round((float) ($row->total ?? 0), 2);

            return $vals;
        })->reverse()->values()->all();

        $entetes = ['Mois', 'Reçus', ...array_map(fn (ModePaiement $m) => $m->getLabel(), $modes), 'Total'];

        return [
            'entetes' => $entetes,
            'lignes' => $lignes,
            'resume' => '12 derniers mois'.($this->programmeId() ? ' (programme filtré)' : ''),
        ];
    }

    /** @return array{entetes: list<string>, lignes: list<list<mixed>>, resume: ?string} */
    private function donneesFlux(): array
    {
        $mois = $this->moisGlissants(12);
        $depuis = $mois->first()->copy()->startOfMonth();

        $exprMois = self::expressionMois('date_operation');

        $agreger = fn (string $modele) => $modele::query()
            ->where('date_operation', '>=', $depuis)
            ->when(
                $this->programmeId() && $modele === Encaissement::class,
                fn ($q) => $q->whereHas('vente.appartement', fn ($a) => $a->where('programme_id', $this->programmeId()))
            )
            ->groupBy('mois')
            ->pluck(DB::raw('sum(montant)'), DB::raw("{$exprMois} as mois"));

        $entrees = $agreger(Encaissement::class);
        $sorties = $agreger(Decaissement::class);

        $lignes = $mois->map(function (Carbon $m) use ($entrees, $sorties) {
            $cle = $m->format('Y-m');
            $in = round((float) ($entrees[$cle] ?? 0), 2);
            $out = round((float) ($sorties[$cle] ?? 0), 2);

            return [
                ucfirst($m->translatedFormat('F Y')),
                $in,
                $out,
                round($in - $out, 2),
            ];
        })->reverse()->values()->all();

        return [
            'entetes' => ['Mois', 'Encaissements', 'Décaissements', 'Solde'],
            'lignes' => $lignes,
            'resume' => 'Flux des 12 derniers mois',
        ];
    }

    /** @return array{entetes: list<string>, lignes: list<list<mixed>>, resume: ?string} */
    private function donneesProgrammes(): array
    {
        $ventes = fn (string $somme) => DB::table('ventes')
            ->join('appartements', 'appartements.id', '=', 'ventes.appartement_id')
            ->whereColumn('appartements.programme_id', 'programmes.id')
            ->selectRaw("coalesce(sum({$somme}), 0)");

        $programmes = Programme::query()
            ->when($this->programmeId(), fn ($q, $id) => $q->whereKey($id))
            ->withCount('appartements')
            ->withCount(['appartements as vendus_count' => fn ($q) => $q->where('statut', StatutAppartement::Vendu)])
            ->addSelect([
                'vendu' => $ventes('ventes.prix_vente'),
                'encaisse' => $ventes('(select coalesce(sum(montant), 0) from encaissements where encaissements.vente_id = ventes.id)'),
            ])
            ->orderBy('nom')
            ->get();

        $lignes = $programmes->map(fn (Programme $p) => [
            $p->nom,
            $p->ville,
            (int) $p->appartements_count,
            (int) $p->vendus_count,
            (int) $p->appartements_count - (int) $p->vendus_count,
            round((float) $p->vendu, 2),
            round((float) $p->encaisse, 2),
            round((float) $p->vendu - (float) $p->encaisse, 2),
        ])->all();

        return [
            'entetes' => ['Programme', 'Ville', 'Lots', 'Vendus', 'Disponibles', 'CA vendu', 'Encaissé', 'Reste à encaisser'],
            'lignes' => $lignes,
            'resume' => $programmes->count().' programme(s)',
        ];
    }

    private function queryVentes()
    {
        $query = Vente::query()
            ->when($this->programmeId(), fn ($q, $id) => $q->whereHas(
                'appartement',
                fn ($a) => $a->where('programme_id', $id)
            ));

        [$debut, $fin] = $this->bornesPeriode();

        return $query
            ->when($debut, fn ($q) => $q->whereDate('date_vente', '>=', $debut))
            ->when($fin, fn ($q) => $q->whereDate('date_vente', '<=', $fin));
    }

    /** @return array{0: ?Carbon, 1: ?Carbon} */
    private function bornesPeriode(): array
    {
        return match ($this->filtres['periode'] ?? 'mois') {
            'annee' => [now()->startOfYear(), now()->endOfYear()],
            'tout' => [null, null],
            'custom' => [
                filled($this->filtres['du'] ?? null) ? Carbon::parse($this->filtres['du'])->startOfDay() : null,
                filled($this->filtres['au'] ?? null) ? Carbon::parse($this->filtres['au'])->endOfDay() : null,
            ],
            default => [now()->startOfMonth(), now()->endOfMonth()],
        };
    }

    private function programmeId(): ?int
    {
        $id = $this->filtres['programme_id'] ?? null;

        return $id !== null && $id !== '' ? (int) $id : null;
    }

    /** @return Collection<int, Carbon> */
    private function moisGlissants(int $nombre): Collection
    {
        return collect(range($nombre - 1, 0))
            ->map(fn (int $i) => now()->startOfMonth()->subMonths($i));
    }

    private static function expressionMois(string $colonne): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', {$colonne})"
            : "date_format({$colonne}, '%Y-%m')";
    }
}
