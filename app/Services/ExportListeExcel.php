<?php

namespace App\Services;

use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Export tabulaire XLSX synchronisé (listes Filament et reporting). */
class ExportListeExcel
{
    /**
     * @param  list<string>  $entetes
     * @param  list<list<mixed>>  $lignes
     */
    public static function telecharger(string $fichier, array $entetes, array $lignes): StreamedResponse
    {
        $classeur = self::classeur($entetes, $lignes);
        $nom = str($fichier)->slug()->append('-'.now()->format('Ymd'))->append('.xlsx')->toString();

        return response()->streamDownload(
            fn () => IOFactory::createWriter($classeur, 'Xlsx')->save('php://output'),
            $nom,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    /**
     * @param  list<string>  $entetes
     * @param  list<list<mixed>>  $lignes
     */
    public static function classeur(array $entetes, array $lignes): Spreadsheet
    {
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Export');
        $feuille->fromArray($entetes, null, 'A1');

        $nbColonnes = max(1, count($entetes));
        $derniere = Coordinate::stringFromColumnIndex($nbColonnes);

        $feuille->getStyle("A1:{$derniere}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0C2A4D']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $feuille->getRowDimension(1)->setRowHeight(22);

        foreach ($lignes as $i => $ligne) {
            $valeurs = [];
            foreach (array_values($ligne) as $valeur) {
                $valeurs[] = self::cellule($valeur);
            }
            $feuille->fromArray($valeurs, null, 'A'.($i + 2));
        }

        for ($c = 1; $c <= $nbColonnes; $c++) {
            $feuille->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
        }

        $feuille->freezePane('A2');

        return $classeur;
    }

    private static function cellule(mixed $valeur): mixed
    {
        return match (true) {
            is_bool($valeur) => $valeur ? 'Oui' : 'Non',
            $valeur instanceof DateTimeInterface => $valeur->format(
                $valeur->format('H:i:s') === '00:00:00' ? 'd/m/Y' : 'd/m/Y H:i'
            ),
            $valeur instanceof UnitEnum => method_exists($valeur, 'getLabel')
                ? $valeur->getLabel()
                : (property_exists($valeur, 'value') ? $valeur->value : $valeur->name),
            is_float($valeur), is_int($valeur) => $valeur,
            default => $valeur,
        };
    }
}
