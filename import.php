<?php

use App\Config;
use App\Exception\InvalidImportPathException;

require_once 'vendor/autoload.php';
require_once 'include/import-functions.php';

function main(): void {
    try {
        $config = Config::getInstance();

        $options = getopt('d:c:vy');
        
        $date = $options['d'] ?? null;
        $chemin = $options['c'] ?? $config->get('importDir');
        $verbose = isset($options['v']);
        $yesterday = isset($options['y']);
        $folder = date('Y/m');
        $path = '';
        
        if ($date !== null) {
            $folder = $date;
        } elseif ($yesterday) {
            $folder = date('Y/m', time() - 24*60*60);
        }
        
        if ($chemin !== null) {
            if (!is_dir($chemin)) {
                throw new InvalidImportPathException("Le chemin précisé n'existe pas");
            }
        
            $path = is_dir($chemin) ? $chemin : $path;
        
            if (!str_ends_with($path, '/')) {
                $path .= '/';
            }
        }
        
        if ($path === '/') {
            $path = '';
        }
        
        if(!is_dir($path . $folder)) {
            throw new InvalidImportPathException("Le dossier n'existe pas {$path}{$folder}");
        }
        
        vlog("Démarrage de l'import");
        importDataEtabs($path.$folder, $verbose, $config->get('env'));
        vlog("Fin de l'import");
        
    } catch (PDOException $e) {
        die("Erreur PDO : ".$e->getMessage());
    } catch (Exception $e) {
        die("Erreur : ".$e->getMessage()."\n");
    }
}

main();