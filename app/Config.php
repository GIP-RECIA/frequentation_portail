<?php

namespace App;

use App\Contract\ConfigInterface;

/**
 * Permet de récupérer la configuration
 */
class Config implements ConfigInterface {
    private $settings = [];
    private static $instance; // L'attribut qui stockera l'instance unique

    /**
     * La méthode statique qui permet d'instancier ou de récupérer l'instance unique
     **/
    public static function getInstance() {
        self::$instance ??= new Config();

        return self::$instance;
    }

    /**
     * Le constructeur avec sa logique est privé pour empêcher l'instanciation en dehors de la classe
     **/
    private function __construct() {
        $this->settings = require_once('./include/config.php');
    }

    /**
     *  Permet d'obtenir la valeur de la configuration
     *
     *  @param string $key1 clé à récupérer
     *  @param string $key2 sous clé optionnelle à récupérer
     *
     *  @return mixed
     **/
    public function get(string $key1, ?string $key2 = null): mixed {
        if (!isset($this->settings[$key1])) {
            return null;
        }

        if ($key2 !== null) {
            if (!isset($this->settings[$key1][$key2])) {
                return null;
            }

            return $this->settings[$key1][$key2];
        }
        
        return $this->settings[$key1];
    }
}
