<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * Colonnes communes export / import en masse Parc.
 */
class ParcMassExcelSchema
{
    /**
     * @return list<array{label: string, key: string, width: int, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            ['label' => 'ID', 'key' => 'id', 'width' => 8, 'kind' => 'text'],
            ['label' => 'Type', 'key' => 'type', 'width' => 16, 'kind' => 'text'],
            ['label' => 'Numéro de série', 'key' => 'numero_serie', 'width' => 18, 'kind' => 'text'],
            ['label' => 'Marque', 'key' => 'marque', 'width' => 16, 'kind' => 'text'],
            ['label' => 'Modèle', 'key' => 'modele', 'width' => 20, 'kind' => 'text'],
            ['label' => 'Catégorie', 'key' => 'categorie', 'width' => 18, 'kind' => 'text'],
            ['label' => 'Sous-catégorie', 'key' => 'sous_categorie', 'width' => 18, 'kind' => 'text'],
            ['label' => 'Nom de l’équipement', 'key' => 'nom', 'width' => 26, 'kind' => 'text'],
            ['label' => 'Nom et prénom', 'key' => 'utilisateur_complet', 'width' => 26, 'kind' => 'text'],
            ['label' => 'N° codification', 'key' => 'numero_codification', 'width' => 16, 'kind' => 'text'],
            ['label' => 'État', 'key' => 'etat', 'width' => 12, 'kind' => 'text'],
            ['label' => 'Statut', 'key' => 'statut', 'width' => 14, 'kind' => 'text'],
            ['label' => 'Prix (FCFA)', 'key' => 'prix', 'width' => 14, 'kind' => 'number'],
            ['label' => 'Date livraison', 'key' => 'date_livraison', 'width' => 16, 'kind' => 'date'],
            ['label' => 'Garantie', 'key' => 'garantie', 'width' => 14, 'kind' => 'text'],
            ['label' => 'Réf. facture', 'key' => 'reference_facture', 'width' => 16, 'kind' => 'text'],
            ['label' => 'Réf. installation', 'key' => 'reference_installation', 'width' => 18, 'kind' => 'text'],
            ['label' => 'Fournisseur', 'key' => 'fournisseur', 'width' => 18, 'kind' => 'text'],
            ['label' => 'Agence', 'key' => 'agence', 'width' => 20, 'kind' => 'text'],
            ['label' => 'Localisation', 'key' => 'localisation', 'width' => 20, 'kind' => 'text'],
            ['label' => 'Lieu stockage', 'key' => 'lieu_stockage', 'width' => 16, 'kind' => 'text'],
            ['label' => 'Adresse MAC', 'key' => 'adresse_mac', 'width' => 16, 'kind' => 'text'],
            ['label' => 'Adresse IP', 'key' => 'adresse_ip', 'width' => 16, 'kind' => 'text'],
            ['label' => 'Département', 'key' => 'departement', 'width' => 18, 'kind' => 'text'],
            ['label' => 'Poste staff', 'key' => 'poste', 'width' => 18, 'kind' => 'text'],
            ['label' => 'Date mise en service', 'key' => 'date_mise_service', 'width' => 20, 'kind' => 'date'],
            ['label' => 'Date amortissement', 'key' => 'date_amortissement', 'width' => 18, 'kind' => 'date'],
            ['label' => 'Contrat maintenance', 'key' => 'contrat_maintenance', 'width' => 18, 'kind' => 'text'],
            ['label' => 'Adresse mail', 'key' => 'email', 'width' => 28, 'kind' => 'text'],
        ];
    }

    /**
     * @return array<string, array{label: string, key: string, width: int, kind: string}>
     */
    public static function columns(): array
    {
        $columns = [];
        foreach (self::definitions() as $index => $def) {
            $columns[Coordinate::stringFromColumnIndex($index + 1)] = $def;
        }

        return $columns;
    }

    public static function lastColumn(): string
    {
        $keys = array_keys(self::columns());

        return (string) end($keys);
    }

    public static function normalize(string $value): string
    {
        $value = trim(mb_strtolower($value));
        $value = strtr($value, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', '’' => "'", '`' => "'", '°' => ' ',
        ]);
        $value = preg_replace("/[^a-z0-9]+/", ' ', $value) ?? $value;

        return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    }

    /**
     * @return array<string, string> normalized header => key
     */
    public static function headerAliases(): array
    {
        $aliases = [];
        foreach (self::columns() as $col) {
            if ($col['label'] !== '') {
                $aliases[self::normalize($col['label'])] = $col['key'];
            }
        }
        foreach (self::columns() as $col) {
            $keyNorm = self::normalize($col['key']);
            if ($keyNorm !== '' && ! isset($aliases[$keyNorm])) {
                $aliases[$keyNorm] = $col['key'];
            }
        }

        return array_merge($aliases, [
            'nom utilisateur' => 'utilisateur_nom',
            'prenom' => 'utilisateur_prenom',
            'prenom utilisateur' => 'utilisateur_prenom',
            'nom et prenom' => 'utilisateur_complet',
            'nom prenom' => 'utilisateur_complet',
            'utilisateur' => 'utilisateur_complet',
            'departeme' => 'departement',
            'dept' => 'departement',
            'poste affecte' => 'poste',
            'poste staff' => 'poste',
            'dotation' => 'dotation',
            'dotation ordinateur' => 'dotation',
            'nom equipement' => 'nom',
            'nom de lequipement' => 'nom',
            'n serie' => 'numero_serie',
            'no serie' => 'numero_serie',
            'numero de serie' => 'numero_serie',
            'serial' => 'numero_serie',
            'serial number' => 'numero_serie',
            'marque modele' => 'marque',
            'model pc' => 'modele',
            'date mise en service' => 'date_mise_service',
            'date achat' => 'date_livraison',
            'date d achat' => 'date_livraison',
            'prix achat' => 'prix',
            'prix d achat' => 'prix',
            'prix fcfa' => 'prix',
            'date amortissement' => 'date_amortissement',
            'date prevue d amortissement' => 'date_amortissement',
            'etat bon moyen mauvais' => 'etat',
            'n codification' => 'numero_codification',
            'codification' => 'numero_codification',
            'ref facture' => 'reference_facture',
            'ref installation' => 'reference_installation',
            'sous categorie' => 'sous_categorie',
            'email' => 'email',
            'mail' => 'email',
            'e mail' => 'email',
            'adresse email' => 'email',
            'nom' => 'utilisateur_nom',
        ]);
    }
}
