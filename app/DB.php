<?php

namespace App;

use PDO;
use App\Config;

/**
 * Permet de récupérer la connexion vers la db
 */
class DB {
    private static ?PDO $pdo = null;

    /**
     * Le constructeur avec sa logique est privé pour empêcher l'instanciation en dehors de la classe
     **/
    private function __construct() {}

    /**
     * Destructeur
     */
    public function __destruct() {
        self::$pdo = null;
    }

    /**
     *  Permet d'obtenir l'objet PDO
     *
     *  @return PDO L'objet pdo pour se connecter à la db
     **/
    public static function getPdo(): PDO {
        if (self::$pdo === null) {
            $conf = (Config::getInstance())->get('db');
            self::$pdo = new PDO(
                "mysql:host={$conf['host']};port={$conf['port']};dbname={$conf['dbName']};charset=utf8",
                $conf['user'],
                $conf['password']
            );
            self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        }

        return self::$pdo;
    }

    /**
     * Génère une clause in pour une requête préparé
     *
     * @param string $field     Le nom du champ sur lequel se fait le in
     * @param array  $arrayElem Le tableau des éléments du in
     *
     * @return string La clause in sous forme de string paramétré
     */
    public static function generateInClause(string $field, array $arrayElem): string {
        return "{$field} IN (".str_repeat('?,', count($arrayElem) - 1) . "?)";
    }
    
    /**
     * Génère une clause in pour une requête préparé
     *
     * @param string $field     Le nom du champ sur lequel se fait le in
     * @param array  $arrayElem Le tableau des éléments du in
     * @param string $prefix    Le prefix du paramètre
     *
     * @return array En 0 la clause in sous forme de string paramétré et en 1 les arguments
     */
    public static function generateInClauseAndArgs(string $field, array $arrayElem, string $prefix = "p"): array {
        $res = "{$field} IN (";
        $first = true;
        $cpt = 0;
        $args = [];
    
        foreach($arrayElem as $elem) {
            if ($first) {
                $first = false;
            } else {
                $res .= ", ";
            }
    
            $key = $prefix.$cpt;
            $res .= ":{$key}";
            $cpt++;
            $args[$key] = $elem;
        }
    
        return [$res.")", $args];
    }

    /**
     * Génère les clauses IN pour un EtabFilters (departement/type/type2), sur
     * un préfixe de colonne donné (ex: "e" ou "%alias%")
     *
     * @return array{0: array<string>, 1: array} Les fragments de clause WHERE (sans "AND"), et leurs arguments
     */
    public static function generateEtabFiltersClauses(?EtabFilters $etabFilters, string $columnPrefix): array {
        $where = [];
        $args = [];

        if ($etabFilters?->hasDepartement()) {
            $res = self::generateInClauseAndArgs("{$columnPrefix}.departement", $etabFilters->departement, "dep");
            $where[] = $res[0];
            $args = array_merge($args, $res[1]);
        }

        if ($etabFilters?->hasEtabType()) {
            $res = self::generateInClauseAndArgs("{$columnPrefix}.id_type", $etabFilters->etabType, "et1");
            $where[] = $res[0];
            $args = array_merge($args, $res[1]);
        }

        if ($etabFilters?->hasEtabType2()) {
            $res = self::generateInClauseAndArgs("{$columnPrefix}.id_type2", $etabFilters->etabType2, "et2");
            $where[] = $res[0];
            $args = array_merge($args, $res[1]);
        }

        return [$where, $args];
    }
}
