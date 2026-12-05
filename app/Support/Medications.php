<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Lecture du champ libre « Traitement pris » pour les statistiques.
 *
 * « Almotriptan 12,5 mg + kétoprofène à 14 h » → ["Almotriptan", "Kétoprofène"] :
 * plusieurs médicaments séparés par +, virgule, point-virgule, /, & ou « et » ;
 * dose, heure et quantité ignorées pour que chaque prise compte pour le même médicament.
 */
final class Medications
{
    /** Séparateurs entre médicaments (la virgule d'une dose comme « 12,5 » n'en est pas un). */
    private const SEPARATORS = '/\s*(?:\+|;|\/|&|\n|(?<!\d),|,(?!\d)|\s(?:et|puis|avec)\s)\s*/iu';

    private const NOISE = [
        '/\([^)]*\)/u',                                                     // (précisions entre parenthèses)
        '/\b(?:à|a|vers|le|la)?\s*\d{1,2}\s*(?:h|:)\s*\d{0,2}(?!\p{L})/iu', // à 14 h, 14h30, 9:15
        '/\d+(?:[.,]\d+)?\s*(?:mg|g|ml|µg|mcg|ui|gouttes?|comprimés?|cp|gélules?|sachets?|doses?)(?!\p{L})/iu', // 12,5 mg, 2 comprimés
        '/^\s*\d+\s*(?:x\s*)?|\s*x\s*\d+\s*$/iu',                           // « 2 » ou « x2 » au début / à la fin
        '/^\s*(?:(?:de|du|des)\s+|d[\'’]\s*)/iu',                       // « (2 comprimés) de Doliprane », « d'ibuprofène »
    ];

    /**
     * Noms des médicaments cités, sans doublon.
     *
     * @return list<string>
     */
    public static function names(?string $text): array
    {
        $names = [];
        foreach (preg_split(self::SEPARATORS, (string) $text) ?: [] as $part) {
            $name = preg_replace(self::NOISE, ' ', $part) ?? '';
            $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '', " \t-–—:.,");
            if ($name !== '' && preg_match('/\p{L}/u', $name)) {
                $names[self::key($name)] ??= Str::ucfirst(mb_strtolower($name));
            }
        }

        return array_values($names);
    }

    /** Clé de regroupement : « Kétoprofène » et « ketoprofene » sont le même médicament. */
    public static function key(string $name): string
    {
        return Str::lower(Str::ascii($name));
    }
}
