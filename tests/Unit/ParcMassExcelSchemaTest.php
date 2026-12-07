<?php

namespace Tests\Unit;

use App\Services\ParcMassExcelSchema;
use PHPUnit\Framework\TestCase;

class ParcMassExcelSchemaTest extends TestCase
{
    public function test_serial_header_aliases_match_export_label(): void
    {
        $aliases = ParcMassExcelSchema::headerAliases();
        $this->assertSame('numero_serie', $aliases[ParcMassExcelSchema::normalize('serial number')]);
        $this->assertSame('numero_serie', $aliases[ParcMassExcelSchema::normalize('Numéro de série')]);
        $this->assertSame('nom', $aliases[ParcMassExcelSchema::normalize("NOM DE L'EQUIPEMENT")]);
        $this->assertSame('nom', $aliases[ParcMassExcelSchema::normalize('Nom de l’équipement')]);
        $this->assertSame('utilisateur_nom', $aliases[ParcMassExcelSchema::normalize('NOM')]);
        $this->assertSame('utilisateur_complet', $aliases[ParcMassExcelSchema::normalize('Nom et prénom')]);
        $this->assertSame('date_livraison', $aliases[ParcMassExcelSchema::normalize("DATE D'ACHAT")]);
        $this->assertSame('date_livraison', $aliases[ParcMassExcelSchema::normalize('Date livraison')]);
        $this->assertSame('email', $aliases[ParcMassExcelSchema::normalize('Adresse mail')]);
    }

    public function test_schema_contains_all_expected_labels(): void
    {
        $labels = array_column(ParcMassExcelSchema::definitions(), 'label');

        $this->assertSame([
            'ID',
            'Type',
            'Numéro de série',
            'Marque',
            'Modèle',
            'Catégorie',
            'Sous-catégorie',
            'Nom de l’équipement',
            'Nom et prénom',
            'N° codification',
            'État',
            'Statut',
            'Prix (FCFA)',
            'Date livraison',
            'Garantie',
            'Réf. facture',
            'Réf. installation',
            'Fournisseur',
            'Agence',
            'Localisation',
            'Lieu stockage',
            'Adresse MAC',
            'Adresse IP',
            'Département',
            'Poste staff',
            'Date mise en service',
            'Date amortissement',
            'Contrat maintenance',
            'Adresse mail',
        ], $labels);
    }

    public function test_normalize_strips_accents(): void
    {
        $this->assertSame(
            'etat bon moyen mauvais',
            ParcMassExcelSchema::normalize('État (Bon / Moyen / Mauvais)')
        );
    }
}
