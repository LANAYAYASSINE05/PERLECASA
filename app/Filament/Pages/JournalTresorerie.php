<?php

namespace App\Filament\Pages;

use App\Enums\ModePaiement;
use App\Filament\Resources\DecaissementResource;
use App\Filament\Resources\EncaissementResource;
use App\Models\Compte;
use App\Services\ExportListeExcel;
use App\Services\JournalTresorerie as JournalService;
use App\Support\Montant;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class JournalTresorerie extends Page implements Forms\Contracts\HasForms
{
    use Forms\Concerns\InteractsWithForms;

    protected static string $view = 'filament.pages.journal-tresorerie';

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationGroup = 'Trésorerie';

    protected static ?string $navigationLabel = 'Journal de trésorerie';

    protected static ?string $title = 'Journal de trésorerie';

    protected static ?string $slug = 'journal-tresorerie';

    protected static ?int $navigationSort = 2;

    public ?array $filtres = [];

    public ?string $sens = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->accede('encaissements') && $user->accede('decaissements'));
    }

    public function mount(): void
    {
        $this->sens = null;
        $this->form->fill([
            'du' => now()->startOfMonth()->toDateString(),
            'au' => now()->toDateString(),
            'compte_id' => null,
            'mode' => null,
            'recherche' => null,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\DatePicker::make('du')->label('Du')->live(),
                Forms\Components\DatePicker::make('au')->label('Au')->live(),
                Forms\Components\Select::make('compte_id')->label('Compte')
                    ->options(fn () => Compte::query()->orderBy('nom')->pluck('nom', 'id'))
                    ->placeholder('Tous les comptes')->searchable()->live(),
                Forms\Components\Select::make('mode')->label('Mode')
                    ->options(ModePaiement::class)->placeholder('Tous les modes')->live(),
                Forms\Components\TextInput::make('recherche')->label('Recherche')
                    ->placeholder('N°, tiers, libellé…')
                    ->prefixIcon('heroicon-m-magnifying-glass')
                    ->live(debounce: 350)
                    ->columnSpan(2),
            ])
            ->columns(6)
            ->statePath('filtres');
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('nouvel_encaissement')->label('Nouvel encaissement')
                    ->icon('heroicon-o-arrow-down-tray')->color('success')
                    ->url(EncaissementResource::getUrl('index')),
                Action::make('nouveau_decaissement')->label('Nouveau décaissement')
                    ->icon('heroicon-o-arrow-up-tray')->color('danger')
                    ->url(DecaissementResource::getUrl('index')),
            ])->label('Saisir')->icon('heroicon-m-plus')->button()->color('gray'),
            Action::make('exporter')->label('Exporter Excel')
                ->icon('heroicon-o-arrow-down-tray')->color('success')
                ->action(fn () => $this->exporter()),
        ];
    }

    public function appliquerPeriode(string $cle): void
    {
        [$du, $au] = match ($cle) {
            'aujourd_hui' => [now()->toDateString(), now()->toDateString()],
            'semaine' => [now()->startOfWeek()->toDateString(), now()->toDateString()],
            'mois' => [now()->startOfMonth()->toDateString(), now()->toDateString()],
            'tout' => [null, null],
            default => [now()->startOfMonth()->toDateString(), now()->toDateString()],
        };

        $this->filtres['du'] = $du;
        $this->filtres['au'] = $au;
    }

    public function appliquerSens(?string $sens): void
    {
        $this->sens = in_array($sens, ['entree', 'sortie'], true) ? $sens : null;
    }

    public function reinitialiserFiltres(): void
    {
        $this->sens = null;
        $this->form->fill([
            'du' => now()->startOfMonth()->toDateString(),
            'au' => now()->toDateString(),
            'compte_id' => null,
            'mode' => null,
            'recherche' => null,
        ]);
    }

    public function periodeActive(): string
    {
        $du = $this->filtres['du'] ?? null;
        $au = $this->filtres['au'] ?? null;
        $aujourdHui = now()->toDateString();

        if (blank($du) && blank($au)) {
            return 'tout';
        }

        if ($du === $aujourdHui && $au === $aujourdHui) {
            return 'aujourd_hui';
        }

        if ($du === now()->startOfWeek()->toDateString() && $au === $aujourdHui) {
            return 'semaine';
        }

        if ($du === now()->startOfMonth()->toDateString() && $au === $aujourdHui) {
            return 'mois';
        }

        return 'custom';
    }

    public function filtresActifs(): bool
    {
        return filled($this->sens)
            || filled($this->filtres['compte_id'] ?? null)
            || filled($this->filtres['mode'] ?? null)
            || filled($this->filtres['recherche'] ?? null)
            || $this->periodeActive() !== 'mois';
    }

    /** @return array{lignes: list<array<string, mixed>>, totaux: array{encaisse: float, decaisse: float, solde: float}} */
    public function journal(): array
    {
        return JournalService::mouvements([
            ...($this->filtres ?? []),
            'sens' => $this->sens,
        ]);
    }

    public function exporter()
    {
        $journal = $this->journal();

        if ($journal['lignes'] === []) {
            Notification::make()->warning()->title('Aucune ligne à exporter')->send();

            return null;
        }

        $entetes = ['Date', 'Sens', 'N°', 'Nature', 'Tiers', 'Compte', 'Mode', 'Montant'];
        $lignes = collect($journal['lignes'])->map(fn (array $l) => [
            $l['date']?->format('d/m/Y'),
            $l['sens_label'],
            $l['numero'],
            $l['nature'],
            $l['tiers'],
            $l['compte'],
            $l['mode'] instanceof ModePaiement ? $l['mode']->getLabel() : $l['mode'],
            $l['montant_signe'],
        ])->all();

        return ExportListeExcel::telecharger('journal-tresorerie', $entetes, $lignes);
    }

    public function libelleMontant(float $montant): string
    {
        return Montant::mad($montant);
    }
}
