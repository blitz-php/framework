<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Cache\Cache;
use BlitzPHP\Cli\Console\Console;
use BlitzPHP\Config\Config;
use BlitzPHP\Container\Container;
use BlitzPHP\Container\Services;
use BlitzPHP\Context\Context;
use BlitzPHP\Contracts\Http\StatusCode;
use BlitzPHP\Contracts\Lock\LockInterface;
use BlitzPHP\Contracts\Session\CookieInterface;
use BlitzPHP\Contracts\Session\CookieManagerInterface;
use BlitzPHP\Controllers\BaseController;
use BlitzPHP\Debug\Logger;
use BlitzPHP\Debug\Timer;
use BlitzPHP\Defer\DeferredCallback;
use BlitzPHP\Defer\DeferredCallbackCollection;
use BlitzPHP\Exceptions\PageNotFoundException;
use BlitzPHP\Exceptions\RedirectException;
use BlitzPHP\Http\Redirection;
use BlitzPHP\Http\Request;
use BlitzPHP\Http\Response;
use BlitzPHP\Http\ServerRequest;
use BlitzPHP\Loader\Load;
use BlitzPHP\Lock\LockManager;
use BlitzPHP\Pipeline\Pipeline;
use BlitzPHP\Session\Store;
use BlitzPHP\Utilities\Helpers;
use BlitzPHP\Utilities\Invade\Invader;
use BlitzPHP\Utilities\Invade\StaticInvader;
use BlitzPHP\Utilities\Iterable\Collection;
use BlitzPHP\View\Components\Slot;
use BlitzPHP\View\View;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;

// ================================= FONCTIONS UTIILITAIRES ESSENTIELLES ================================= //

if (! function_exists('env')) {
    /**
     * Obtient une variable d'environnement à partir des sources disponibles et fournit une émulation
     * pour les variables d'environnement non prises en charge ou incohérentes
     *
     * @param string     $key     Nom de la variable d'environnement
     * @param mixed|null $default
     *
     * @return string Paramétrage des variables d'environnement.
     */
    function env(string $key, $default = null)
    {
        if (is_string($value = Helpers::env($key, $default)) && trim($value) === '') {
            $value = $default;
        }

        return $value;
    }
}

if (! function_exists('helper')) {
    /**
     * Charge un fichier d'aide en mémoire. Prend en charge les assistants d'espace de noms,
     * à la fois dans et hors du répertoire 'helpers' d'un répertoire à espace de noms.
     *
     * Chargera TOUS les helpers du nom correspondant, dans l'ordre suivant :
     *   1. app/Helpers
     *   2. {namespace}/Helpers
     *   3. system/Helpers
     */
    function helper(array|string $filenames): void
    {
        Load::helper($filenames);
    }
}

if (! function_exists('service')) {
    /**
     * Permet un accès plus propre au fichier de configuration des services.
     * Renvoie toujours une instance SHARED de la classe, donc l'appel de la fonction plusieurs fois renvera toujours la même instance.
     *
     * Ceux-ci sont égaux :
     *  - $cache = service('cache')
     *  - $cache = \BlitzPHP\Container\Services::cache();
     *
     * @template T
     *
     * @param string|class-string<T> $name
     *
     * @return object|T
     */
    function service(string $name, ...$params)
    {
        return Services::$name(...$params);
    }
}

if (! function_exists('single_service')) {
    /**
     * Autoriser l'accès propre à un service.
     * Renvoie toujours une nouvelle instance de la classe.
     *
     * @template T
     *
     * @param string|class-string<T> $name
     *
     * @return object|T
     */
    function single_service(string $name, ...$params)
    {
        // Assurez-vous qu'il ne s'agit PAS d'une instance partagée
        $params[] = false;

        return service($name, ...$params);
    }
}

if (! function_exists('context')) {
    /**
     * Récupère ou modifie le contexte d'exécution courant.
     *
     * - Sans argument : retourne l'instance partagée de {@see Context}.
     * - Avec une chaîne : retourne la valeur associée (ou `$default` si absente).
     * - Avec un tableau : ajoute les paires clé/valeur au contexte public et retourne l'instance.
     *
     * @param array<string, mixed>|string|null $key
     *
     * @return ($key is string ? mixed : Context)
     */
    function context(array|string|null $key = null, mixed $default = null): mixed
    {
        /** @var Context $context */
        $context = service('context');

        if ($key === null) {
            return $context;
        }

        if (is_array($key)) {
            return $context->add($key);
        }

        return $context->get($key, $default);
    }
}

if (! function_exists('command')) {
    /**
     * Exécute une seule commande.
     * Entrée attendue dans une seule chaîne comme celle qui serait utilisée sur la ligne de commande elle-même :
     *
     *  > command('migrate:create SomeMigration');
     *
     * @see https://github.com/codeigniter4/CodeIgniter4/blob/b56c85c9d09fd3b34893220b2221ed27f8d508e6/system/Common.php#L133
     *
     * @return false|string
     */
    function command(string $command)
    {
        ob_start();

        service(Console::class)->callRaw($command);

        return ob_get_clean();
    }
}

if (! function_exists('config')) {
    /**
     * GET/SET App config
     *
     * @param mixed|null $default
     *
     * @return Config|mixed|void
     */
    function config(array|string|null $key = null, $default = null)
    {
        /** @var Config */
        $config = service('config');

        if (null === $key) {
            return $config;
        }

        if (is_string($key)) {
            return $config->get($key, $default);
        }

        foreach ($key as $k => $v) {
            if (is_string($k)) {
                $config->set($k, $v);
            }
        }

        return null;
    }
}

if (! function_exists('container')) {
    /**
     * Récupère une instance du conteneur de dépendances
     *
     * Si aucune clé n'est fournie, retourne l'instance du conteneur.
     * Si une clé est fournie, retourne l'instance correspondante depuis le conteneur.
     *
     * @template T
     *
     * @param string|class-string<T>|null $key La clé ou le nom de classe à récupérer depuis le conteneur
     *
     * @return Container|T L'instance du conteneur ou l'instance demandée
     */
    function container(?string $key = null)
    {
        /** @var Container */
        $container = service('container');

        if ($key === null) {
            return $container;
        }

        return $container->get($key);
    }
}

if (! function_exists('controller')) {
    /**
     * Charge et initialise une instance de contrôleur
     *
     * Cette fonction permet de charger un contrôleur en utilisant le conteneur de services,
     * puis de l'initialiser avec les dépendances requises (requête, réponse, logger).
     *
     * @template TController of BaseController
     *
     * @param class-string<TController> $controller Le nom complet de la classe du contrôleur
     * @param ServerRequestInterface|null $request L'instance de requête (null pour utiliser la requête globale)
     * @param ResponseInterface|null $response L'instance de réponse (null pour utiliser la réponse globale)
     * @param LoggerInterface|null $logger L'instance de logger (null pour utiliser le logger global)
     *
     * @return TController L'instance du contrôleur initialisée
     *
     * @throws InvalidArgumentException Si la classe n'existe pas ou n'est pas une sous-classe de BaseController
     */
    function controller(string $controller, ?ServerRequestInterface $request = null, ?ResponseInterface $response = null, ?LoggerInterface $logger = null): BaseController
    {
        if (!class_exists($controller) || !is_a($controller, BaseController::class, true)) {
            throw new InvalidArgumentException(sprintf('La classe contrôleur doit être une sous classe de %s', BaseController::class));
        }

        /** @var BaseController $instance */
        $instance = service($controller);

        $request ??= request();
        $response ??= response();
        $logger ??= logger();

        $instance->initialize($request, $response, $logger);

        return $instance;
    }
}

if (! function_exists('logger')) {
    /**
     * Une méthode de commodité pour les événements de journalisation via le système Log.
     *
     * Les niveaux de journal autorisés sont :
     *  - emergency
     *  - alert
     *  - critical
     *  - error
     *  - warning
     *  - notice
     *  - info
     *  - debug
     *
     * @param int|string $level
     *
     * @return Logger|void
     */
    function logger($level = null, ?string $message = null, array $context = [])
    {
        /** @var Logger */
        $logger = service('logger');

        if (empty($level) || $message === null) {
            return $logger;
        }

        $logger->log($level, $message, $context);
    }
}

if (! function_exists('cache')) {
    /**
     * Une méthode pratique qui donne accès au cache
     * objet. Si aucun paramètre n'est fourni, renverra l'objet,
     * sinon, tentera de renvoyer la valeur mise en cache.
     *
     * Exemples:
     *    cache()->set('foo', 'bar'); ou cache('foo', 'bar');
     *    $foo = cache('bar');
     *
     * @param mixed|null $value
     *
     * @return bool|Cache|mixed
     */
    function cache(?string $key = null, $value = null)
    {
        /** @var Cache */
        $cache = service('cache');

        if ($key === null) {
            return $cache;
        }

        if (empty($value)) {
            return $cache->get($key);
        }

        return $cache->set($key, $value);
    }
}

if (! function_exists('lock')) {
    /**
     * Accède au gestionnaire de verrous atomiques ou crée directement un verrou nommé.
     *
     * - Sans argument : retourne l'instance partagée de {@see LockManager}.
     * - Avec un nom : retourne une instance {@see LockInterface} prête à être acquise.
     *
     * Exemples :
     *    lock('paiement:123', 10)->get(fn () => ...);
     *    lock()->withoutOverlapping('cron:sync', fn () => ...);
     *
     * @return ($name is null ? LockManager : LockInterface)
     */
    function lock(?string $name = null, int $seconds = 0, ?string $owner = null): LockInterface|LockManager
    {
        /** @var LockManager $manager */
        $manager = service('lock');

        if ($name === null) {
            return $manager;
        }

        return $manager->lock($name, $seconds, $owner);
    }
}

if (! function_exists('cookie')) {
    /**
     * Une méthode pratique qui donne accès à l'objet cookie.
     * Si aucun paramètre n'est fourni, renverra l'objet,
     * sinon, tentera de renvoyer la valeur du cookie.
     *
     * Exemples:
     *    cookie()->make('foo', 'bar'); ou cookie('foo', 'bar');
     *    $foo = cookie('bar')
     *
     * @return CookieInterface|CookieManagerInterface|null
     */
    function cookie(?string $name = null, array|string|null $value = null, int $minutes = 0, array $options = [])
    {
        /** @var CookieManagerInterface */
        $cookie = service('cookie');

        if (null === $name) {
            return $cookie;
        }

        if (null === $value) {
            return $cookie->get($name);
        }

        return $cookie->make($name, $value, $minutes, $options);
    }
}

if (! function_exists('request')) {
    /**
     * Récupère l'instance de la requête HTTP courante
     *
     * @return Request L'instance de la requête
     */
    function request(): Request
    {
        return service('request');
    }
}

if (! function_exists('response')) {
    /**
     * Récupère l'instance de la réponse HTTP courante
     *
     * @return Response L'instance de la réponse
     */
    function response(): Response
    {
        return service('response');
    }
}

if (! function_exists('session')) {
    /**
     * Une méthode pratique pour accéder à l'instance de session, ou un élément qui a été défini dans la session.
     *
     * Exemples:
     *    session()->set('foo', 'bar');
     *    $foo = session('bar');
     *
     * @return array|bool|float|int|object|Store|string|null
     */
    function session(?string $val = null)
    {
        /** @var Store */
        $session = service('session');

        // Vous retournez un seul element ?
        if (is_string($val)) {
            return $session->get($val);
        }

        return $session;
    }
}

if (! function_exists('show404')) {
    /**
     * Affiche une page 404 introuvable dans le navigateur
     *
     * Cette fonction lance une exception PageNotFoundException qui sera capturée
     * par le framework pour afficher une page d'erreur 404.
     *
     * @param string $message Le message d'erreur à afficher
     * @param string $heading Le titre de la page d'erreur (déprécié, non utilisé)
     * @param array $params Paramètres additionnels (déprécié, non utilisé)
     *
     * @return never Cette fonction ne retourne jamais, elle lance toujours une exception
     *
     * @throws PageNotFoundException Toujours lancée par cette fonction
     */
    function show404(string $message = 'The page you requested was not found.', string $heading = 'Page Not Found', array $params = []): never
    {
        throw PageNotFoundException::pageNotFound($message);
    }
}

// =========================== FONCTIONS DE PREVENTION D'ATTAQUE =========================== //

if (! function_exists('esc')) {
    /**
     * Effectue un simple échappement automatique des données pour des raisons de sécurité.
     * Pourrait envisager de rendre cela plus complexe à une date ultérieure.
     *
     * Si $data est une chaîne, il suffit alors de l'échapper et de la renvoyer.
     * Si $data est un tableau, alors il boucle dessus, s'échappant de chaque
     * 'valeur' des paires clé/valeur.
     *
     * Valeurs de contexte valides : html, js, css, url, attr, raw, null
     *
     * @param array|string $data
     *
     * @return array|string
     *
     * @throws InvalidArgumentException
     */
    function esc($data, ?string $context = 'html', ?string $encoding = null)
    {
        if (class_exists('\Laminas\Escaper\Escaper')) {
            return Helpers::esc($data, $context, $encoding);
        }

        return h($data, true, $encoding);
    }
}

if (! function_exists('h')) {
    /**
     * Méthode pratique pour htmlspecialchars.
     *
     * @param mixed       $text    Texte à envelopper dans htmlspecialchars. Fonctionne également avec des tableaux et des objets.
     *                             Les tableaux seront mappés et tous leurs éléments seront échappés. Les objets seront transtypés s'ils
     *                             implémenter une méthode `__toString`. Sinon, le nom de la classe sera utilisé.
     *                             Les autres types de scalaires seront renvoyés tels quels.
     * @param bool        $double  Encodez les entités html existantes.
     * @param string|null $charset Jeu de caractères à utiliser lors de l'échappement. La valeur par défaut est la valeur de configuration dans `mb_internal_encoding()` ou 'UTF-8'.
     *
     * @return mixed Texte enveloppé.
     */
    function h($text, bool $double = true, ?string $charset = null)
    {
        return Helpers::h($text, $double, $charset);
    }
}

if (! function_exists('purify')) {
    /**
     * Purifiez l'entrée à l'aide de la classe autonome HTMLPurifier.
     * Utilisez facilement plusieurs configurations de purificateur.
     *
     * @param list<string>|string $dirty_html
     * @param false|string        $config
     *
     * @return list<string>|string
     */
    function purify($dirty_html, $config = false)
    {
        return Helpers::purify($dirty_html, $config);
    }
}

if (! function_exists('remove_invisible_characters')) {
    /**
     * Supprimer les caractères invisibles
     *
     * Cela empêche de prendre en sandwich des caractères nuls
     * entre les caractères ascii, comme Java\0script.
     */
    function remove_invisible_characters(string $str, bool $url_encoded = true): string
    {
        return Helpers::removeInvisibleCharacters($str, $url_encoded);
    }
}

if (! function_exists('stringify_attributes')) {
    /**
     * Chaîner les attributs à utiliser dans les balises HTML.
     *
     * @param array|object|string $attributes
     */
    function stringify_attributes($attributes, bool $js = false): string
    {
        return Helpers::stringifyAttributes($attributes, $js);
    }
}

// ================================= FONCTIONS DE FORMULAIRE ================================= //

if (! function_exists('csrf_token')) {
    /**
     * Renvoie la valeur de hachage actuelle pour la protection CSRF.
     * Peut être utilisé dans les vues lors de la construction manuelle d'input cachées, ou utilisé dans les variables javascript pour l'utilisation de l'API.
     */
    function csrf_token(): string
    {
        return session()->token();
    }
}

if (! function_exists('csrf_field')) {
    /**
     * Génère un champ input caché à utiliser dans les formulaires générés manuellement.
     */
    function csrf_field(?string $id = null): string
    {
        $name = config('security.csrf_token_name', '_token');

        return '<input type="hidden"' . ($id !== null && $id !== '' ? ' id="' . esc($id, 'attr') . '"' : '') . ' name="' . $name . '" value="' . csrf_token() . '">';
    }
}

if (! function_exists('csrf_meta')) {
    /**
     * Génère une balise méta à utiliser dans les appels javascript.
     */
    function csrf_meta(?string $id = null): string
    {
        $name = config('security.csrf_header_name', 'X-CSRF-TOKEN');

        return '<meta' . ($id !== null && $id !== '' ? ' id="' . esc($id, 'attr') . '"' : '') . ' name="' . $name . '" content="' . csrf_token() . '">';
    }
}

if (! function_exists('method_field')) {
    /**
     * Générer un champ de formulaire pour usurper le verbe HTTP utilisé par les formulaires.
     */
    function method_field(string $method): string
    {
        if (! in_array($method = strtoupper($method), ['PUT', 'POST', 'DELETE', 'PATCH'], true)) {
            throw new InvalidArgumentException(sprintf('Methode %s invalide', $method));
        }

        return '<input type="hidden" name="_method" value="' . $method . '">';
    }
}

// ================================= FONCTIONS D'ENVIRONNEMENT D'EXECUTION ================================= //

if (! function_exists('environment')) {
    /**
     * Récupère ou vérifie l'environnement d'exécution actuel
     *
     * Renvoi l'environnement d'execution actuel ou determine si on est dans un environnement specifique
     *
     * L'environnement est défini dans config/app.php via 'environment'
     * Les alias sont automatiquement résolus (ex: 'prod' -> 'production')
     *
     * @param array|string|null $env Environnement(s) à vérifier (optionnel)
     *
     * @return bool|string L'environnement actuel ou le résultat de la vérification
     */
    function environment(array|string|null $env = null)
    {
        /** @var string */
        $current = config('app.environment');

        if ($env === null) {
            return $current;
        }

        $envMap = [
            'dev'     => 'development',
            'local'   => 'development',
            'prod'    => 'production',
            'test'    => 'testing',
            'stage'   => 'testing',
            'staging' => 'testing',
        ];

        $env     = array_map(static fn ($k) => $envMap[$k] ?? $k, (array) $env);
        $current = $envMap[$current] ?? $current;

        return in_array($current, $env, true);
    }
}

if (! function_exists('on_dev')) {
    /**
     * Testez pour voir si nous sommes dans un environnement de développement.
     */
    function on_dev(bool $checkOnline = false): bool
    {
        if ($checkOnline && is_online()) {
            return false;
        }

        return environment(['dev', 'development', 'local']);
    }
}

if (! function_exists('on_prod')) {
    /**
     * Testez pour voir si nous sommes dans un environnement de production.
     */
    function on_prod(bool $checkOnline = false): bool
    {
        if ($checkOnline && is_online()) {
            return true;
        }

        return environment(['prod', 'production']);
    }
}

if (! function_exists('on_test')) {
    /**
     * Testez pour voir si nous sommes dans un environnement de test
     */
    function on_test(): bool
    {
        return environment(['test', 'testing', 'stage', 'staging']);
    }
}

if (! function_exists('is_cli')) {
    /**
     * Testez pour voir si une demande a été faite à partir de la ligne de commande.
     */
    function is_cli(): bool
    {
        return Helpers::isCli();
    }
}

if (! function_exists('is_php')) {
    /**
     * Détermine si la version actuelle de PHP est égale ou supérieure à la valeur fournie.
     */
    function is_php(string $version): bool
    {
        return Helpers::isPhp($version);
    }
}

if (! function_exists('is_windows')) {
    /**
     * Déterminez si l'environnement actuel est basé sur Windows.
     */
    function is_windows(): bool
    {
        return PHP_OS_FAMILY === 'Windows';
    }
}

if (! function_exists('is_https')) {
    /**
     * Détermine si l'application est accessible via une connexion chiffrée (HTTPS)
     *
     * @return bool True si la connexion est HTTPS, false sinon
     */
    function is_https(): bool
    {
        return service('request')->is('ssl');
    }
}

if (! function_exists('is_localfile')) {
    /**
     * Vérifie si le fichier auquel vous souhaitez accéder est un fichier local de votre application ou non
     *
     * Un fichier est considéré comme local s'il commence par l'URL de base de l'application
     * ou s'il ne commence pas par http:// ou https://.
     *
     * @param string $name Le chemin ou l'URL du fichier à vérifier
     *
     * @return bool True si le fichier est local, false sinon
     */
    function is_localfile(string $name): bool
    {
        if (preg_match('#^' . base_url() . '#i', $name)) {
            return true;
        }

        return ! preg_match('#^(https?://)#i', $name);
    }
}

if (! function_exists('is_online')) {
    /**
     * Teste si l'application s'exécute en ligne (sur un serveur de production)
     *
     * @return bool True si l'application est en ligne, false si elle est en local
     */
    function is_online(): bool
    {
        return Helpers::isOnline();
    }
}

if (! function_exists('is_connected')) {
    /**
     * Vérifie si l'utilisateur a une connexion internet active
     *
     * @return bool True si une connexion internet est disponible, false sinon
     */
    function is_connected(): bool
    {
        return Helpers::isConnected();
    }
}

if (! function_exists('is_ajax_request')) {
    /**
     * Teste si la requête courante est une requête AJAX
     *
     * Vérifie la présence de l'en-tête HTTP_X_REQUESTED_WITH dans la requête.
     *
     * @return bool True si c'est une requête AJAX, false sinon
     */
    function is_ajax_request(): bool
    {
        return service('request')->is('ajax');
    }
}

if (! function_exists('redirection')) {
    /**
     * Redirige l'utilisateur vers une URL spécifique
     *
     * Cette fonction effectue une redirection HTTP et termine l'exécution du script.
     *
     * @param string $uri L'URL de destination
     * @param string $method La méthode de redirection ('location' ou 'refresh')
     * @param int|null $code Le code de statut HTTP (par défaut 302)
     *
     * @return never Cette fonction ne retourne jamais, elle termine l'exécution
     */
    function redirection(string $uri = '', string $method = 'location', ?int $code = 302): never
    {
        $response = redirect()->to($uri, $code, [], null, $method);

        service('emitter')->emitHeaders($response);

        exit(EXIT_SUCCESS);
    }
}

if (! function_exists('redirect')) {
    /**
     * Méthode pratique qui fonctionne avec la $request globale actuelle et
     * l'instance $router à rediriger à l'aide de routes nommées et le routage inversé
     * pour déterminer l'URL à laquelle aller. Si rien n'est trouvé, traitera
     * comme une redirection traditionnelle et passez la chaîne, en laissant
     * $redirection->redirect() détermine la méthode et le code corrects.
     *
     * Si plus de contrôle est nécessaire, vous devez utiliser explicitement $response->redirect.
     */
    function redirect(?string $uri = null): Redirection
    {
        $redirection = service('redirection');

        if ($uri !== null && $uri !== '') {
            return $redirection->route($uri);
        }

        return $redirection;
    }
}

if (! function_exists('back')) {
    /**
     * Retourne à la page précédente
     *
     * Utilise l'en-tête HTTP Referer pour déterminer l'URL précédente.
     * Si aucune URL précédente n'est disponible, utilise l'URL de secours spécifiée.
     *
     * @param int $code Le code de statut HTTP de la redirection (par défaut 302)
     * @param array $headers Les en-têtes HTTP additionnels
     * @param mixed $fallback L'URL de secours si aucune page précédente n'est disponible
     *
     * @return Redirection L'instance de redirection
     */
    function back(int $code = 302, array $headers = [], $fallback = false): Redirection
    {
        return redirect()->back($code, $headers, $fallback);
    }
}

if (! function_exists('link_to')) {
    /**
     * Étant donné une chaîne de contrôleur/méthode et tous les paramètres,
     * tentera de créer l'URL relative à la route correspondante.
     *
     * REMARQUE : Cela nécessite que le contrôleur/la méthode
     * ait une route définie dans le fichier de configuration des routes.
     */
    function link_to(string $method, ...$params): string
    {
        $url = service('routes')->reverseRoute($method, ...$params);

        if (empty($url)) {
            return '';
        }

        return site_url($url);
    }
}

if (! function_exists('clean_path')) {
    /**
     * Une méthode pratique pour nettoyer les chemins pour
     * une sortie plus belle. Utile pour les exceptions
     * gestion, journalisation des erreurs, etc.
     */
    function clean_path(string $path): string
    {
        $path = realpath($path) ?: $path;

        return match (true) {
            str_starts_with($path, APP_PATH)                                                 => 'APP_PATH' . DS . substr($path, strlen(APP_PATH)),
            str_starts_with($path, SYST_PATH)                                                => 'SYST_PATH' . DS . substr($path, strlen(SYST_PATH)),
            defined('VENDOR_PATH') && str_starts_with($path, VENDOR_PATH . 'blitz-php' . DS) => 'BLITZ_PATH' . DS . substr($path, strlen(VENDOR_PATH . 'blitz-php' . DS)),
            defined('VENDOR_PATH') && str_starts_with($path, VENDOR_PATH)                    => 'VENDOR_PATH' . DS . substr($path, strlen(VENDOR_PATH)),
            str_starts_with($path, ROOTPATH)                                                 => 'ROOTPATH' . DS . substr($path, strlen(ROOTPATH)),
            default                                                                          => $path,
        };
    }
}

if (! function_exists('old')) {
    /**
     * Fournit l'accès à "entrée ancienne" qui a été définie dans la session lors d'un redirect()-withInput().
     *
     * @param         false|string                               $escape
     * @param         mixed|null                                 $default
     * @phpstan-param false|'attr'|'css'|'html'|'js'|'raw'|'url' $escape
     *
     * @return array|string|null
     */
    function old(string $key, $default = null, $escape = 'html')
    {
        // Assurez-vous de charger la session
        if (session_status() === PHP_SESSION_NONE && ! on_test()) {
            session(); // @codeCoverageIgnore
        }

        // Retourne la valeur par défaut si rien n'a été trouvé dans l'ancien input.
        if (null === $value = service('request')->old($key)) {
            return $default;
        }

        return $escape === false ? $value : esc($value, $escape);
    }
}

// ================================= FONCTIONS DE DEBOGAGE ================================= //

if (! function_exists('deprecationWarning')) {
    /**
     * Méthode d'assistance pour générer des avertissements d'obsolescence
     *
     * @param string $message    Le message à afficher comme avertissement d'obsolescence.
     * @param int    $stackFrame Le cadre de pile à inclure dans l'erreur. Par défaut à 1
     *                           car cela devrait pointer vers le code de l'application/du plugin.
     */
    function deprecation_warning(string $message, int $stackFrame = 1): void
    {
        Helpers::deprecationWarning($message, $stackFrame);
    }
}

if (! function_exists('pr')) {
    /**
     * print_r() convenience function.
     *
     * In terminals this will act similar to using print_r() directly, when not run on cli
     * print_r() will also wrap <pre> tags around the output of given variable. Similar to debug().
     *
     * This function returns the same variable that was passed.
     *
     * @param mixed $var Variable to print out.
     *
     * @return mixed the same $var that was passed to this function
     */
    function pr($var)
    {
        $template = (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') ? '<pre class="pr">%s</pre>' : "\n%s\n\n";
        printf($template, trim(print_r($var, true)));

        return $var;
    }
}

if (! function_exists('pj')) {
    /**
     * json pretty print convenience function.
     *
     * In terminals this will act similar to using json_encode() with JSON_PRETTY_PRINT directly, when not run on cli
     * will also wrap <pre> tags around the output of given variable. Similar to pr().
     *
     * This function returns the same variable that was passed.
     *
     * @param mixed $var Variable to print out.
     *
     * @return mixed the same $var that was passed to this function
     *
     * @see pr()
     */
    function pj($var)
    {
        return Helpers::pj($var);
    }
}

if (! function_exists('trigger_warning')) {
    /**
     * Déclenche un E_USER_WARNING.
     */
    function trigger_warning(string $message): void
    {
        Helpers::triggerWarning($message);
    }
}

// ================================= FONCTIONS DIVERSES ================================= //

if (! function_exists('force_https')) {
    /**
     * Utilisé pour forcer l'accès à une page via HTTPS.
     * Utilise une redirection standard, plus définira l'en-tête HSTS
     * pour les navigateurs modernes qui prennent en charge, ce qui donne une meilleur
     * protection contre les attaques de l'homme du milieu.
     *
     * @see https://en.wikipedia.org/wiki/HTTP_Strict_Transport_Security
     *
     * @param int $duration Combien de temps l'en-tête SSL doit-il être défini ? (en secondes)
     *                      Par défaut à 1 an.
     *
     * @credit CodeIgniter <a href="http://codeigniter.com/">helpers force_https() - /system/Common.php</a>
     *
     * @throws RedirectException
     */
    function force_https(int $duration = 31536000, ?ServerRequest $request = null, ?Redirection $response = null): void
    {
        $request ??= service('request');
        $response ??= service('redirection');

        if (is_cli() || $request->is('ssl')) {
            return;
        }

        // Si la session est active, nous devons régénérer
        // l'ID de session pour des raisons de sécurité.
        if (! on_test() && session_status() === PHP_SESSION_ACTIVE) {
            session()->regenerate(); // @codeCoverageIgnore
        }

        $uri = (string) $request->getUri()->withScheme('https');

        // Définir un en-tête HSTS
        $response = $response->to($uri)
            ->withStatus(StatusCode::TEMPORARY_REDIRECT)
            ->withHeader('Strict-Transport-Security', 'max-age=' . $duration)
            ->withStringBody('');

        throw new RedirectException($response);
    }
}

if (! function_exists('get_type_name')) {
    /**
     * Renvoie le nom de la classe d'un objet ou le type d'une variable
     *
     * @param mixed $var La variable à vérifier
     *
     * @return string Le nom de la classe (si objet) ou le type de la variable
     */
    function get_type_name($var): string
    {
        return Helpers::typeName($var);
    }
}

if (! function_exists('ip_address')) {
    /**
     * Renvoie l'adresse IP de l'utilisateur actuel
     *
     * Détermine l'adresse IP du client en prenant en compte les proxys
     * et les en-têtes X-Forwarded-For si configurés.
     *
     * @return string L'adresse IP du client
     */
    function ip_address(): string
    {
        return service('request')->clientIp();
    }
}

if (! function_exists('is_really_writable')) {
    /**
     * Teste l'inscriptibilité réelle d'un fichier ou d'un répertoire
     *
     * Cette fonction effectue un test plus approfondi que is_writable()
     * pour contourner les limitations de certains systèmes de fichiers
     * (notamment sur Windows avec certains comptes d'utilisateur).
     *
     * @param string $file Le chemin du fichier ou du répertoire à tester
     *
     * @return bool True si le fichier est réellement inscriptible, false sinon
     */
    function is_really_writable(string $file): bool
    {
        return Helpers::isReallyWritable($file);
    }
}

if (! function_exists('lang')) {
    /**
     * Traduit une chaîne de caractères en utilisant le système de traduction
     *
     * Cette fonction permet de traduire une clé de traduction en utilisant le
     * traducteur configuré dans l'application. Les arguments peuvent être passés
     * pour le formatage du message.
     *
     * @param string $line La clé de traduction à rechercher
     * @param array $args Les arguments à substituer dans le message traduit
     * @param string|null $locale La locale à utiliser (null pour la locale courante)
     *
     * @return string La chaîne traduite
     */
    function lang(string $line, array $args = [], ?string $locale = null): string
    {
        return service('translator', $locale)->getLine($line, $args);
    }
}

if (! function_exists('__')) {
    /**
     * Traduit une chaîne de caractères en utilisant le fichier de traduction App
     *
     * Cette fonction est un raccourci pour lang() qui préfixe automatiquement
     * la clé avec 'App.' et nettoie le préfixe du résultat.
     *
     * @param string $line La clé de traduction (sans le préfixe 'App.')
     * @param array $args Les arguments à substituer dans le message traduit
     * @param string|null $locale La locale à utiliser (null pour la locale courante)
     *
     * @return string La chaîne traduite
     */
    function __(string $line, array $args = [], ?string $locale = null): string
    {
        $tranlation = lang('App.' . $line, $args, $locale);

        return preg_replace('/^(App\.)/i', '', $tranlation);
    }
}

if (! function_exists('namespace_split')) {
    /**
     * Séparez l'espace de noms du nom de classe.
     *
     * Couramment utilisé comme `list($namespace, $className) = namespaceSplit($class);`.
     *
     * @param string $class Le nom complet de la classe, ie `BlitzPHP\Http\Request`.
     *
     * @return array Tableau avec 2 index. 0 => namespace, 1 => classname.
     */
    function namespace_split(string $class): array
    {
        $pos = strrpos($class, '\\');
        if ($pos === false) {
            return ['', $class];
        }

        return [substr($class, 0, $pos), substr($class, $pos + 1)];
    }
}

if (! function_exists('view_exist')) {
    /**
     * Vérifie si un fichier de vue existe
     *
     * Cette fonction est utile pour vérifier l'existence d'une vue avant de l'inclure,
     * ce qui permet d'éviter les erreurs d'inclusion.
     *
     * @param string $name Le nom de la vue à vérifier
     * @param string|null $ext L'extension du fichier (null pour utiliser l'extension par défaut)
     * @param array $options Options additionnelles pour le viewer
     *
     * @return bool True si la vue existe, false sinon
     */
    function view_exist(string $name, ?string $ext = null, array $options = []): bool
    {
        return service('viewer')->exists($name, $ext, $options);
    }
}

if (! function_exists('view')) {
    /**
     * Saisit la classe compatible avec le RendererInterface et lui demande d'effectuer le rendu de la vue spécifiée.
     * Fournit simplement une méthode de commodité qui peut être utilisée dans les contrôleurs, les bibliothèques et les routes sous forme de closure.
     *
     * NOTE : Ne fournit pas d'échappement des données, ce qui doit être géré manuellement par le développeur.
     *
     * @return View
     */
    function view(string $view, array $data = [], array $options = [])
    {
        return service('viewer')->make($view, $data, $options);
    }
}

if (! function_exists('component')) {
    /**
     * Les composants de vue sont utilisées dans les vues pour insérer des morceaux de HTML qui sont gérés par d'autres classes.
     *
     * @param mixed|null $extra
     *
     * @throws ReflectionException
     */
    function component(array|string $library, array|string|null $params = null, $extra = null, int $ttl = 0, ?string $cacheName = null): string
    {
        if (is_array($library)) {
            $library = implode('::', $library);
        }

        $slots = [];
        if (is_callable($extra)) {
			ob_start();
			$content = $extra();
			$buffer  = ob_get_clean();
			$content = empty($content) ? $buffer : $content;

            $extracted        = Slot::extractFromHtml($content);
            $slots            = $extracted['slots'];
            $slots['default'] = $extracted['default'];
        } elseif (is_array($extra)) {
            $slots = $extra;               // support direct de tableau de slots
        } elseif (is_int($extra)) {
            $ttl = $extra;                 // rétrocompatibilité (ancien 3e param = TTL)
        }

        // Permettre de passer des slots via params['slots']
        if (is_array($params) && isset($params['slots'])) {
            $slots = array_merge($slots, $params['slots']);
            unset($params['slots']);
        }

        return service('componentLoader')->render($library, $params, $slots, $ttl, $cacheName);
    }
}

if (! function_exists('timer')) {
    /**
     * Une méthode pratique pour utiliser le minuteur.
     * Si aucun paramètre n'est passé, elle renvoie l'instance du minuteur.
     * Si callable est passé, elle mesure la durée de callable et renvoie sa valeur de retour, le cas échéant.
     * Sinon, elle démarre ou arrête le minuteur de manière intelligente.
     *
     * @param non-empty-string|null    $name
     * @param (callable(): mixed)|null $callable
     *
     * @return ($name is null ? Timer : ($callable is (callable(): mixed) ? mixed : Timer))
     */
    function timer(?string $name = null, ?callable $callable = null)
    {
        /** @var Timer */
        $timer = service('timer');

        if ($name === null) {
            return $timer;
        }

        if ($callable !== null) {
            return $timer->record($name, $callable);
        }

        if ($timer->has($name)) {
            return $timer->stop($name);
        }

        return $timer->start($name);
    }
}

if (! function_exists('flash')) {
    /**
     * Fournisseur d'acces rapide a la classe PHP Flash
     *
     * @return FlashMessages|string
     */
    /*
    function flash()
    {
         @var FlashMessages $flash
        $flash = service(FlashMessages::class);

        $params = func_get_args();
        $type = array_shift($params);

        if (!empty($type)) {
            if (empty($params)) {
                if ($type === 'all') {
                    $type = null;
                }
                return $flash->display($type, false);
            }

            $message = array_shift($params);

            return $flash->add($message, $type, ...$params);
        }

        return $flash;
    }*/
}

if (! function_exists('geo_ip')) {
    /**
     * Récupère les informations géographiques (pays, ville, etc.) d'une adresse IP
     *
     * Utilise le service ip-api.com pour obtenir les informations de géolocalisation.
     *
     * @param string|null $ip L'adresse IP à géolocaliser (null pour l'IP du client courant)
     *
     * @return array|null Les informations géographiques ou null en cas d'erreur
     *
     * @see http://ip-api.com/
     */
    function geo_ip(?string $ip = null): ?array
    {
        return json_decode(file_get_contents('http://ip-api.com/json/' . $ip), true);
    }
}

if (! function_exists('to_stream')) {
    /**
     * Créez un nouveau flux basé sur le type d'entrée.
     *
     * Options est un tableau associatif pouvant contenir les clés suivantes :
     * - metadata : Tableau de métadonnées personnalisées.
     * - size : Taille du flux.
     *
     * @param bool|callable|float|int|Iterator|resource|StreamInterface|string|null $resource Données du corps de l'entité
     * @param array                                                                 $options  Additional options
     *
     * @uses GuzzleHttp\Psr7\stream_for
     *
     * @throws InvalidArgumentException si l'argument $resource n'est pas valide.
     */
    function to_stream($resource = '', array $options = []): StreamInterface
    {
        return Utils::streamFor($resource, $options);
    }
}

if (! function_exists('value')) {
    /**
     * Renvoie la valeur par défaut de la valeur donnée
     *
     * Si la valeur est une callable, elle sera exécutée et son résultat sera retourné.
     * Sinon, la valeur est retournée telle quelle.
     *
     * @param mixed $value La valeur à retourner (peut être une callable)
     * @param mixed ...$args Les arguments à passer si $value est une callable
     *
     * @return mixed La valeur ou le résultat de la callable
     */
    function value(mixed $value, ...$args): mixed
    {
        return Helpers::value($value, ...$args);
    }
}

if (! function_exists('collect')) {
    /**
     * Crée une collection à partir de la valeur donnée
     *
     * Convertit une valeur (tableau, iterable, ou autre) en instance de Collection
     * pour bénéficier des méthodes de manipulation de collection.
     *
     * @param mixed $value La valeur à convertir en collection (null pour une collection vide)
     *
     * @return Collection L'instance de la collection créée
     */
    function collect(mixed $value = null): Collection
    {
        return Helpers::collect($value);
    }
}

if (! function_exists('with')) {
    /**
     * Renvoie la valeur donnée, éventuellement transmise via une callback
     *
     * Si une callback est fournie, la valeur lui sera passée et le résultat
     * de la callback sera retourné. Sinon, la valeur est retournée telle quelle.
     *
     * @param mixed $value La valeur à traiter
     * @param callable|null $callback La callback à appliquer sur la valeur (optionnel)
     *
     * @return mixed La valeur ou le résultat de la callback
     */
    function with($value, ?callable $callback = null): mixed
    {
        return Helpers::with($value, $callback);
    }
}

if (! function_exists('tap')) {
    /**
     * Appelle la callback donnée avec la valeur puis retourne la valeur
     *
     * Cette fonction est utile pour chaîner des opérations sur une valeur
     * tout en la retournant pour un usage ultérieur.
     *
     * @param mixed $value La valeur à traiter
     * @param callable|null $callback La callback à appeler avec la valeur (optionnel)
     *
     * @return mixed La valeur inchangée
     */
    function tap(mixed $value, ?callable $callback = null): mixed
    {
        return Helpers::tap($value, $callback);
    }
}

if (! function_exists('last')) {
    /**
     * Récupère le dernier élément d'un tableau
     *
     * @template T
     *
     * @param list<T> $array Le tableau dont on veut récupérer le dernier élément
     *
     * @return false|T Le dernier élément du tableau ou false si le tableau est vide
     */
    function last(array $array)
    {
        return end($array);
    }
}

if (! function_exists('invade')) {
    /**
     * Cette classe offre une fonction d'invasion qui vous permettra de lire / écrire des propriétés privées d'un objet.
     * Il vous permettra également de définir, obtenir et appeler des méthodes privées.
     *
     * @template T of object
     *
     * @param class-string|T $objectOrClass L'objet ou le nom de classe à envahir
     *
     * @return Invader<T>|StaticInvader L'instance d'envahisseur
     *
     * @see https://github.com/spatie/invade/blob/main/src/Invader.php
     */
    function invade(object|string $objectOrClass)
    {
        return Helpers::invade($objectOrClass);
    }
}

if (! function_exists('defer')) {
    /**
     * Diffère l'exécution d'une fonction de rappel après l'envoi de la réponse HTTP.
     *
     * Sans argument, retourne la collection permettant de gérer les callbacks (ex: `forget()`, `withoutDefer()`).
     */
    function defer(?callable $callback = null, ?string $name = null, bool $always = false): DeferredCallback|DeferredCallbackCollection
    {
        /** @var DeferredCallbackCollection $collection */
        $collection = service('defer');

        if ($callback === null) {
            return $collection;
        }

        return $collection->add($callback, $name, $always);
    }
}

if (! function_exists('pipeline')) {
    /**
     * Crée un nouveau pipeline et lui transmet optionnellement la donnée initiale.
     */
    function pipeline(mixed $passable = null): Pipeline
    {
        $pipeline = Services::pipeline(false);

        if (func_num_args() > 0) {
            $pipeline->send($passable);
        }

        return $pipeline;
    }
}

if (! function_exists('is_down_for_maintenance')) {
    /**
     * Indique si l'application est actuellement en mode maintenance.
     */
    function is_down_for_maintenance(): bool
    {
        return service('maintenance')->active();
    }
}
