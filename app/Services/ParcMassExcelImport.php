<?php

namespace App\Services;

use App\Models\Agency;
use App\Models\Equipment;
use App\Models\EquipmentDetail;
use App\Models\Parc;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ParcMassExcelImport
{
    /**
     * @return array{created:int,updated:int,ignored:int,ignored_path:?string}
     */
    public function importFromPath(string $path): array
    {
        $spreadsheet = IOFactory::load($path);

        return $this->importSpreadsheet($spreadsheet);
    }

    /**
     * @return array{created:int,updated:int,ignored:int,ignored_path:?string}
     */
    public function importSpreadsheet(Spreadsheet $spreadsheet): array
    {
        $sheet = $spreadsheet->getSheetByName('Parc') ?? $spreadsheet->getActiveSheet();
        $columnMap = $this->mapColumns($sheet);
        $highestRow = (int) $sheet->getHighestDataRow();

        $created = 0;
        $updated = 0;
        $ignored = [];
        $failed = 0;
        $seenSerials = [];
        $pending = [];

        for ($row = 2; $row <= $highestRow; $row++) {
            $values = $this->rowValues($sheet, $row, $columnMap);
            $serial = $this->cleanSerial($values['numero_serie'] ?? '');

            if ($this->rowIsEmpty($values)) {
                continue;
            }

            if ($serial === '') {
                $ignored[] = $this->ignoredRow($values, $row, 'Numéro de série vide : ligne ignorée.');
                continue;
            }

            $serialKey = mb_strtolower($serial);
            if (isset($seenSerials[$serialKey])) {
                $failed++;
                $ignored[] = $this->ignoredRow($values, $row, 'Doublon dans le fichier (même numéro de série).');
                continue;
            }
            $seenSerials[$serialKey] = $row;
            $pending[] = ['serial' => $serial, 'values' => $values, 'row' => $row];
        }

        if ($pending !== []) {
            DB::transaction(function () use ($pending, &$created, &$updated, &$ignored, &$failed) {
                $this->wipeEntireParc();

                foreach ($pending as $item) {
                    try {
                        $equipment = Equipment::withoutGlobalScopes()
                            ->where('numero_serie', $item['serial'])
                            ->first();
                        $wasNew = $equipment === null;
                        $this->upsertEquipment($equipment, $item['serial'], $item['values']);
                        if ($wasNew) {
                            $created++;
                        } else {
                            $updated++;
                        }
                    } catch (\Throwable $e) {
                        $failed++;
                        $ignored[] = $this->ignoredRow($item['values'], $item['row'], 'Erreur : '.$e->getMessage());
                    }
                }
            });
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'ignored' => count($ignored),
            'failed' => $failed,
            'ignored_path' => $this->writeIgnoredWorkbook($ignored),
        ];
    }

    /**
     * @param  array<string, string>  $columnMap
     * @return array<string, string>
     */
    private function rowValues(Worksheet $sheet, int $row, array $columnMap): array
    {
        $values = [];
        foreach (ParcMassExcelSchema::columns() as $def) {
            $values[$def['key']] = '';
        }

        foreach ($columnMap as $col => $key) {
            $values[$key] = $this->cellString($sheet, $col.$row);
        }

        return $values;
    }

    /**
     * @return array<string, string> column letter => key
     */
    private function mapColumns(Worksheet $sheet): array
    {
        $aliases = ParcMassExcelSchema::headerAliases();
        $highestCol = $sheet->getHighestDataColumn();
        $maxIndex = Coordinate::columnIndexFromString($highestCol);
        $map = [];
        $matched = 0;

        for ($i = 1; $i <= $maxIndex; $i++) {
            $col = Coordinate::stringFromColumnIndex($i);
            $header = ParcMassExcelSchema::normalize($this->cellString($sheet, $col.'1'));
            if ($header === '') {
                continue;
            }
            if (isset($aliases[$header])) {
                $map[$col] = $aliases[$header];
                $matched++;
            }
        }

        if ($matched < 3) {
            $map = [];
            foreach (ParcMassExcelSchema::columns() as $col => $def) {
                if (str_starts_with($def['key'], '_')) {
                    continue;
                }
                $map[$col] = $def['key'];
            }
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function upsertEquipment(?Equipment $equipment, string $serial, array $values): void
    {
        $isNew = $equipment === null;
        if ($isNew) {
            $equipment = new Equipment();
            $equipment->numero_serie = $serial;
        }

        $agency = $this->findAgency($values['agence'] ?? '');
        $supplier = $this->findSupplier($values['fournisseur'] ?? '');
        $etat = $this->mapEtat($values['etat'] ?? '', $isNew ? 'bon' : ($equipment->etat ?: 'bon'));
        $dateAchat = $this->parseDate($values['date_livraison'] ?? '');
        $dateMiseService = $this->parseDate($values['date_mise_service'] ?? '');
        $dateAmortissement = $this->parseDate($values['date_amortissement'] ?? '');
        $prixRaw = trim((string) ($values['prix'] ?? ''));
        [$nomUtilisateur, $prenomUtilisateur] = $this->splitNomPrenom($values);
        $localisation = $this->nullableTrim($values['localisation'] ?? '')
            ?? $this->nullableTrim($agency?->nom ?? ($values['agence'] ?? ''));
        $poste = $this->nullableTrim($values['poste'] ?? '');
        $departement = $this->nullableTrim($values['departement'] ?? '');
        $email = $this->nullableTrim($values['email'] ?? '');

        $equipment->type = $this->mapType($values['type'] ?? '', $isNew ? 'Informatique' : ($equipment->type ?: 'Informatique'));
        $equipment->statut = $this->mapStatut($values['statut'] ?? '', $isNew ? 'parc' : ($equipment->statut ?: 'parc'));
        $equipment->nom = trim((string) ($values['nom'] ?? ''));
        $equipment->marque = trim((string) ($values['marque'] ?? ''));
        $equipment->modele = trim((string) ($values['modele'] ?? ''));
        $equipment->numero_codification = $this->nullableTrim($values['numero_codification'] ?? '');
        $equipment->garantie = $this->nullableTrim($values['garantie'] ?? '');
        $equipment->reference_facture = $this->nullableTrim($values['reference_facture'] ?? '');
        $equipment->reference_installation = $this->nullableTrim($values['reference_installation'] ?? '');
        $equipment->lieu_stockage = $this->nullableTrim($values['lieu_stockage'] ?? '');
        $equipment->adresse_mac = $this->nullableTrim($values['adresse_mac'] ?? '');
        $equipment->adresse_ip = $this->nullableTrim($values['adresse_ip'] ?? '');
        $equipment->departement = $departement ?? '';
        $equipment->poste_staff = $poste ?? '';
        $equipment->agency_id = $agency?->id;
        $equipment->localisation = $localisation ?? '';
        $equipment->fournisseur_id = $supplier?->id;
        $equipment->etat = $etat;
        $equipment->prix = $prixRaw === '' ? 0 : (float) str_replace([' ', ','], ['', '.'], $prixRaw);
        $equipment->date_mise_service = $dateMiseService;
        $equipment->date_amortissement = $dateAmortissement;
        $equipment->date_livraison = $dateAchat ?? ($isNew ? ($dateMiseService ?? now()) : ($equipment->date_livraison ?? now()));

        $categorie = $this->nullableTrim($values['categorie'] ?? '');
        $sousCategorie = $this->nullableTrim($values['sous_categorie'] ?? '');
        $contrat = $this->mapOuiNon($values['contrat_maintenance'] ?? '');

        $equipment->save();

        $detail = new EquipmentDetail();
        $detail->equipment_id = $equipment->id;
        $detail->categorie = $categorie;
        $detail->sous_categorie = $sousCategorie;
        $detail->contrat_maintenance = $contrat ?? false;
        $detail->save();

        $parc = new Parc(['numero_serie' => $serial]);
        $parc->numero_serie = $serial;
        $parc->utilisateur_nom = $nomUtilisateur;
        $parc->utilisateur_prenom = $prenomUtilisateur;
        $parc->departement = $departement ?? '';
        $parc->poste_affecte = $poste ?? '';
        $parc->position = $poste;
        $parc->localisation = $localisation;
        $parc->email = $email;
        $parc->date_affectation = $dateMiseService ?? now();
        $parc->statut_usage = 'actif';
        $parc->utilisateur_id = $this->matchUser(
            $parc->utilisateur_nom,
            $parc->utilisateur_prenom,
            $email
        );
        if (Auth::id()) {
            $parc->affecte_par = Auth::id();
        }
        $parc->save();
    }

    /**
     * Vide tout le parc (affectations + équipements en statut parc) avant réinsertion.
     * Les équipements en stock, maintenance, hors service ou perdu ne sont pas touchés.
     */
    private function wipeEntireParc(): void
    {
        $equipmentIds = Equipment::withoutGlobalScopes()
            ->where('statut', 'parc')
            ->pluck('id');

        Schema::disableForeignKeyConstraints();

        try {
            DB::table('parc')->delete();

            if ($equipmentIds->isNotEmpty()) {
                $idList = $equipmentIds->all();

                foreach ([
                    'equipment_details',
                    'reaffectations',
                    'transition_approvals',
                    'fiche_installations',
                    'fiche_mouvements',
                    'approvals',
                    'equipment_informatique',
                    'equipment_reseau',
                    'equipment_electronique',
                    'software_equipment',
                ] as $table) {
                    if (Schema::hasTable($table) && Schema::hasColumn($table, 'equipment_id')) {
                        DB::table($table)->whereIn('equipment_id', $idList)->delete();
                    }
                }

                DB::table('equipment')->whereIn('id', $idList)->delete();
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function findAgency(string $name): ?Agency
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        return Agency::query()
            ->whereRaw('LOWER(nom) = ?', [mb_strtolower($name)])
            ->first();
    }

    private function findSupplier(string $name): ?Supplier
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        return Supplier::query()
            ->whereRaw('LOWER(nom) = ?', [mb_strtolower($name)])
            ->first();
    }

    private function nullableTrim(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * @param  array<string, string>  $values
     * @return array{0: string, 1: string}
     */
    private function splitNomPrenom(array $values): array
    {
        $nom = trim((string) ($values['utilisateur_nom'] ?? ''));
        $prenom = trim((string) ($values['utilisateur_prenom'] ?? ''));
        if ($nom !== '' || $prenom !== '') {
            return [$nom, $prenom];
        }

        $combined = trim((string) ($values['utilisateur_complet'] ?? ''));
        if ($combined === '') {
            return ['', ''];
        }

        $parts = preg_split('/\s+/u', $combined, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($parts) === 1) {
            return [$parts[0], ''];
        }

        return [$parts[0], implode(' ', array_slice($parts, 1))];
    }

    private function matchUser(string $nom, string $prenom, ?string $email = null): ?int
    {
        $email = trim((string) $email);
        if ($email !== '') {
            $byEmail = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->value('id');
            if ($byEmail) {
                return (int) $byEmail;
            }
        }

        $nom = trim($nom);
        $prenom = trim($prenom);
        if ($nom === '' && $prenom === '') {
            return null;
        }

        $query = User::query();
        if ($nom !== '') {
            $query->whereRaw('LOWER(name) = ?', [mb_strtolower($nom)]);
        }
        if ($prenom !== '') {
            $query->whereRaw('LOWER(prenom) = ?', [mb_strtolower($prenom)]);
        }

        return $query->value('id');
    }

    private function mapEtat(string $raw, string $fallback): string
    {
        $normalized = ParcMassExcelSchema::normalize($raw);

        return match ($normalized) {
            'bon', 'bon etat' => 'bon',
            'neuf' => 'neuf',
            'moyen' => 'moyen',
            'mauvais' => 'mauvais',
            '' => $fallback,
            default => $fallback,
        };
    }

    private function mapType(string $raw, string $fallback): string
    {
        $normalized = ParcMassExcelSchema::normalize($raw);

        return match (true) {
            $normalized === '' => $fallback,
            str_contains($normalized, 'reseau') => 'Réseau',
            str_contains($normalized, 'electron') => 'Électronique',
            str_contains($normalized, 'logiciel') => 'Logiciel',
            str_contains($normalized, 'informat') => 'Informatique',
            default => $fallback,
        };
    }

    private function mapStatut(string $raw, string $fallback): string
    {
        $normalized = str_replace(' ', '_', ParcMassExcelSchema::normalize($raw));

        return match ($normalized) {
            'stock' => 'stock',
            'parc' => 'parc',
            'maintenance' => 'maintenance',
            'hors_service', 'hors service' => 'hors_service',
            'perdu' => 'perdu',
            '' => $fallback,
            default => $fallback,
        };
    }

    private function mapOuiNon(string $raw): ?bool
    {
        $normalized = ParcMassExcelSchema::normalize($raw);
        if ($normalized === '') {
            return null;
        }

        return in_array($normalized, ['1', 'oui', 'yes', 'true', 'o'], true);
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof Carbon) {
            return $value;
        }

        if (is_numeric($value)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value));
            } catch (\Throwable) {
                // year-only like 2024
                if ((int) $value >= 1990 && (int) $value <= 2100) {
                    return Carbon::createFromDate((int) $value, 1, 1);
                }
            }
        }

        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd/m/y', 'Y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $text);

                return $parsed ?: null;
            } catch (\Throwable) {
                continue;
            }
        }

        try {
            return Carbon::parse($text);
        } catch (\Throwable) {
            return null;
        }
    }

    private function cellString(Worksheet $sheet, string $cell): string
    {
        $value = $sheet->getCell($cell)->getCalculatedValue();
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_float($value) || is_int($value)) {
            if (ExcelDate::isDateTime($sheet->getCell($cell))) {
                try {
                    return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->format('d/m/Y');
                } catch (\Throwable) {
                    return (string) $value;
                }
            }

            return (string) $value;
        }

        return trim((string) $value);
    }

    private function cleanSerial(string $serial): string
    {
        $serial = trim($serial);
        if ($serial === '' || strcasecmp($serial, 'null') === 0 || $serial === '-' || $serial === 'N/A') {
            return '';
        }

        return $serial;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function rowIsEmpty(array $values): bool
    {
        foreach ($values as $key => $value) {
            if (str_starts_with((string) $key, '_')) {
                continue;
            }
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, mixed>
     */
    private function ignoredRow(array $values, int $row, string $reason): array
    {
        $values['_ligne'] = $row;
        $values['_motif'] = $reason;

        return $values;
    }

    /**
     * @param  list<array<string, mixed>>  $ignored
     */
    private function writeIgnoredWorkbook(array $ignored): ?string
    {
        if ($ignored === []) {
            return null;
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Ignores');

        $headers = ['Ligne', 'Motif'];
        foreach (ParcMassExcelSchema::columns() as $def) {
            if ($def['label'] !== '') {
                $headers[] = $def['label'];
            }
        }

        $colIndex = 1;
        foreach ($headers as $label) {
            $colLetter = Coordinate::stringFromColumnIndex($colIndex);
            $sheet->setCellValue($colLetter.'1', $label);
            $colIndex++;
        }
        $lastHeaderCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle('A1:'.$lastHeaderCol.'1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FFC00000'],
            ],
        ]);

        $r = 2;
        foreach ($ignored as $item) {
            $colIndex = 1;
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex++).$r, $item['_ligne'] ?? '');
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex++).$r, $item['_motif'] ?? '');
            foreach (ParcMassExcelSchema::columns() as $def) {
                if ($def['label'] === '') {
                    continue;
                }
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex++).$r, $item[$def['key']] ?? '');
            }
            $r++;
        }

        foreach (range(1, count($headers)) as $i) {
            $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        $dir = storage_path('app/imports');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $filename = 'parc_import_ignores_'.now()->format('Y-m-d_His').'.xlsx';
        $fullPath = $dir.DIRECTORY_SEPARATOR.$filename;
        (new Xlsx($spreadsheet))->save($fullPath);

        return $fullPath;
    }
}
