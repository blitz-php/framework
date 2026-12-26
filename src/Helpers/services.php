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
use BlitzPHP\Contracts\Event\EventInterface;
use BlitzPHP\Contracts\Lock\LockInterface;
use BlitzPHP\Contracts\Session\CookieInterface;
use BlitzPHP\Contracts\Session\CookieManagerInterface;
use BlitzPHP\Controllers\BaseController;
use BlitzPHP\Debug\Logger;
use BlitzPHP\Debug\Timer;
use BlitzPHP\Defer\DeferredCallback;
use BlitzPHP\Defer\DeferredCallbackCollection;
use BlitzPHP\Event\EventManager;
use BlitzPHP\Http\Redirection;
use BlitzPHP\Http\Request;
use BlitzPHP\Http\Response;
use BlitzPHP\Lock\LockManager;
use BlitzPHP\Pipeline\Pipeline;
use BlitzPHP\Session\Store;
use BlitzPHP\View\Components\Slot;
use BlitzPHP\View\View;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

// ================================= ACCÈS AUX SERVICES ET CONTENEUR ================================= //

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
     * @param class-string<T>|string $name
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
     * @param class-string<T>|string $name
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

if (! function_exists('container')) {
    /**
     * Récupère une instance du conteneur de dépendances
     *
     * Si aucune clé n'est fournie, retourne l'instance du conteneur.
     * Si une clé est fournie, retourne l'instance correspondante depuis le conteneur.
     *
     * @template T
     *
     * @param class-string<T>|string|null $key La clé ou le nom de classe à récupérer depuis le conteneur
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

// ================================= CACHE, VERROUS, JOURNALISATION ET SESSION ================================= //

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

// ================================= HTTP, ROUTAGE ET REDIRECTION ================================= //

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

if (! function_exists('redirection')) {
    /**
     * Redirige l'utilisateur vers une URL spécifique
     *
     * Cette fonction effectue une redirection HTTP et termine l'exécution du script.
     *
     * @param string   $uri    L'URL de destination
     * @param string   $method La méthode de redirection ('location' ou 'refresh')
     * @param int|null $code   Le code de statut HTTP (par défaut 302)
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
     * @param int   $code     Le code de statut HTTP de la redirection (par défaut 302)
     * @param array $headers  Les en-têtes HTTP additionnels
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

// ================================= CONTRÔLEURS, VUES, COMPOSANTS ET TRADUCTION ================================= //

if (! function_exists('controller')) {
    /**
     * Charge et initialise une instance de contrôleur
     *
     * Cette fonction permet de charger un contrôleur en utilisant le conteneur de services,
     * puis de l'initialiser avec les dépendances requises (requête, réponse, logger).
     *
     * @template TController of BaseController
     *
     * @param class-string<TController>   $controller Le nom complet de la classe du contrôleur
     * @param ServerRequestInterface|null $request    L'instance de requête (null pour utiliser la requête globale)
     * @param ResponseInterface|null      $response   L'instance de réponse (null pour utiliser la réponse globale)
     * @param LoggerInterface|null        $logger     L'instance de logger (null pour utiliser le logger global)
     *
     * @return TController L'instance du contrôleur initialisée
     *
     * @throws InvalidArgumentException Si la classe n'existe pas ou n'est pas une sous-classe de BaseController
     */
    function controller(string $controller, ?ServerRequestInterface $request = null, ?ResponseInterface $response = null, ?LoggerInterface $logger = null): BaseController
    {
        if (! class_exists($controller) || ! is_a($controller, BaseController::class, true)) {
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

if (! function_exists('view_exist')) {
    /**
     * Vérifie si un fichier de vue existe
     *
     * Cette fonction est utile pour vérifier l'existence d'une vue avant de l'inclure,
     * ce qui permet d'éviter les erreurs d'inclusion.
     *
     * @param string      $name    Le nom de la vue à vérifier
     * @param string|null $ext     L'extension du fichier (null pour utiliser l'extension par défaut)
     * @param array       $options Options additionnelles pour le viewer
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

if (! function_exists('lang')) {
    /**
     * Traduit une chaîne de caractères en utilisant le système de traduction
     *
     * Cette fonction permet de traduire une clé de traduction en utilisant le
     * traducteur configuré dans l'application. Les arguments peuvent être passés
     * pour le formatage du message.
     *
     * @param string      $line   La clé de traduction à rechercher
     * @param array       $args   Les arguments à substituer dans le message traduit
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
     * @param string      $line   La clé de traduction (sans le préfixe 'App.')
     * @param array       $args   Les arguments à substituer dans le message traduit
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

// ================================= CONSOLE, MINUTERIE, TÂCHES DIFFÉRÉES ET OUTILS ================================= //

if (! function_exists('event')) {
    /**
     * Accède au gestionnaire d'événements ou déclenche un événement.
     *
     * - Sans argument : retourne l'instance partagée de {@see EventManager}.
     * - Avec un nom ou une instance {@see EventInterface} : déclenche l'événement via `emit()` et retourne son résultat.
     *
     * @return ($event is null ? EventManager : mixed)
     */
    function event(EventInterface|string|null $event = null, mixed $target = null, array|object|null $args = null): mixed
    {
        /** @var EventManager $manager */
        $manager = service('event');

        if ($event === null) {
            return $manager;
        }

        return $manager->emit($event, $target, $args ?? []);
    }
}

if (! function_exists('event')) {
    /**
     * Accède au gestionnaire d'événements ou déclenche un événement.
     *
     * - Sans argument : retourne l'instance partagée de {@see EventManager}.
     * - Avec un nom ou une instance {@see EventInterface} : déclenche l'événement via `emit()` et retourne son résultat.
     *
     * @param array|object|null $args
     *
     * @return ($event is null ? EventManager : mixed)
     */
    function event(EventInterface|string|null $event = null, mixed $target = null, array|object|null $args = null): mixed
    {
        /** @var EventManager $manager */
        $manager = service('event');

        if ($event === null) {
            return $manager;
        }

        return $manager->emit($event, $target, $args ?? []);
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
