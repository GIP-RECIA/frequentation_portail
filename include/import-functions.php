<?php

use App\DB;
use App\Exception\EtablissementNotFoundException;
use App\Exception\InvalidImportDataException;
use App\Exception\QueryPreparationException;

const PARENT = "Parent";
const ELEVE = "Elève";
const ENSEIGNANT = "Enseignant";
const PERS_NON_ENS = "Personnel d'établissement non enseignant";
const PERS_COL = "Personnel de collectivité";
const TUTEUR = "Tuteur de stage";

/**
 * Import des données en bdd pour tous les établissements
 *
 * @param string $folder  Le dossier des imports
 * @param bool   $verbose Log verbeux ou non
 * @param string $env     L'env
 */
function importDataEtabs(string $folder, bool $verbose, ?string $env): void {
    $pdo = DB::getPdo();
    $arrIdServiceFromName = loadServices();
    $arrTypes = loadTypes();
    $arrTypes2 = loadTypes2();
    $reverseArrTypes = array_flip($arrTypes);
    $reverseArrTypes2 = array_flip($arrTypes2);

    $arrMois = resolveArrMois($folder);
    $idMois = cleanupAndInsertMois($pdo, $arrMois);

    $xml1 = simplexml_load_file($folder . '/liste_etablissements.xml');
    $etabs1 = $xml1->xpath('/Etablissements/Etablissement');
    $xml2 = simplexml_load_file($folder . '/etablissements_etat_lieux.xml'); // Le nombre d'utilisateurs potentiel
    $etabs2 = $xml2->xpath('/Etablissements/Etablissement');

    $arrEtabs = buildEtabsFromListeEtablissements($pdo, $etabs1, $arrTypes, $reverseArrTypes);
    $arrEtabs = mergeEtatLieuxStats($pdo, $etabs2, $arrEtabs, $arrTypes2, $reverseArrTypes2);
    [$arrEtabs, $etabsToInsert] = resolveOrQueueEtabIds($pdo, $arrEtabs);

    $reqInsertEtab = $pdo->prepare("INSERT INTO etablissements (nom, departement, siren, uai, id_type, id_type2) VALUES (:name, :departement, :siren, :uai, :id_type, :id_type2)");
    $arrEtabs = insertMissingEtabs($pdo, $etabsToInsert, $arrEtabs, $env, $reqInsertEtab);

    [$reqInsertService, $reqInsertStatsEtab] = prepareStatsInsertStatements($pdo);

    foreach ($arrEtabs as $etab) {
        if (file_exists("{$folder}/mois_{$etab['siren']}.xml")) {
            if ($verbose) {
                vlog("Etablissement {$etab['name']}");
            }
            importDataEtab($arrIdServiceFromName, $etab, "{$folder}/mois_{$etab['siren']}.xml", $idMois, $reqInsertService, $reqInsertStatsEtab);
        }
    }
}

/**
 * Extrait et valide l'année/le mois à partir du chemin du dossier d'import
 *
 * @return array{mois: int, annee: int}
 */
function resolveArrMois(string $folder): array {
    $ex = explode("/", $folder);
    $length = (count($ex));

    if($length > 2) {
        $annee = $ex[$length -2];
        $mois = end($ex);
    } else {
        $annee = $ex[0];
        $mois = $ex[1];
    }

    if(!is_numeric($annee)) {
        throw new InvalidImportDataException("Erreur sur l'année récupérée ($annee)");
    }

    if(!is_numeric($mois)) {
        throw new InvalidImportDataException("Erreur sur le mois récupéré ($mois)");
    }

    return ['mois' => intval($mois), 'annee' => intval($annee)];
}

/**
 * Efface le mois (en cascade sur stats_etabs/stats_services), nettoie les
 * établissements/services/types/types2 orphelins, puis réinsère le couple mois/année
 *
 * @return int L'identifiant du mois inséré
 */
function cleanupAndInsertMois(PDO $pdo, array $arrMois): int {
    // Effacement en cascade du mois, des stats_etabs du mois et des stats_services du mois
    $req = $pdo->prepare("DELETE FROM mois WHERE annee = :annee and mois = :mois");
    $req->execute($arrMois);
    // Effacement des données qui n'ont plus de liens
    // Effacer les etablissements qui ne sont plus liées a aucun stats_etabs et stats_services
    $sql = "DELETE FROM etablissements ";
    $sql .= "WHERE id NOT IN (SELECT DISTINCT id_etablissement FROM stats_etabs)";
    $sql .= " AND id NOT IN (SELECT DISTINCT id_etablissement FROM stats_services); ";
    // Effacer les services qui ne sont plus liées a aucun stats_services
    $sql .= "DELETE FROM services WHERE id NOT IN (SELECT DISTINCT id_service FROM stats_services); ";
    // Effacer les types qui ne sont plus liées a aucun etab
    $sql .= "DELETE FROM types WHERE id NOT IN (SELECT DISTINCT id_type FROM etablissements); ";
    // Effacer les types2 qui ne sont plus liées a aucun etab
    $sql .= "DELETE FROM types2 WHERE id NOT IN (SELECT DISTINCT id_type2 FROM etablissements);";
    $req = $pdo->prepare($sql);
    $req->execute();
    $req->closeCursor();
    // Insertion du couple mois année
    $req = $pdo->prepare("INSERT INTO mois (mois, annee) VALUES (:mois, :annee)");
    $req->execute($arrMois);

    return intval($pdo->lastInsertId());
}

/**
 * Première boucle pour gérer les informations des établissements, à partir de
 * liste_etablissements.xml
 *
 * @param array $arrTypes        Modifié par référence si un nouveau type est créé
 * @param array $reverseArrTypes Modifié par référence si un nouveau type est créé
 *
 * @return array Le tableau des établissements, indexé par siren
 */
function buildEtabsFromListeEtablissements(PDO $pdo, array $etabs1, array &$arrTypes, array &$reverseArrTypes): array {
    $arrEtabs = [];

    foreach ($etabs1 as $etabXml) {
        $etab = [];
        foreach ($etabXml->attributes() as $k => $v) {
            $etab[$k] = (string) $v;
        }

        // Si ce type n'existe pas, on le créé
        if (!array_key_exists($etab['type'], $reverseArrTypes)) {
            $req = $pdo->prepare("INSERT INTO types (nom) VALUES (:nom)");
            $req->execute(['nom' => $etab['type']]);
            $id = intval($pdo->lastInsertId());
            $arrTypes[$id] = $etab['type'];
            $reverseArrTypes[$etab['type']] = $id;
        }

        $etab['id_type'] = $reverseArrTypes[$etab['type']];
        unset($etab['type']);
        $arrEtabs[$etab['siren']] = $etab;
    }

    return $arrEtabs;
}

/**
 * Seconde boucle qui ajoute les stats du nombre de comptes pendant le mois aux
 * établissements, à partir de etablissements_etat_lieux.xml
 *
 * @param array $arrTypes2        Modifié par référence si un nouveau type2 est créé
 * @param array $reverseArrTypes2 Modifié par référence si un nouveau type2 est créé
 *
 * @return array Le tableau des établissements mis à jour
 */
function mergeEtatLieuxStats(PDO $pdo, array $etabs2, array $arrEtabs, array &$arrTypes2, array &$reverseArrTypes2): array {
    foreach ($etabs2 as $etab) {
        $etabAttr = [];
        foreach ($etab->attributes() as $k => $v) {
            $etabAttr[$k] = (string) $v;
        }

        if (!array_key_exists($etabAttr['siren'], $arrEtabs)) {
            vlog("WARNING : Établissement ignoré car absent du fichier liste_etablissements.xml : {$etab['siren']} - {$etab['name']}");
        } else {
            $users = [];

            foreach ($etab->ProfilsGlobaux->ProfilGlobal as $profil) {
                $users[(string)$profil['name']] = $profil;
            }

            $arrEtabs[$etabAttr['siren']]['users'] = $users;

            // Si ce type n'existe pas, on le créé
            if (!array_key_exists($etabAttr['type'], $reverseArrTypes2)) {
                $req = $pdo->prepare("INSERT INTO types2 (nom) VALUES (:nom)");
                $req->execute(['nom' => $etabAttr['type']]);
                $id = intval($pdo->lastInsertId());
                $arrTypes2[$id] = $etabAttr['type'];
                $reverseArrTypes2[$etabAttr['type']] = $id;
            }

            $arrEtabs[$etabAttr['siren']]['id_type2'] = $reverseArrTypes2[$etabAttr['type']];
        }
    }

    return $arrEtabs;
}

/**
 * Pour chaque établissement déjà fusionné, retrouve son id s'il existe déjà en
 * base, ou le met en file pour insertion sinon. Écarte les établissements
 * absents de etablissements_etat_lieux.xml (pas de clé 'users')
 *
 * @return array{0: array, 1: array<string>} Le tableau des établissements mis à jour, et la liste des siren à insérer
 */
function resolveOrQueueEtabIds(PDO $pdo, array $arrEtabs): array {
    $reqGetEtab = $pdo->prepare("SELECT id, uai, id_type2 FROM etablissements WHERE nom = :name AND departement = :departement AND id_type = :id_type AND id_type2 = :id_type2 AND siren = :siren");
    $etabsToInsert = [];

    foreach ($arrEtabs as $key => $etabFromArr) {
        if (!array_key_exists('users', $etabFromArr)) {
            vlog("WARNING : Établissement ignoré car absent du fichier etablissements_etat_lieux.xml : {$etabFromArr['siren']} - {$etabFromArr['name']}");
            unset($arrEtabs[$key]);
        } else {
            $reqGetEtab->execute(array_intersect_key($etabFromArr, ['name' => null, 'departement' => null, 'siren' => null, 'id_type' => null, 'id_type2' => null]));

            // Si l'établissement existe déjà, on récupère son id, sinon on note qu'il faut l'insèrer
            if ($row = $reqGetEtab->fetch(PDO::FETCH_ASSOC)) {
                $etab = array_merge($etabFromArr, $row);

                if($etab['id'] === null) {
                    throw new EtablissementNotFoundException("Erreur impossible de récupérer l'établissement ayant le siren {$etab['siren']}");
                }

                $arrEtabs[$key] = $etab;
            } else {
                $etabsToInsert[] = $etabFromArr['siren'];
            }
        }
    }

    return [$arrEtabs, $etabsToInsert];
}

/**
 * Récupère les uai des établissements à insérer puis les insère
 *
 * @param array<string> $etabsToInsert Les siren des établissements à insérer
 *
 * @return array Le tableau des établissements mis à jour
 */
function insertMissingEtabs(PDO $pdo, array $etabsToInsert, array $arrEtabs, ?string $env, PDOStatement $reqInsertEtab): array {
    if (sizeof($etabsToInsert) === 0) {
        return $arrEtabs;
    }

    if ($env !== 'dev') {
        $url = "https://ent.recia.fr/paramuseretab/rest/v2/structures/structs/?ids=".implode(',', $etabsToInsert);
        $json = file_get_contents($url);
        $json_data = json_decode($json, true);
    }

    foreach ($etabsToInsert as $siren) {
        $uai = null;

        if ($env !== 'dev') {
            if (array_key_exists($siren, $json_data)) {
                $uai = $json_data[$siren]['code'];
            }
        } else {
            $uai = substr($siren, 0, 8);
        }

        if ($uai === null || $uai === ''){
            vlog("WARNING : Établissement uai non trouvé : {$siren} - {$arrEtabs[$siren]['name']}");
        }

        $arrEtabs[$siren]['uai'] = $uai;
        $etab = array_intersect_key($arrEtabs[$siren], ['name' => null, 'departement' => null, 'siren' => null, 'id_type' => null, 'id_type2' => null, 'uai' => null]);
        $reqInsertEtab->execute($etab);
        $arrEtabs[$siren]['id'] = $pdo->lastInsertId();

        if($arrEtabs[$siren]['id'] === null) {
            throw new EtablissementNotFoundException("Erreur impossible de récupérer l'établissement ayant le siren {$etab['siren']}");
        }
    }

    return $arrEtabs;
}

/**
 * Prépare les requêtes d'insertion des stats mensuelles par service et par établissement
 *
 * @return array{0: PDOStatement, 1: PDOStatement}
 */
function prepareStatsInsertStatements(PDO $pdo): array {
    $sql = "INSERT INTO stats_services (
        id_mois, id_etablissement, id_service,
        parent__au_plus_quatre_fois, parent__au_moins_cinq_fois, parent__total_sessions, parent__differents_users,
        eleve__au_plus_quatre_fois, eleve__au_moins_cinq_fois, eleve__total_sessions, eleve__differents_users,
        enseignant__au_plus_quatre_fois, enseignant__au_moins_cinq_fois, enseignant__total_sessions, enseignant__differents_users,
        perso_etab_non_ens__au_plus_quatre_fois, perso_etab_non_ens__au_moins_cinq_fois, perso_etab_non_ens__total_sessions, perso_etab_non_ens__differents_users,
        perso_collec__au_plus_quatre_fois, perso_collec__au_moins_cinq_fois, perso_collec__total_sessions, perso_collec__differents_users,
        tuteur_stage__au_plus_quatre_fois, tuteur_stage__au_moins_cinq_fois, tuteur_stage__total_sessions, tuteur_stage__differents_users,
        au_plus_quatre_fois, au_moins_cinq_fois, total_sessions, differents_users
    ) VALUES (
        ?, ?, ?,
        ?, ?, ?, ?,
        ?, ?, ?, ?,
        ?, ?, ?, ?,
        ?, ?, ?, ?,
        ?, ?, ?, ?,
        ?, ?, ?, ?,
        ?, ?, ?, ?
    )";
    $reqInsertService = $pdo->prepare($sql);

    if ($reqInsertService === false) {
        throw new QueryPreparationException("Erreur lors de la préparation de la requête sur le service");
    }

    $sql = "INSERT INTO stats_etabs (
        id_mois, id_etablissement,
        parent__total_pers, parent__total_pers_actives,
            parent__au_plus_quatre_fois, parent__au_moins_cinq_fois,
            parent__total_sessions, parent__differents_users, parent__tps_moyen_minutes,
        eleve__total_pers, eleve__total_pers_actives,
            eleve__au_plus_quatre_fois, eleve__au_moins_cinq_fois,
            eleve__total_sessions, eleve__differents_users, eleve__tps_moyen_minutes,
        enseignant__total_pers, enseignant__total_pers_actives,
            enseignant__au_plus_quatre_fois, enseignant__au_moins_cinq_fois,
            enseignant__total_sessions, enseignant__differents_users, enseignant__tps_moyen_minutes,
        perso_etab_non_ens__total_pers, perso_etab_non_ens__total_pers_actives,
            perso_etab_non_ens__au_plus_quatre_fois, perso_etab_non_ens__au_moins_cinq_fois,
            perso_etab_non_ens__total_sessions, perso_etab_non_ens__differents_users, perso_etab_non_ens__tps_moyen_minutes,
        perso_collec__total_pers, perso_collec__total_pers_actives,
            perso_collec__au_plus_quatre_fois, perso_collec__au_moins_cinq_fois,
            perso_collec__total_sessions, perso_collec__differents_users, perso_collec__tps_moyen_minutes,
        tuteur_stage__total_pers, tuteur_stage__total_pers_actives,
            tuteur_stage__au_plus_quatre_fois, tuteur_stage__au_moins_cinq_fois,
            tuteur_stage__total_sessions, tuteur_stage__differents_users, tuteur_stage__tps_moyen_minutes,
        total_pers_actives, au_plus_quatre_fois, au_moins_cinq_fois, total_sessions, differents_users, tps_moyen_minutes
    ) VALUES (
        ?, ?,
        ?, ?, ?, ?, ?, ?, ?,
        ?, ?, ?, ?, ?, ?, ?,
        ?, ?, ?, ?, ?, ?, ?,
        ?, ?, ?, ?, ?, ?, ?,
        ?, ?, ?, ?, ?, ?, ?,
        ?, ?, ?, ?, ?, ?, ?,
        ?, ?, ?, ?, ?, ?
    )";
    $reqInsertStatsEtab = $pdo->prepare($sql);

    if ($reqInsertStatsEtab === false) {
        throw new QueryPreparationException("Erreur lors de la préparation de la requête sur l'établissement");
    }

    return [$reqInsertService, $reqInsertStatsEtab];
}

/**
 * Import des données en bdd pour un établissement
 *
 * @param array  $arrIdServiceFromName Le cache de relation name => id
 * @param array  $etab                 L'établissement
 * @param string $f                    Le nom du fichier correspondant à l'établissement
 * @param string $idMois               L'identifiant du couple mois/annee
 * @param Object $reqInsertService     Une requête d'insertion préparée pour les donnée d'un service
 * @param Object $reqInsertEtab        Une requête d'insertion préparée pour les donnée de profils globaux
 */
function importDataEtab(array &$arrIdServiceFromName, $etab, $f, $idMois, &$reqInsertService, &$reqInsertEtab): void {
    $xml = simplexml_load_file($f);
    $profils = $xml->xpath('/Etablissement/ProfilsGlobaux/ProfilGlobal');
    $users = [];

    foreach ($profils as $profil) {
        $users[(string)$profil['name']] = $profil;
    }

    $etablissement = $xml->xpath('/Etablissement')[0];
    $reqInsertEtab->execute([$idMois, $etab['id'],
        $etab['users'][PARENT]->TotalPers, $users[PARENT]->TotalPersActives,
            $users[PARENT]->AuPlus4Fois, $users[PARENT]->AuMoins5Fois,
            $users[PARENT]->TotalSessions, $users[PARENT]->DifferentsUsers, $users[PARENT]->TpsMoyenMinutes,
        $etab['users'][ELEVE]->TotalPers, $users[ELEVE]->TotalPersActives,
            $users[ELEVE]->AuPlus4Fois, $users[ELEVE]->AuMoins5Fois,
            $users[ELEVE]->TotalSessions, $users[ELEVE]->DifferentsUsers, $users[ELEVE]->TpsMoyenMinutes,
        $etab['users'][ENSEIGNANT]->TotalPers, $users[ENSEIGNANT]->TotalPersActives,
            $users[ENSEIGNANT]->AuPlus4Fois, $users[ENSEIGNANT]->AuMoins5Fois,
            $users[ENSEIGNANT]->TotalSessions, $users[ENSEIGNANT]->DifferentsUsers, $users[ENSEIGNANT]->TpsMoyenMinutes,
        $etab['users'][PERS_NON_ENS]->TotalPers, $users[PERS_NON_ENS]->TotalPersActives,
            $users[PERS_NON_ENS]->AuPlus4Fois, $users[PERS_NON_ENS]->AuMoins5Fois,
            $users[PERS_NON_ENS]->TotalSessions, $users[PERS_NON_ENS]->DifferentsUsers, $users[PERS_NON_ENS]->TpsMoyenMinutes,
        $etab['users'][PERS_COL]->TotalPers, $users[PERS_COL]->TotalPersActives,
            $users[PERS_COL]->AuPlus4Fois, $users[PERS_COL]->AuMoins5Fois,
            $users[PERS_COL]->TotalSessions, $users[PERS_COL]->DifferentsUsers, $users[PERS_COL]->TpsMoyenMinutes,
        $etab['users'][TUTEUR]->TotalPers, $users[TUTEUR]->TotalPersActives,
            $users[TUTEUR]->AuPlus4Fois, $users[TUTEUR]->AuMoins5Fois,
            $users[TUTEUR]->TotalSessions, $users[TUTEUR]->DifferentsUsers, $users[TUTEUR]->TpsMoyenMinutes,
        $etablissement->TotalPersActives, $etablissement->AuPlus4Fois, $etablissement->AuMoins5Fois,
            $etablissement->TotalSessions, $etablissement->DifferentsUsers, $etablissement->TpsMoyenMinutes
    ]);

    $services = $xml->xpath('/Etablissement/Services/Service');

    foreach ($services as $service) {
        $idService = getIdServiceFromName($arrIdServiceFromName, $service['name']);
        $users = [];
        $profils = $service->xpath('Profils/Profil');


        foreach ($profils as $profil) {
            $users[(string)$profil['name']] = $profil;
        }

        $reqInsertService->execute([$idMois, $etab['id'], $idService,
            $users[PARENT]->AuPlus4Fois, $users[PARENT]->AuMoins5Fois,
                $users[PARENT]->TotalSessions, $users[PARENT]->DifferentsUsers,
            $users[ELEVE]->AuPlus4Fois, $users[ELEVE]->AuMoins5Fois,
                $users[ELEVE]->TotalSessions, $users[ELEVE]->DifferentsUsers,
            $users[ENSEIGNANT]->AuPlus4Fois, $users[ENSEIGNANT]->AuMoins5Fois,
                $users[ENSEIGNANT]->TotalSessions, $users[ENSEIGNANT]->DifferentsUsers,
            $users[PERS_NON_ENS]->AuPlus4Fois, $users[PERS_NON_ENS]->AuMoins5Fois,
                $users[PERS_NON_ENS]->TotalSessions, $users[PERS_NON_ENS]->DifferentsUsers,
            $users[PERS_COL]->AuPlus4Fois, $users[PERS_COL]->AuMoins5Fois,
                $users[PERS_COL]->TotalSessions, $users[PERS_COL]->DifferentsUsers,
            $users[TUTEUR]->AuPlus4Fois, $users[TUTEUR]->AuMoins5Fois,
                $users[TUTEUR]->TotalSessions, $users[TUTEUR]->DifferentsUsers,
            $service->AuPlus4Fois, $service->AuMoins5Fois, $service->TotalSessions, $service->DifferentsUsers
        ]);
    }
}

/**
 * Génère la liste de tous les services
 *
 * @return array Le tableau des services
 */
function loadServices(): array {
    $pdo = DB::getPdo();
    $req = $pdo->prepare("SELECT id, nom FROM services");
    $req->execute();
    $arrIdServiceFromName = [];

    while ($row = $req->fetch(PDO::FETCH_ASSOC)) {
        $arrIdServiceFromName[$row['nom']] = intval($row['id']);
    }

    return $arrIdServiceFromName;
}

/**
 * Génère la liste de tous les types
 *
 * @return array Le tableau des types
 */
function loadTypes(): array {
    $pdo = DB::getPdo();
    $req = $pdo->prepare("SELECT id, nom FROM types");
    $req->execute();
    $arrTypes = [];

    while ($row = $req->fetch(PDO::FETCH_ASSOC)) {
        $arrTypes[intval($row['id'])] = $row['nom'];
    }

    return $arrTypes;
}

/**
 * Génère la liste de tous les types2
 *
 * @return array Le tableau des types2
 */
function loadTypes2(): array {
    $pdo = DB::getPdo();
    $req = $pdo->prepare("SELECT id, nom FROM types2");
    $req->execute();
    $arrTypes = [];

    while ($row = $req->fetch(PDO::FETCH_ASSOC)) {
        $arrTypes[intval($row['id'])] = $row['nom'];
    }

    return $arrTypes;
}

/**
 * Récupère l'identifiant d'un service a partir de son nom
 *
 * @param array  $arrIdServiceFromName Le cache de relation name => id
 * @param string $serviceName          Le nom du service
 *
 * @return int L'identifiant du service
 */
function getIdServiceFromName(array &$arrIdServiceFromName, string $serviceName): int {
    $pdo = DB::getPdo();

    if (array_key_exists($serviceName, $arrIdServiceFromName)) {
        return $arrIdServiceFromName[$serviceName];
    }

    $req = $pdo->prepare("SELECT id FROM services WHERE nom = :nom");
    $req->execute(['nom' => $serviceName]);

    if ($row = $req->fetch(PDO::FETCH_ASSOC)) {
        $idService = $row['id'];
    } else {

    }

    if ($row) {
        $idService = $row['id'];
    } else {
        $req = $pdo->prepare("INSERT INTO services (nom) VALUES (:nom)");
        $req->execute(['nom' => $serviceName]);
        $idService = $pdo->lastInsertId();
    }

    $arrIdServiceFromName[$serviceName] = intval($idService);

    return $idService;
}

/**
 * Affichage dans la console
 *
 * @param string $s Le message à afficher
 */
function vlog(string $s): void {
    echo $s."\n";
}
