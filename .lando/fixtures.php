<?php

/**
 * Génère des fichiers XML de démo au format attendu par import.php, puis les importe.
 *
 * Le format a été reconstitué à partir du code de include/import-functions.php
 * (pas d'échantillon réel dans le dépôt) : il suffit à faire tourner l'appli
 * en local, mais ce n'est pas une référence du format produit en prod.
 *
 * Usage (via lando) : lando fixtures [nbMois]
 * Sortie : xml/AAAA/MM/{liste_etablissements,etablissements_etat_lieux,mois_<siren>}.xml
 */

// Garde-fou : le README déploie le dépôt tel quel dans le webroot, ce script
// serait donc appelable en HTTP en prod et y importerait de fausses données.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$conf = require __DIR__ . '/../include/config.php';
if (($conf['env'] ?? null) !== 'dev') {
    fwrite(STDERR, "Refusé : fixtures uniquement en env \"dev\" (include/config.php).\n");
    exit(1);
}

const PROFILS = [
    "Parent",
    "Elève",
    "Enseignant",
    "Personnel d'établissement non enseignant",
    "Personnel de collectivité",
    "Tuteur de stage",
];

const SERVICES = ["Pronote", "Messagerie", "Cahier de textes", "Médiacentre", "Moodle", "Réservation de ressources"];

// Les deux premiers existent dans ../docker-openldap-test, le troisième non :
// il sert à vérifier que le filtrage par droits LDAP le masque bien.
const ETABS = [
    ['siren' => '19290009000015', 'name' => "LG-DE L'IROISE", 'departement' => 29, 'type' => 'Lycée', 'type2' => 'LYCEE D ENSEIGNEMENT GENERAL', 'taille' => 900],
    ['siren' => '19291595700018', 'name' => "CLG-DE L'IROISE", 'departement' => 29, 'type' => 'Collège', 'type2' => 'COLLEGE', 'taille' => 500],
    ['siren' => '19370000000099', 'name' => "LYCEE FICTIF DE TOURS", 'departement' => 37, 'type' => 'Lycée', 'type2' => 'LYCEE POLYVALENT', 'taille' => 1200],
];

// Population "potentielle" par profil, en proportion de la taille de l'établissement
const RATIO_PROFILS = [1.6, 1.0, 0.09, 0.04, 0.03, 0.01];

$nbMois = isset($argv[1]) ? max(1, intval($argv[1])) : 6;
$root = __DIR__ . '/../xml';

function el(DOMDocument $doc, DOMNode $parent, string $name, $value = null): DOMElement {
    $e = $doc->createElement($name);
    if ($value !== null) {
        $e->appendChild($doc->createTextNode((string) $value));
    }
    $parent->appendChild($e);
    return $e;
}

/** Ajoute les compteurs d'activité communs (profil global, profil de service, service...) */
function compteurs(DOMDocument $doc, DOMElement $parent, int $actifs, bool $avecTps): void {
    $differents = $actifs;
    $plus5 = intdiv($differents * mt_rand(20, 60), 100);
    el($doc, $parent, 'AuPlus4Fois', $differents - $plus5);
    el($doc, $parent, 'AuMoins5Fois', $plus5);
    el($doc, $parent, 'TotalSessions', $differents * mt_rand(2, 12));
    el($doc, $parent, 'DifferentsUsers', $differents);
    if ($avecTps) {
        el($doc, $parent, 'TpsMoyenMinutes', mt_rand(3, 25));
    }
}

function save(DOMDocument $doc, string $path): void {
    $doc->formatOutput = true;
    $doc->save($path);
}

for ($i = $nbMois - 1; $i >= 0; $i--) {
    $ts = strtotime("first day of -{$i} month");
    $folder = date('Y/m', $ts);
    $dir = "{$root}/{$folder}";
    @mkdir($dir, 0775, true);
    mt_srand(crc32($folder)); // déterministe : même mois => mêmes chiffres

    // liste_etablissements.xml : name / departement / siren / type (=> table types)
    $doc = new DOMDocument('1.0', 'UTF-8');
    $list = el($doc, $doc, 'Etablissements');
    foreach (ETABS as $etab) {
        $e = el($doc, $list, 'Etablissement');
        foreach (['name', 'departement', 'siren', 'type'] as $attr) {
            $e->setAttribute($attr, (string) $etab[$attr]);
        }
    }
    save($doc, "{$dir}/liste_etablissements.xml");

    // etablissements_etat_lieux.xml : population potentielle (TotalPers) + type avancé (=> table types2)
    $totaux = [];
    $doc = new DOMDocument('1.0', 'UTF-8');
    $list = el($doc, $doc, 'Etablissements');
    foreach (ETABS as $etab) {
        $e = el($doc, $list, 'Etablissement');
        $e->setAttribute('siren', $etab['siren']);
        $e->setAttribute('name', $etab['name']);
        $e->setAttribute('type', $etab['type2']);
        $pg = el($doc, $e, 'ProfilsGlobaux');
        foreach (PROFILS as $k => $profil) {
            $total = (int) round($etab['taille'] * RATIO_PROFILS[$k]);
            $totaux[$etab['siren']][$profil] = $total;
            $p = el($doc, $pg, 'ProfilGlobal');
            $p->setAttribute('name', $profil);
            el($doc, $p, 'TotalPers', $total);
        }
    }
    save($doc, "{$dir}/etablissements_etat_lieux.xml");

    // mois_<siren>.xml : activité du mois, globale, par profil, et par service x profil
    foreach (ETABS as $etab) {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $root_el = el($doc, $doc, 'Etablissement');
        $actifsParProfil = [];
        foreach (PROFILS as $profil) {
            $actifsParProfil[$profil] = intdiv($totaux[$etab['siren']][$profil] * mt_rand(30, 90), 100);
        }
        $totalActifs = array_sum($actifsParProfil);
        el($doc, $root_el, 'TotalPersActives', $totalActifs);
        compteurs($doc, $root_el, $totalActifs, true);

        $pg = el($doc, $root_el, 'ProfilsGlobaux');
        foreach (PROFILS as $profil) {
            $p = el($doc, $pg, 'ProfilGlobal');
            $p->setAttribute('name', $profil);
            el($doc, $p, 'TotalPersActives', $actifsParProfil[$profil]);
            compteurs($doc, $p, $actifsParProfil[$profil], true);
        }

        $services = el($doc, $root_el, 'Services');
        foreach (SERVICES as $nomService) {
            $s = el($doc, $services, 'Service');
            $s->setAttribute('name', $nomService);
            $parProfil = [];
            foreach (PROFILS as $profil) {
                $parProfil[$profil] = intdiv($actifsParProfil[$profil] * mt_rand(0, 80), 100);
            }
            compteurs($doc, $s, array_sum($parProfil), false);
            $profils = el($doc, $s, 'Profils');
            foreach (PROFILS as $profil) {
                $p = el($doc, $profils, 'Profil');
                $p->setAttribute('name', $profil);
                compteurs($doc, $p, $parProfil[$profil], false);
            }
        }
        save($doc, "{$dir}/mois_{$etab['siren']}.xml");
    }

    echo "== {$folder} : XML générés, import...\n";
    passthru('php ' . escapeshellarg(__DIR__ . '/../import.php') . ' -c ' . escapeshellarg($root) . ' -d ' . escapeshellarg($folder), $code);
    if ($code !== 0) {
        exit($code);
    }
}
