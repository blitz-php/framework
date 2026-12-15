<?php

use Psr\Log\LogLevel;

/**
 * ------------------------------------------------- -------------------------
 * Configuration des log
 * ------------------------------------------------- -------------------------
 *
 * Ce fichier vous permet de definir comment votre application doit traiter les log
 */
return [
    /**
     * Nom du canal des log
     *
     * @var string
     */
    'name' => config('app.name', 'Application'),

    /**
     * ------------------------------------------------- -------------------------
     * Format de date pour les journaux
     * ------------------------------------------------- -------------------------
     *
     * Chaque élément enregistré a une date associée. Vous pouvez utiliser la date PHP
     * codes pour définir votre propre format de date
     *
     * @var string
     */
    'date_format' => 'Y-m-d H:i:s',

    'context' => [
        /**
         * --------------------------------------------------------------------------
         * Journaliser le contexte global
         * --------------------------------------------------------------------------
         *
         * Vous pouvez activer ou désactiver la journalisation des données du contexte global,
         * provenant de la classe `BlitzPHP\Context\Context`.
         * Ces données sont automatiquement incluses dans les journaux et peuvent être définies
         * via la méthode `add()` (ou `set()`) de la classe Context. C'est utile pour inclure des informations
         * supplémentaires dans vos journaux, comme les identifiants d'utilisateur, de requête, etc.
         *
         * **REMARQUE :** Cela **N'INCLUT PAS** les données marquées comme cachées via la méthode
         * `addHidden()` (ou `setHidden()`) de la classe Context.
         *
         * @var bool
         */
        'log_global' => false,

        /**
         * --------------------------------------------------------------------------
         * Journaliser les données de contexte par appel
         * --------------------------------------------------------------------------
         *
         * Lorsqu'elle est activée, les clés de contexte non utilisées comme variables de substitution
         * dans le message sont transmises aux gestionnaires sous forme de données structurées.
         * Conformément à PSR-3, toute instance de `Throwable` dans la clé `exception` est
         * automatiquement normalisée en représentation tableau.
         *
         * @var bool
         */
        'log_context' => false,

        /**
         * --------------------------------------------------------------------------
         * Inclure la trace de pile pour les Throwable dans le contexte
         * --------------------------------------------------------------------------
         *
         * Lorsqu'elle est activée, la trace de pile (stack trace) est incluse lors de la
         * normalisation d'un `Throwable` dans la clé de contexte `exception`.
         * Pertinent uniquement lorsque `log_context` vaut `true`.
         *
         * @var bool
         */
        'log_trace' => false,

        /**
         * --------------------------------------------------------------------------
         * Conserver les clés de contexte utilisées comme variables de substitution
         * --------------------------------------------------------------------------
         *
         * Par défaut, les clés de contexte interpolées dans le message via `{placeholder}` sont
         * supprimées avant de transmettre le contexte aux gestionnaires, car leurs valeurs figurent
         * déjà dans le texte du message. Définissez à `true` pour les conserver également comme
         * données structurées.
         *
         * Pertinent uniquement lorsque `log_context` vaut `true`.
         *
         * @var bool
         */
        'log_used_keys' => false,
    ],
    
    /**
     * ------------------------------------------------- -------------------------
     * Processeurs de logs
     * ------------------------------------------------- -------------------------
     *
     * Les processeurs permettent d'ajouter des données supplémentaires pour tous les enregistrements.
     *
     * @var list<string>
     */
    'processors' => [
        /**
         * Ajoute l'URI de la requête actuelle, la méthode de requête et l'IP du client à un enregistrement de journal.
         */
        'web',
        /**
         * Ajoute la ligne/le fichier/la classe/la méthode à l'origine de l'appel de journal.
         */
        'introspection',
        /**
         * Ajoute le nom d'hôte actuel à un enregistrement de journal.
         */
        'hostname',
        /**
         * Ajoute l'ID de processus à un enregistrement de journal.
         */
        // 'process_id',
        /**
         * Ajoute un identifiant unique à un enregistrement de journal.
         */
        // 'uid',
        /**
         * Ajoute l'utilisation actuelle de la mémoire à un enregistrement de journal.
         */
        // 'memory_usage',
        /**
         * Traite le message d'un enregistrement de journal conformément aux règles PSR-3, en le remplaçant {foo} par la valeur de $context['foo']
         */
        'psr',
    ],

    /**
     * ------------------------------------------------- -------------------------
     * Gestionnaires de journaux
     * ------------------------------------------------- -------------------------
     *
     * Le système de journalisation prend en charge plusieurs actions à entreprendre lorsque quelque chose
     * est enregistré. Cela se fait en autorisant plusieurs gestionnaires, des classes spéciales
     * conçu pour écrire le journal vers les destinations choisies, que ce soit
     * un fichier sur le getServer, un service basé sur le cloud, ou même prendre des mesures telles
     * en envoyant un e-mail à l'équipe de développement.
     *
     * Chaque gestionnaire est défini par le nom de ce gestionaire.
     *
     * La valeur de chaque clé est un tableau d'éléments de configuration qui sont envoyés
     * au constructeur de chaque gestionnaire. Le seul élément de configuration requis
     * est l'élément 'handles', qui doit être un tableau de niveaux de log entiers.
     * Ceci est plus facilement géré en utilisant les constantes définies dans le
     * Classe `Psr\Log\LogLevel`.
     *
     * Les gestionnaires sont exécutés dans l'ordre défini dans ce tableau, en commençant par
     * le gestionnaire en haut et en continuant vers le bas.
     */
    'handlers' => [
        // ------------------ ENREGISTREMENT ------------------------

        /*
         * --------------------------------------------------------------------
         * Enregistre les logs dans les fichiers
         * --------------------------------------------------------------------
         */
        'file' => [
            /**
             * Le niveau de journalisation que ce gestionnaire gérera.
             *
             * Enregistrera un log uniquement si son niveau est inférieur ou égal à ce niveau
             *
             * @var string
             */
            'level' => on_prod() ? LogLevel::ERROR : LogLevel::DEBUG,

            /**
             * L'extension de nom de fichier par défaut pour les fichiers journaux.
             * Une extension de 'php' permet de protéger les fichiers journaux via basic
             * scripting, lorsqu'ils doivent être stockés dans un répertoire accessible au public.
             *
             * Remarque : si vous le laissez vide, la valeur par défaut sera '.log'.
             *
             * @var string
             */
            'extension' => '.log',

            /**
             * Les autorisations du système de fichiers à appliquer sur les fichiers journaux nouvellement créés.
             *
             * @var int
             */
            'permissions' => 0644,

            /**
             * Chemin du répertoire de journalisation
             *
             * Par défaut, les journaux sont écrits dans STORAGE_PATH . 'logs/'
             * Spécifiez une destination différente ici, si vous le souhaitez.
             *
             * @var string
             */
            'path' => LOG_PATH,

            /**
             * Le format d'ecriture des journaux
             *
             * Les valeurs admissible sont:
             *  - json : Encode un enregistrement de journal en json.
             *  - line : Formate un enregistrement de journal en une chaîne d'une ligne.
             *  - normalizer: Normalise les objets/ressources en chaînes afin qu'un enregistrement puisse facilement être sérialisé/encodé.
             *  - scalar: Utilisé pour formater les enregistrements de journal dans un tableau associatif de valeurs scalaires.
             *
             * @var string
             */
            'format' => 'line',

            /**
             * Specifie si on veut un fichier journal par jour
             *
             * @var bool
             */
            'dayly_rotation' => true,

            /**
             * Le nombre maximal de fichiers à conserver (0 signifie illimité)
             * Utilisé uniquement si l'option `dayly_rotation` vaut `true`
             *
             * @var int
             */
            'max_files' => 30,
        ],

        /*
         * --------------------------------------------------------------------
         * Enregistre les logs dans les fichiers
         * --------------------------------------------------------------------
         */
        // 'error' => [
        //     /**
        //      * @var string
        //      */
        //     'level' => \Psr\Log\LogLevel::DEBUG,

        //     /**
        //      * Indique où l'erreur doit aller.
        //      *
        //      * - 0 : Système
        //      * - 4 : SAPI
        //      *
        //      * @var int (0 | 4)
        //      */
        //     'type' => 0,

        //      /**
        //      * Le format d'ecriture des journaux
        //      *
        //      * Les valeurs admissible sont:
        //      *  - json : Encode un enregistrement de journal en json.
        //      *  - line : Formate un enregistrement de journal en une chaîne d'une ligne.
        //      *
        //      * @var string
        //      */
        //     'format' => 'line',
        // ],

        // ------------------ NOTIFICATION ------------------------

        /*
         * --------------------------------------------------------------------
         * Envoi les log par mails
         * --------------------------------------------------------------------
         */
        // 'email' => [
        //     /**
        //      * Le niveau de journalisation que ce gestionnaire gérera.
        //      *
        //      * Enregistrera un log uniquement si son niveau est inférieur ou égal à ce niveau
        //      *
        //      * @var string
        //      */
        //      'level' => \Psr\Log\LogLevel::CRITICAL,

        //     /**
        //      * L'email qui recevera le rapport d'erreur
        //      *
        //      * @var string|array
        //      * @required
        //      */
        //     'to' => '',

        //     /**
        //      * L'emetteur de l'email
        //      *
        //      * @var string
        //      * @required
        //      */
        //     'from' => '',

        //     /**
        //      * L'objet de l'email envoyé
        //      *
        //      * @var string
        //      * @required
        //      */
        //     'subject' => '',

        //     /**
        //      * Le format d'ecriture des journaux
        //      *
        //      * Les valeurs admissible sont:
        //      *  - html : Utilisé pour formater les enregistrements de journal dans un tableau html lisible par l'homme, principalement adapté aux e-mails.
        //      *  - json : Encode un enregistrement de journal en json.
        //      *  - line : Formate un enregistrement de journal en une chaîne d'une ligne.
        //      *
        //      * @var string
        //      */
        //     'format' => 'line',
        // ],

        /*
         * --------------------------------------------------------------------
         * Envoi les log par telegram
         * --------------------------------------------------------------------
         */
        // 'telegram' => [
        //     /**
        //      * Le niveau de journalisation que ce gestionnaire gérera.
        //      *
        //      * Enregistrera un log uniquement si son niveau est inférieur ou égal à ce niveau
        //      *
        //      * @var string
        //      */
        //     'level' => \Psr\Log\LogLevel::CRITICAL,

        //     /**
        //      * Jeton d'accès au bot Telegram fourni par BotFather
        //      *
        //      * Créez un bot de Telegram avec https://telegram.me/BotFather
        //      *
        //      * @var string
        //      * @required
        //      */
        //     'api_key' => '',

        //     /**
        //      * Nom du canal de Telegram
        //      *
        //      * @var string
        //      * @required
        //      */
        //     'channel' => '',

        //      /**
        //      * @var string
        //      */
        //     'format' => 'line',
        // ],

        // ------------------ DEBOGAGE ------------------------

        /*
         * --------------------------------------------------------------------
         * Envoi les log dans la console Chrome pour le débogage
         *
         * Nécessite l'extension ChromeLogger installée dans votre navigateur.
         * --------------------------------------------------------------------
         */
        // 'chrome' => [
        //     /**
        //      * Le niveau de journalisation que ce gestionnaire gérera.
        //      *
        //      * Enregistrera un log uniquement si son niveau est inférieur ou égal à ce niveau
        //      *
        //      * @var string
        //      */
        //     'level' => \Psr\Log\LogLevel::DEBUG,

        //       /**
        //        * @var string
        //        */
        //       'format' => 'line',
        // ],

        /*
         * --------------------------------------------------------------------
         * Envoi les log dans la console Firebug pour le débogage
         *
         * Nécessite l'extension Firebug installée dans votre navigateur.
         * --------------------------------------------------------------------
         */
        // 'firebug' => [],

        /*
         * --------------------------------------------------------------------
         * Envoi les log dans la console du navigareur pour le débogage
         * --------------------------------------------------------------------
         */
        // 'browser' => [],
    ],
];
