<?php

require_once 'vendor/autoload.php';
require_once 'include/web-functions.php';

use App\Cas;
use App\EtabFilters;
use App\SessionCachedDroitsUtilisateur;
use App\Exception\InvalidRequestException;

const VIEW_SERVICES = "services";
const VIEW_ETABS = "etabs";

function main(): void {
    try {
        $cas = Cas::getInstance();
        $cas->init();

        $mois = $_POST["mois"] ?? null;
        $serviceId = $_POST["serviceId"] ?? null;
        $departement = [];
        $etabType = [];
        $etabType2 = [];

        if (isset($_POST["departement"])) {
            $departement = array_map(intval(...), $_POST["departement"]);
        }

        if (isset($_POST["etabType"])) {
            $etabType = array_map(intval(...), $_POST["etabType"]);
        }

        if (isset($_POST["etabType2"])) {
            $etabType2 = array_map(intval(...), $_POST["etabType2"]);
        }

        if(!is_numeric($mois)) {
            throw new InvalidRequestException('donnée de mois invalide');
        }

        if(!is_numeric($serviceId)) {
            throw new InvalidRequestException('donnée de service invalide');
        }
        
        $mois = intval($mois);
        $serviceId = intval($serviceId);
        $droitsUtilisateur = SessionCachedDroitsUtilisateur::createDefault();
        $etabFilters = new EtabFilters($departement, $etabType, $etabType2);
        $templateDate = ['table' => getTopData($droitsUtilisateur, $serviceId, $mois, $etabFilters)];
        echo renderTwig('top.html.twig', $templateDate);
    } catch (Exception $e) {
        showException($e);
    }
}

main();
