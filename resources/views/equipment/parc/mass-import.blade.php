{{-- resources/views/equipment/parc/mass-import.blade.php --}}
@extends('layouts.app')

@section('title', 'Import en masse Parc')
@section('header', 'Import en masse — Parc informatique')

@section('content')
<div class="container mx-auto px-4 py-8 max-w-4xl">
    <div class="flex justify-end mb-6">
        <a href="{{ route('parc.index') }}" class="text-gray-600 hover:text-gray-900 inline-flex items-center">
            ← Retour au parc
        </a>
    </div>

    @if(session('mass_import_stats'))
        @php
            $stats = session('mass_import_stats');
            $perfect = (bool) session('mass_import_perfect');
        @endphp
        <div class="{{ $perfect ? 'bg-green-50 border-green-300' : 'bg-amber-50 border-amber-200' }} border rounded-xl p-6 mb-6">
            @if($perfect)
                <p class="text-2xl font-bold text-green-800 mb-1">Import réussi à 100 %</p>
                <p class="text-sm text-green-700 mb-4">Tous les équipements avec un numéro de série ont été importés.</p>
            @else
                <p class="font-semibold text-amber-900 mb-3">Résultat de l'import</p>
            @endif
            <ul class="text-sm {{ $perfect ? 'text-green-800' : 'text-amber-900' }} space-y-1">
                <li>Créés : <strong>{{ $stats['created'] }}</strong></li>
                <li>Mis à jour : <strong>{{ $stats['updated'] }}</strong></li>
                <li>Ignorés : <strong>{{ $stats['ignored'] }}</strong></li>
            </ul>
            @if(($stats['ignored'] ?? 0) > 0)
                <a href="{{ route('parc.mass-import.ignored') }}"
                   class="mt-4 inline-flex items-center px-4 py-2 bg-[#C8102E] hover:bg-[#a00d24] text-white text-sm font-semibold rounded-lg">
                    Télécharger le fichier des équipements ignorés
                </a>
            @endif
        </div>
    @endif

    <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6 text-sm text-red-900">
        <p class="font-semibold">Attention : import destructif</p>
        <p class="mt-1">Lancer l’import <strong>supprime d’abord tout le parc</strong> (équipements et affectations), puis recrée les lignes du fichier Excel.</p>
    </div>

    <div class="bg-white rounded-xl shadow-md overflow-hidden mb-6">
        <div class="bg-[#C8102E] px-6 py-4">
            <h2 class="text-lg font-semibold text-white">Importer le fichier Excel Parc</h2>
        </div>
        <div class="p-6">
            <form action="{{ route('parc.mass-import') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div>
                    <label for="excel_file" class="block text-sm font-medium text-gray-700 mb-1">Fichier Excel (.xlsx)</label>
                    <input type="file" name="excel_file" id="excel_file" accept=".xlsx,.xls" required
                           class="block w-full text-sm text-gray-700 border border-gray-300 rounded-lg p-2">
                    @error('excel_file')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="bg-[#C8102E] hover:bg-[#a00d24] text-white font-semibold py-2 px-5 rounded-lg">
                        Lancer l'import
                    </button>
                    <a href="{{ route('parc.export', ['filtre_rapide' => 'informatique']) }}"
                       class="bg-amber-600 hover:bg-amber-700 text-white font-semibold py-2 px-5 rounded-lg">
                        Télécharger le modèle (export)
                    </a>
                </div>
            </form>
        </div>
    </div>

    <div class="bg-blue-50 border border-blue-100 rounded-xl p-6 text-sm text-gray-800 space-y-2">
        <p class="font-semibold text-blue-900">Même format que « Export en masse »</p>
        <ul class="list-disc pl-5 space-y-1">
            <li>Feuille <strong>Parc</strong> : mêmes colonnes que l’export (ID, Type, N° série, Marque, Modèle, Catégorie, Sous-catégorie, Nom de l’équipement, Nom et prénom, N° codification, État, Statut, Prix, dates, Garantie, références, Fournisseur, Agence, Localisation, Lieu stockage, MAC, IP, Département, Poste staff, Contrat maintenance, Adresse mail).</li>
            <li>Les lignes sans numéro de série sont <strong>ignorées</strong> (rapport Excel généré avec le motif).</li>
            <li class="text-red-800 font-medium">Avant l’insertion, le parc est <strong>vidé entièrement</strong> : toutes les affectations et tous les équipements en statut parc sont <strong>supprimés</strong>, puis le fichier est importé à neuf.</li>
            <li>Les équipements en stock, maintenance, hors service ou perdu ne sont pas supprimés.</li>
            <li>Une cellule vide laisse le champ vide en base (nom, prénom, agence, etc.).</li>
        </ul>
        <p class="text-gray-600">Cette fonction est distincte de « Importation d'Équipements » (stock / multi-onglets).</p>
    </div>
</div>
@endsection

@push('scripts')
@if(session('mass_import_perfect'))
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof Swal === 'undefined') {
            return;
        }
        Swal.fire({
            icon: 'success',
            title: 'Import réussi à 100 %',
            text: {!! json_encode((string) session('mass_import_message')) !!},
            confirmButtonText: 'OK',
            confirmButtonColor: '#16a34a'
        });
    });
</script>
@endif
@endpush
