@php
    $journal = $this->journal();
    $totaux = $journal['totaux'];
    $nb = count($journal['lignes']);
    $sens = $this->sens;
    $periode = $this->periodeActive();
    $periodes = [
        'aujourd_hui' => 'Aujourd’hui',
        'semaine' => 'Semaine',
        'mois' => 'Ce mois',
        'tout' => 'Tout',
    ];
@endphp

<x-filament-panels::page>
    <div class="space-y-4 pc-apparition">
        {{-- Raccourcis : une seule rangée alignée à gauche --}}
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Période">
                <span class="me-1 text-[10px] font-semibold uppercase tracking-[0.16em] text-slate-500">Période</span>
                @foreach ($periodes as $cle => $libelle)
                    @php $actif = $periode === $cle; @endphp
                    <button
                        type="button"
                        wire:click="appliquerPeriode('{{ $cle }}')"
                        class="rounded-sm px-3 py-1.5 text-xs font-semibold uppercase tracking-wide transition"
                        style="{{ $actif
                            ? 'background:#0c2a4d;color:#fff;box-shadow:0 0 0 1px #0c2a4d'
                            : 'background:#fff;color:#0c2a4d;box-shadow:0 0 0 1px #d3dce8' }}"
                    >{{ $libelle }}</button>
                @endforeach
                @if ($periode === 'custom')
                    <span class="rounded-sm px-2 py-1 text-xs font-semibold" style="background:#f8efd9;color:#0c2a4d;box-shadow:0 0 0 1px #c4953a">
                        Plage personnalisée
                    </span>
                @endif
            </div>

            <span class="hidden h-6 w-px bg-[var(--pc-bord)] sm:block" aria-hidden="true"></span>

            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Sens">
                <span class="me-1 text-[10px] font-semibold uppercase tracking-[0.16em] text-slate-500">Sens</span>
                @foreach (['' => 'Tous', 'entree' => 'Entrées', 'sortie' => 'Sorties'] as $valeur => $libelle)
                    @php
                        $actif = (blank($valeur) && blank($sens)) || (string) $sens === (string) $valeur;
                        $style = match (true) {
                            $actif && $valeur === 'entree' => 'background:#047857;color:#fff;box-shadow:0 0 0 1px #047857',
                            $actif && $valeur === 'sortie' => 'background:#be123c;color:#fff;box-shadow:0 0 0 1px #be123c',
                            $actif => 'background:#0c2a4d;color:#fff;box-shadow:0 0 0 1px #0c2a4d',
                            default => 'background:#fff;color:#334155;box-shadow:0 0 0 1px #d3dce8',
                        };
                    @endphp
                    <button
                        type="button"
                        wire:click="appliquerSens({{ blank($valeur) ? 'null' : "'{$valeur}'" }})"
                        class="inline-flex items-center gap-1.5 rounded-sm px-3 py-1.5 text-xs font-semibold transition"
                        style="{{ $style }}"
                    >
                        @if ($valeur === 'entree')
                            <span class="inline-block h-1.5 w-1.5 rounded-full" style="background:{{ $actif ? '#a7f3d0' : '#10b981' }}"></span>
                        @elseif ($valeur === 'sortie')
                            <span class="inline-block h-1.5 w-1.5 rounded-full" style="background:{{ $actif ? '#fecdd3' : '#f43f5e' }}"></span>
                        @endif
                        {{ $libelle }}
                    </button>
                @endforeach
            </div>
        </div>

        <form wire:submit.prevent class="fi-fo-component-ctn">
            {{ $this->form }}
        </form>

        {{-- Totaux cliquables = filtre rapide --}}
        <div class="grid gap-4 sm:grid-cols-3" wire:key="totaux-{{ $sens }}-{{ $nb }}">
            <button
                type="button"
                wire:click="appliquerSens('entree')"
                class="pc-carte overflow-hidden text-left transition hover:-translate-y-0.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600"
                style="box-shadow: 0 0 0 1px var(--pc-bord), 4px 4px 0 rgba(12, 42, 77, 0.05), inset 4px 0 0 #10b981"
                title="Afficher uniquement les entrées"
            >
                <div class="pc-entete-carte flex items-center justify-between px-4 py-2">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-emerald-700/80">Encaissé</p>
                    <span class="text-[10px] font-medium uppercase tracking-wide text-emerald-700/60">Filtrer</span>
                </div>
                <p class="px-4 py-3 text-xl font-semibold tabular-nums text-emerald-700">
                    {{ $this->libelleMontant($totaux['encaisse']) }}
                </p>
            </button>

            <button
                type="button"
                wire:click="appliquerSens('sortie')"
                class="pc-carte overflow-hidden text-left transition hover:-translate-y-0.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-600"
                style="box-shadow: 0 0 0 1px var(--pc-bord), 4px 4px 0 rgba(12, 42, 77, 0.05), inset 4px 0 0 #f43f5e"
                title="Afficher uniquement les sorties"
            >
                <div class="pc-entete-carte flex items-center justify-between px-4 py-2">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-rose-700/80">Décaissé</p>
                    <span class="text-[10px] font-medium uppercase tracking-wide text-rose-700/60">Filtrer</span>
                </div>
                <p class="px-4 py-3 text-xl font-semibold tabular-nums text-rose-700">
                    {{ $this->libelleMontant($totaux['decaisse']) }}
                </p>
            </button>

            <button
                type="button"
                wire:click="appliquerSens(null)"
                class="pc-carte overflow-hidden text-left transition hover:-translate-y-0.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--pc-or)]"
                @style([
                    'box-shadow: 0 0 0 1px var(--pc-bord), 4px 4px 0 rgba(12, 42, 77, 0.05), inset 4px 0 0 '.($totaux['solde'] >= 0 ? 'var(--pc-or)' : '#f43f5e'),
                ])
                title="Afficher tous les mouvements"
            >
                <div class="pc-entete-carte flex items-center justify-between px-4 py-2">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.14em]" style="color: var(--pc-marine-800)">Solde</p>
                    <span class="text-[10px] font-medium uppercase tracking-wide text-gray-500">Tout</span>
                </div>
                <p @class([
                    'px-4 py-3 text-xl font-semibold tabular-nums',
                    'text-emerald-700' => $totaux['solde'] >= 0,
                    'text-rose-700' => $totaux['solde'] < 0,
                ])>
                    {{ $this->libelleMontant($totaux['solde']) }}
                </p>
            </button>
        </div>

        {{-- Barre résultats --}}
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-gray-600">
                <span class="font-semibold tabular-nums" style="color: var(--pc-marine-800)">{{ $nb }}</span>
                mouvement{{ $nb > 1 ? 's' : '' }}
                <span wire:loading.delay class="ms-2 text-xs text-[var(--pc-or)]">Mise à jour…</span>
            </p>
            @if ($this->filtresActifs())
                <button
                    type="button"
                    wire:click="reinitialiserFiltres"
                    class="text-xs font-semibold uppercase tracking-wide text-[var(--pc-plan)] underline-offset-2 hover:underline"
                >
                    Réinitialiser les filtres
                </button>
            @endif
        </div>

        <div class="relative pc-carte overflow-hidden" wire:loading.class="opacity-60">
            <div
                wire:loading.delay
                class="pointer-events-none absolute inset-0 z-10 flex items-start justify-center bg-white/40 pt-16"
            >
                <span class="rounded-sm bg-[var(--pc-marine-800)] px-3 py-1.5 text-xs font-semibold text-white shadow">
                    Chargement…
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="pc-tableau w-full table-auto text-start">
                    <thead class="sticky top-0 z-[1] bg-[var(--pc-papier)]">
                        <tr>
                            @foreach (['Date', 'Sens', 'N°', 'Nature', 'Tiers / objet', 'Compte', 'Mode', 'Montant'] as $entete)
                                <th class="px-3 py-3 text-left text-sm">{{ $entete }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody wire:key="journal-{{ md5(json_encode($filtres)) }}-{{ $nb }}">
                        @forelse ($journal['lignes'] as $ligne)
                            <tr
                                class="group"
                                style="{{ $ligne['sens'] === 'entree'
                                    ? 'background: color-mix(in srgb, #10b981 6%, transparent)'
                                    : 'background: color-mix(in srgb, #f43f5e 6%, transparent)' }}"
                            >
                                <td class="px-3 py-3 text-sm tabular-nums" style="color: var(--pc-marine-800); {{ $ligne['sens'] === 'entree' ? 'box-shadow: inset 3px 0 0 #10b981' : 'box-shadow: inset 3px 0 0 #f43f5e' }}">
                                    <a href="{{ $ligne['url'] }}" class="block focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--pc-or)]">
                                        {{ $ligne['date']?->format('d/m/Y') ?? '—' }}
                                    </a>
                                </td>
                                <td class="px-3 py-3 text-sm align-middle">
                                    <a href="{{ $ligne['url'] }}" class="inline-flex">
                                        <span
                                            class="inline-flex items-center justify-center gap-1.5 rounded-sm px-2.5 py-1 text-xs font-semibold leading-none"
                                            style="{{ $ligne['sens'] === 'entree'
                                                ? 'background:#ecfdf5;color:#065f46;box-shadow:inset 0 0 0 1px #a7f3d0'
                                                : 'background:#fff1f2;color:#9f1239;box-shadow:inset 0 0 0 1px #fecdd3' }}"
                                        >
                                            <span
                                                class="inline-block h-1.5 w-1.5 shrink-0 rounded-full"
                                                style="background:{{ $ligne['sens'] === 'entree' ? '#10b981' : '#f43f5e' }}"
                                            ></span>
                                            {{ $ligne['sens_label'] }}
                                        </span>
                                    </a>
                                </td>
                                <td class="px-3 py-3 text-sm font-semibold" style="color: var(--pc-marine-800)">
                                    <a href="{{ $ligne['url'] }}" class="group-hover:text-[var(--pc-or)]">{{ $ligne['numero'] }}</a>
                                </td>
                                <td class="px-3 py-3 text-sm text-gray-700">
                                    <a href="{{ $ligne['url'] }}" class="block">{{ $ligne['nature'] ?? '—' }}</a>
                                </td>
                                <td class="max-w-xs truncate px-3 py-3 text-sm text-gray-800" title="{{ $ligne['tiers'] }}">
                                    <a href="{{ $ligne['url'] }}" class="block truncate">{{ $ligne['tiers'] ?: '—' }}</a>
                                </td>
                                <td class="px-3 py-3 text-sm text-gray-700">
                                    <a href="{{ $ligne['url'] }}" class="block">{{ $ligne['compte'] ?? '—' }}</a>
                                </td>
                                <td class="px-3 py-3 text-sm align-middle">
                                    <a href="{{ $ligne['url'] }}" class="inline-flex">
                                        <span
                                            class="inline-flex items-center justify-center rounded-sm px-2.5 py-1 text-xs font-medium leading-none"
                                            style="background:#f5f8fb;color:#1f4f86;box-shadow:inset 0 0 0 1px #d3dce8"
                                        >
                                            {{ $ligne['mode'] instanceof \App\Enums\ModePaiement ? $ligne['mode']->getLabel() : ($ligne['mode'] ?? '—') }}
                                        </span>
                                    </a>
                                </td>
                                <td class="px-3 py-3 text-sm font-semibold text-end tabular-nums align-middle">
                                    <a
                                        href="{{ $ligne['url'] }}"
                                        class="block"
                                        style="color:{{ $ligne['sens'] === 'entree' ? '#047857' : '#be123c' }}"
                                    >
                                        {{ $ligne['sens'] === 'entree' ? '+' : '−' }}
                                        {{ $this->libelleMontant($ligne['montant']) }}
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-3 py-12 text-center">
                                    <p class="text-sm font-medium" style="color: var(--pc-marine-800)">Aucun mouvement pour ces filtres</p>
                                    <p class="mt-1 text-sm text-gray-500">Élargis la période ou réinitialise les filtres.</p>
                                    <div class="mt-4 flex flex-wrap items-center justify-center gap-3">
                                        <button
                                            type="button"
                                            wire:click="reinitialiserFiltres"
                                            class="rounded-sm bg-[var(--pc-marine-800)] px-3 py-2 text-xs font-semibold uppercase tracking-wide text-white"
                                        >
                                            Réinitialiser
                                        </button>
                                        <a
                                            href="{{ \App\Filament\Resources\EncaissementResource::getUrl('index') }}"
                                            class="rounded-sm px-3 py-2 text-xs font-semibold uppercase tracking-wide text-emerald-800 ring-1 ring-emerald-700/30"
                                        >
                                            Saisir un encaissement
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
