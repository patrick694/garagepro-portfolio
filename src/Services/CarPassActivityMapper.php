<?php

declare(strict_types=1);

namespace GaragePro\Services;

/**
 * CarPassActivityMapper
 *
 * Mapt een Nederlandstalige werkbeschrijving naar een CarPass activiteitscode
 * op basis van keyword scoring. Heeft geen externe dependencies (geen DB, geen API)
 * en is daardoor volledig unit-testbaar.
 *
 * Gebruik:
 *   $mapper = new CarPassActivityMapper();
 *   $result = $mapper->map('Remmen vervangen + olie ververs');
 *   // [['code' => 'REPAIR_ADJUST', 'sub' => 'BRAKES', 'label' => 'Remmen', 'score' => 1], ...]
 */
class CarPassActivityMapper
{
    /**
     * Keyword → [mainActivity, subActivity, label]
     * Gesorteerd op meest specifieke termen eerst.
     */
    private const KEYWORD_MAP = [
        // Onderhoud
        'onderhoudsbeurt'   => ['MAINTENANCE',          'PERIODIC_MAINTENANCE',         'Periodiek onderhoud'],
        'onderhoud'         => ['MAINTENANCE',          'PERIODIC_MAINTENANCE',         'Periodiek onderhoud'],
        'service'           => ['MAINTENANCE',          'PERIODIC_MAINTENANCE',         'Periodiek onderhoud'],
        'olie'              => ['MAINTENANCE',          'PERIODIC_MAINTENANCE',         'Olie / vloeistoffen'],
        // Keuring / inspectie
        'keuring'           => ['DIAGNOSTICS_REVIEW',  'TECHNICAL_INSPECTION_CHECK',   'Technische keuring'],
        'inspectie'         => ['DIAGNOSTICS_REVIEW',  'VISUAL_INSPECTION',            'Visuele inspectie'],
        'diagnose'          => ['DIAGNOSTICS_REVIEW',  'VISUAL_INSPECTION',            'Diagnose'],
        // Remmen
        'remsysteem'        => ['REPAIR_ADJUST',        'BRAKES',                       'Remmen'],
        'remschijven'       => ['REPAIR_ADJUST',        'BRAKES',                       'Remmen'],
        'remblokken'        => ['REPAIR_ADJUST',        'BRAKES',                       'Remmen'],
        'remmen'            => ['REPAIR_ADJUST',        'BRAKES',                       'Remmen'],
        'rem'               => ['REPAIR_ADJUST',        'BRAKES',                       'Remmen'],
        // Ophanging
        'ophanging'         => ['REPAIR_ADJUST',        'SUSPENSION',                   'Ophanging'],
        'schokdemper'       => ['REPLACE_ASSEMBLE',     'SHOCK_ABSORBER',               'Schokdempers'],
        'spoorstang'        => ['REPAIR_ADJUST',        'SUSPENSION',                   'Spoorstangen'],
        // Uitlaat
        'uitlaatpijp'       => ['REPAIR_ADJUST',        'EXHAUST_MUFFLER',              'Uitlaat'],
        'uitlaat'           => ['REPAIR_ADJUST',        'EXHAUST_MUFFLER',              'Uitlaat'],
        // Motor
        'motorblok'         => ['REPLACE_ASSEMBLE',     'COMPLETE_ENGINE',              'Motor'],
        'motor'             => ['REPLACE_ASSEMBLE',     'COMPLETE_ENGINE',              'Motor'],
        'distributieriem'   => ['REPLACE_ASSEMBLE',     'TIMING_BELT_CHAIN',            'Distributieriem'],
        'distributie'       => ['REPLACE_ASSEMBLE',     'TIMING_BELT_CHAIN',            'Distributieriem'],
        'turbo'             => ['REPLACE_ASSEMBLE',     'TURBO',                        'Turbo'],
        'waterpomp'         => ['REPLACE_ASSEMBLE',     'WATER_PUMP',                   'Waterpomp'],
        // Aandrijving
        'versnellingsbak'   => ['REPLACE_ASSEMBLE',     'GEARBOX',                      'Versnellingsbak'],
        'versnelling'       => ['REPLACE_ASSEMBLE',     'GEARBOX',                      'Versnellingsbak'],
        'koppeling'         => ['REPLACE_ASSEMBLE',     'CLUTCH',                       'Koppeling'],
        // Elektrisch
        'elektronica'       => ['REPAIR_ADJUST',        'ELECTRONICS',                  'Elektronica'],
        'verlichting'       => ['REPAIR_ADJUST',        'LIGHTS',                       'Verlichting'],
        'koplamp'           => ['REPAIR_ADJUST',        'LIGHTS',                       'Verlichting'],
        'lamp'              => ['REPAIR_ADJUST',        'LIGHTS',                       'Verlichting'],
        'airco'             => ['REPAIR_ADJUST',        'AIR_CONDITIONING',             'Airconditioning'],
        'starter'           => ['REPLACE_ASSEMBLE',     'STARTER',                      'Startmotor'],
        'alternator'        => ['REPLACE_ASSEMBLE',     'ALTERNATOR',                   'Alternator'],
        'accu'              => ['REPLACE_ASSEMBLE',     'BATTERY_LOW_VOLTAGE',          'Batterij'],
        'batterij'          => ['REPLACE_ASSEMBLE',     'BATTERY_LOW_VOLTAGE',          'Batterij'],
        'interieur'         => ['REPAIR_ADJUST',        'INTERIOR',                     'Interieur'],
        // Carrosserie
        'carrosserie'       => ['BODYWORK',             'DAMAGE_REPAIR',                'Carrosserie / schade'],
        'plaatwerk'         => ['BODYWORK',             'DAMAGE_REPAIR',                'Plaatwerk'],
        'spuiten'           => ['BODYWORK',             'COSMETIC_REPAIR',              'Spuitwerk'],
        'spuit'             => ['BODYWORK',             'COSMETIC_REPAIR',              'Spuitwerk'],
        'lak'               => ['BODYWORK',             'COSMETIC_REPAIR',              'Spuitwerk'],
        'deuk'              => ['BODYWORK',             'DAMAGE_REPAIR',                'Deukschade'],
        'schade'            => ['BODYWORK',             'DAMAGE_REPAIR',                'Schade'],
        'ruitvervanging'    => ['BODYWORK',             'REPLACE_WINDOW',               'Ruiten'],
        'ruit'              => ['BODYWORK',             'REPLACE_WINDOW',               'Ruiten'],
        // Banden
        'winterbanden'      => ['TYRES',                'SEASON_CHANGE_TYRES',          'Seizoenswisseling banden'],
        'zomerbanden'       => ['TYRES',                'SEASON_CHANGE_TYRES',          'Seizoenswisseling banden'],
        'winterband'        => ['TYRES',                'SEASON_CHANGE_TYRES',          'Seizoenswisseling banden'],
        'zomerband'         => ['TYRES',                'SEASON_CHANGE_TYRES',          'Seizoenswisseling banden'],
        'wieluitlijning'    => ['TYRES',                'WHEEL_ALIGNMENT',              'Wieluitlijning'],
        'uitlijning'        => ['TYRES',                'WHEEL_ALIGNMENT',              'Wieluitlijning'],
        'bandenwisseling'   => ['TYRES',                'SEASON_CHANGE_TYRES',          'Bandenwisseling'],
        'banden'            => ['TYRES',                'NEW_TYRES',                    'Banden'],
        'band'              => ['TYRES',                'NEW_TYRES',                    'Banden'],
        // Pechhulp
        'pechverhelping'    => ['ROADSIDE_ASSISTANCE',  'ROADSIDE_ASSISTANCE',          'Pechhulp'],
        'takelen'           => ['ROADSIDE_ASSISTANCE',  'ROADSIDE_ASSISTANCE',          'Pechhulp'],
    ];

    /** Geldige hoofdcodes */
    private const VALID_MAIN_CODES = [
        'MAINTENANCE', 'DIAGNOSTICS_REVIEW', 'REPAIR_ADJUST',
        'REPLACE_ASSEMBLE', 'BODYWORK', 'TYRES', 'ROADSIDE_ASSISTANCE',
    ];

    // ── Public API ────────────────────────────────────────────────────

    /**
     * Map een beschrijving naar (mogelijk meerdere) activiteitscodes.
     * Tokens worden gescoord: bij gelijke score wint de eerste match.
     *
     * @param  string $description    Nederlandstalige werkbeschrijving
     * @param  float  $minConfidence  Minimale score (0.0–1.0) om opgenomen te worden
     * @return array  Gesorteerd op score DESC; elk item heeft: code, sub, label, score
     */
    public function map(string $description, float $minConfidence = 0.0): array
    {
        $tokens  = $this->tokenize($description);
        $scores  = [];   // code => ['sub', 'label', 'score']

        foreach (self::KEYWORD_MAP as $keyword => [$main, $sub, $label]) {
            if (in_array($keyword, $tokens, true) || str_contains(mb_strtolower($description), $keyword)) {
                if (!isset($scores[$main]) || $scores[$main]['score'] < 1) {
                    $scores[$main] = ['sub' => $sub, 'label' => $label, 'score' => 1];
                }
            }
        }

        if (empty($scores)) {
            return [['code' => 'REPAIR_ADJUST', 'sub' => 'OTHER', 'label' => 'Overige reparatie', 'score' => 0]];
        }

        $results = [];
        foreach ($scores as $code => $data) {
            if ($data['score'] >= $minConfidence) {
                $results[] = ['code' => $code, 'sub' => $data['sub'], 'label' => $data['label'], 'score' => $data['score']];
            }
        }

        usort($results, fn($a, $b) => $b['score'] <=> $a['score']);
        return $results;
    }

    /**
     * Controleer of een code een geldige CarPass hoofdcode is.
     */
    public function isValidCode(string $code): bool
    {
        return in_array($code, self::VALID_MAIN_CODES, true);
    }

    /**
     * Geef alle unieke activiteiten terug (voor dropdowns).
     *
     * @return array  [['code', 'sub', 'label'], ...]
     */
    public function getAllActivities(): array
    {
        $seen   = [];
        $result = [];
        foreach (self::KEYWORD_MAP as [$main, $sub, $label]) {
            $key = $main . '|' . $sub;
            if (!isset($seen[$key])) {
                $seen[$key]  = true;
                $result[]    = ['code' => $main, 'sub' => $sub, 'label' => $label];
            }
        }
        return $result;
    }

    // ── Private ───────────────────────────────────────────────────────

    /**
     * Tokeniseer: lowercase + splits op niet-alfanumerieke tekens.
     * Tokens korter dan 3 tekens worden weggegooid.
     *
     * @return string[]
     */
    private function tokenize(string $text): array
    {
        $lower  = mb_strtolower($text);
        $parts  = preg_split('/[^a-z0-9]+/', $lower, -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_filter($parts, fn($t) => strlen($t) >= 3));
    }
}
