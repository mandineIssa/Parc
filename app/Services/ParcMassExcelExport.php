<?php

namespace App\Services;

use App\Models\Equipment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ParcMassExcelExport
{
    public function build(Request $request): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Parc');

        $columns = ParcMassExcelSchema::columns();
        $lastCol = ParcMassExcelSchema::lastColumn();

        foreach ($columns as $col => $def) {
            $sheet->setCellValue("{$col}1", $def['label']);
            $sheet->getColumnDimension($col)->setWidth($def['width']);
        }

        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 10,
                'color' => ['argb' => 'FFFFFFFF'],
                'name' => 'Calibri',
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FFC00000'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FF000000'],
                ],
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$lastCol}1");

        $equipments = $this->buildQuery($request)
            ->orderBy('numero_serie')
            ->get();

        $row = 2;
        foreach ($equipments as $equipment) {
            $mapped = $this->mapRow($equipment);
            foreach ($columns as $col => $def) {
                $cell = $col.$row;
                $value = $mapped[$def['key']] ?? null;
                if (($def['kind'] ?? 'text') === 'date') {
                    $this->setDateCell($sheet, $cell, $value);
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                    continue;
                }
                if (($def['kind'] ?? 'text') === 'number' && ($value === null || $value === '')) {
                    continue;
                }
                $sheet->setCellValue($cell, $value);
            }

            $bg = ($row % 2 === 0) ? 'FFF2F2F2' : 'FFFFFFFF';
            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => $bg],
                ],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['argb' => 'FFD9D9D9'],
                    ],
                ],
            ]);
            $sheet->getStyle($this->columnLetterForKey('prix').$row)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getRowDimension($row)->setRowHeight(16);
            $row++;
        }

        if ($row > 2) {
            $sheet->getStyle('A2:'.$lastCol.($row - 1))->applyFromArray([
                'font' => ['size' => 10, 'name' => 'Calibri'],
            ]);
        }

        return $spreadsheet;
    }

    public function buildQuery(Request $request): Builder
    {
        $query = Equipment::where('statut', 'parc')
            ->with(['fournisseur', 'parc', 'agence', 'detail', 'categorie']);

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('numero_serie', 'LIKE', "%{$search}%")
                    ->orWhere('nom', 'LIKE', "%{$search}%")
                    ->orWhere('marque', 'LIKE', "%{$search}%")
                    ->orWhere('modele', 'LIKE', "%{$search}%")
                    ->orWhere('numero_codification', 'LIKE', "%{$search}%")
                    ->orWhereHas('parc', function ($parcQuery) use ($search) {
                        $parcQuery->where('utilisateur_nom', 'LIKE', "%{$search}%")
                            ->orWhere('utilisateur_prenom', 'LIKE', "%{$search}%")
                            ->orWhere('localisation', 'LIKE', "%{$search}%")
                            ->orWhere('departement', 'LIKE', "%{$search}%")
                            ->orWhere('email', 'LIKE', "%{$search}%");
                    })
                    ->orWhereHas('agence', function ($agenceQuery) use ($search) {
                        $agenceQuery->where('nom', 'LIKE', "%{$search}%");
                    });
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->filled('etat')) {
            $query->where('etat', $request->input('etat'));
        }

        if ($request->filled('filtre_rapide')) {
            match ($request->input('filtre_rapide')) {
                'a_remplacer' => $query->where('etat', 'mauvais'),
                'en_service' => $query->whereIn('etat', ['neuf', 'bon', 'moyen']),
                'non_affecte' => $query->whereDoesntHave('parc'),
                'reseau' => $query->where('type', 'Réseau'),
                'informatique' => $query->where('type', 'Informatique'),
                'electronique' => $query->where('type', 'Électronique'),
                default => null,
            };
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapRow(Equipment $equipment): array
    {
        $parc = $equipment->parc;
        $detail = $equipment->detail;
        $nom = trim((string) ($parc?->utilisateur_nom ?? ''));
        $prenom = trim((string) ($parc?->utilisateur_prenom ?? ''));
        $complet = trim($nom.' '.$prenom);

        return [
            'id' => $equipment->id,
            'type' => $equipment->type ?? '',
            'numero_serie' => $equipment->numero_serie ?? '',
            'marque' => $equipment->marque ?? '',
            'modele' => $equipment->modele ?? '',
            'categorie' => $detail?->categorie ?? $equipment->categorie?->nom ?? '',
            'sous_categorie' => $detail?->sous_categorie ?? $equipment->sous_categorie ?? '',
            'nom' => $equipment->nom ?? '',
            'utilisateur_complet' => $complet,
            'numero_codification' => $equipment->numero_codification ?? '',
            'etat' => $this->formatEtatLabel($equipment->etat),
            'statut' => $equipment->statut ?? '',
            'prix' => ($equipment->prix !== null && (float) $equipment->prix > 0) ? (float) $equipment->prix : null,
            'date_livraison' => $equipment->date_livraison,
            'garantie' => $equipment->garantie ?? '',
            'reference_facture' => $equipment->reference_facture ?? '',
            'reference_installation' => $equipment->reference_installation ?? '',
            'fournisseur' => $equipment->fournisseur?->nom ?? '',
            'agence' => $equipment->agence?->nom ?? '',
            'localisation' => $parc?->localisation ?: ($equipment->localisation ?? ''),
            'lieu_stockage' => $equipment->lieu_stockage ?? '',
            'adresse_mac' => $equipment->adresse_mac ?? '',
            'adresse_ip' => $equipment->adresse_ip ?? '',
            'departement' => $parc?->departement ?? $equipment->departement ?? '',
            'poste' => $parc?->poste_affecte ?? $parc?->position ?? $equipment->poste_staff ?? '',
            'date_mise_service' => $equipment->date_mise_service ?? $parc?->date_affectation,
            'date_amortissement' => $equipment->date_amortissement,
            'contrat_maintenance' => $detail?->contrat_maintenance ? 'Oui' : ($detail ? 'Non' : ''),
            'email' => $parc?->email ?? '',
        ];
    }

    private function columnLetterForKey(string $key): string
    {
        foreach (ParcMassExcelSchema::columns() as $col => $def) {
            if ($def['key'] === $key) {
                return $col;
            }
        }

        return 'A';
    }

    private function formatEtatLabel(?string $etat): string
    {
        return match (strtolower(trim((string) $etat))) {
            'moyen' => 'Moyen',
            'mauvais' => 'Mauvais',
            'bon' => 'Bon',
            'neuf' => 'Neuf',
            default => $etat ? (string) $etat : '',
        };
    }

    private function setDateCell($sheet, string $cell, $date): void
    {
        if (empty($date)) {
            return;
        }

        $carbon = $date instanceof Carbon
            ? $date
            : Carbon::parse($date);

        $sheet->setCellValue($cell, ExcelDate::PHPToExcel($carbon));
    }
}
