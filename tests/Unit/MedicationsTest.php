<?php

use App\Support\Medications;

it('reads one or several medications from the free text', function (?string $text, array $names) {
    expect(Medications::names($text))->toBe($names);
})->with([
    'un seul' => ['Almotriptan', ['Almotriptan']],
    'avec +' => ['Almotriptan + kétoprofène', ['Almotriptan', 'Kétoprofène']],
    'virgule et « et »' => ['paracétamol, ibuprofène et almotriptan', ['Paracétamol', 'Ibuprofène', 'Almotriptan']],
    'dose et heure ignorées' => ['Almotriptan 12,5 mg à 14 h + Kétoprofène 100 mg', ['Almotriptan', 'Kétoprofène']],
    'quantité et précisions' => ['2 comprimés de Doliprane 1000 mg (vers 9h30)', ['Doliprane']],
    'article élidé' => ["un peu d'ibuprofène", ['Un peu d\'ibuprofène']],
    'élision seule' => ["d'ibuprofène + almotriptan x2", ['Ibuprofène', 'Almotriptan']],
    'même médicament deux fois' => ['almotriptan + Almotriptan', ['Almotriptan']],
    'vide' => [null, []],
    'que des chiffres' => ['1 g', []],
]);

it('groups spellings with and without accents', function () {
    expect(Medications::key('Kétoprofène'))->toBe(Medications::key('ketoprofene'));
});
