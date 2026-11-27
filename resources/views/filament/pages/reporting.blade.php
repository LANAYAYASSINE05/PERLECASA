@php
    $data = $this->donnees();
    $onglets = [
        'ventes' => 'État des ventes',
        'encaissements' => 'Encaissements',
        'flux' => 'Flux trésorerie',
        'programmes' => 'Avancement programmes',
    ];
@endphp

<x-filament-panels::page>
    <form wire:submit.prevent class="fi-fo-component-ctn">
        {{ $this->form }}
    </form>

    <x-filament::tabs>
        @foreach ($onglets as $cle => $libelle)
            <x-filament::tabs.item
                :active="$onglet === $cle"
                wire:click="changerOnglet('{{ $cle }}')"
            >
                {{ $libelle }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    @if ($data['resume'])
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $data['resume'] }}</p>
    @endif

    <div class="fi-ta-ctn divide-y divide-gray-200 overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:divide-white/10 dark:bg-gray-900 dark:ring-white/10">
        <div class="overflow-x-auto">
            <table class="fi-ta-table w-full table-auto divide-y divide-gray-200 text-start dark:divide-white/5">
                <thead class="bg-gray-50 dark:bg-white/5">
                    <tr>
                        @foreach ($data['entetes'] as $entete)
                            <th class="fi-ta-header-cell px-3 py-3.5 text-sm font-semibold text-gray-950 dark:text-white">
                                {{ $entete }}
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 whitespace-nowrap dark:divide-white/5">
                    @forelse ($data['lignes'] as $ligne)
                        <tr class="fi-ta-row">
                            @foreach ($ligne as $cellule)
                                <td class="fi-ta-cell px-3 py-3 text-sm text-gray-950 dark:text-white">
                                    @if (is_float($cellule))
                                        {{ \App\Support\Montant::mad($cellule) }}
                                    @elseif ($cellule === null || $cellule === '')
                                        —
                                    @else
                                        {{ $cellule }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($data['entetes']) }}" class="px-3 py-8 text-center text-sm text-gray-500">
                                Aucune donnée pour ces filtres.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
