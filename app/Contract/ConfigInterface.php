<?php

namespace App\Contract;

interface ConfigInterface {
    /**
     * Permet d'obtenir la valeur de la configuration
     *
     * @param string $key1 clé à récupérer
     * @param string $key2 sous clé optionnelle à récupérer
     */
    public function get(string $key1, ?string $key2 = null): mixed;
}
