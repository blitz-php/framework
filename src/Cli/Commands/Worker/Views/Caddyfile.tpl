# BlitzPHP - Configuration du mode Worker FrankenPHP
#
# Ce Caddyfile configure FrankenPHP pour exécuter BlitzPHP en mode worker.
# Ajustez les paramètres selon les ressources de votre serveur et les besoins de l'application.
#
# Démarrage : frankenphp run

{
    # Configuration FrankenPHP worker
    frankenphp {
        worker {
            # Chemin vers le point d'entrée du worker
            file public/frankenphp-worker.php

            # Nombre de workers (par défaut : 2x le nombre de cœurs CPU)
            # Ajustez selon la capacité de votre serveur
            # num 16

            # Surveillance des modifications PHP (développement uniquement)
            watch app/**/*.php
            watch vendor/**/*.php
            watch .env
        }
    }

    # Désactiver l'API d'administration (recommandé en production)
    admin off
}

# Configuration du serveur HTTP
:8080 {
    # Racine documentaire
    root * public

    # Activer la compression
    encode zstd br gzip

    # Acheminer toutes les requêtes PHP via le worker
    php_server {
        try_files {path} frankenphp-worker.php
    }

    # Servir les fichiers statiques
    file_server
}
