<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace BlitzPHP\View;

use BlitzPHP\Exceptions\ViewException;
use BlitzPHP\View\Adapters\NativeAdapter;
use ParseError;
use PhpToken;

/**
 * Classe d'analyse des pseudo-variables
 */
class Parser extends NativeAdapter
{
    /**
     * Délimiteur gauche pour les pseudo-variables
     */
    public string $leftDelimiter = '{';

    /**
     * Délimiteur droit pour les pseudo-variables
     */
    public string $rightDelimiter = '}';

    /**
     * Délimiteur gauche pour les conditions
     */
    protected string $leftConditionalDelimiter = '{';

    /**
     * Délimiteur droit pour les conditions
     */
    protected string $rightConditionalDelimiter = '}';

    /**
     * Stocke les blocs noparse extraits.
     */
    protected array $noparseBlocks = [];

    /**
     * Stocke les plugins enregistrés à l'exécution.
     *
     * @var array<string, callable|list<string>|string>
     */
    protected array $plugins = [];

    /**
     * Stocke le contexte d'échappement de chaque donnée définie par `setData()`
     * afin qu'il soit respecté lors du rendu.
     *
     * @var array<string, mixed>
     */
    protected array $dataContexts = [];

    /**
     * Valeurs associées aux contextes d'échappement dans $dataContexts.
     * Un contexte `raw` ne s'applique que tant que la valeur rendue reste identique.
     *
     * @var array<string, mixed>
     */
    private array $dataContextValues = [];

    /**
     * Contextes d'échappement associés aux données de vue sauvegardées.
     *
     * @var array<string, mixed>
     */
    private array $savedDataContexts = [];

    /**
     * Valeurs associées aux contextes d'échappement dans $savedDataContexts.
     *
     * @var array<string, mixed>
     */
    private array $savedDataContextValues = [];

    /**
     * Contextes d'échappement pour l'instantané de données en cours d'analyse.
     *
     * @var array<string, mixed>|null
     */
    private ?array $renderDataContexts = null;

    /**
     * Les valeurs de substitution sont temporairement remplacées par des jetons opaques
     * afin qu'elles ne puissent pas être interprétées comme syntaxe Parser lors d'une passe ultérieure.
     *
     * @var array<string, string>
     */
    private array $replacementTokens = [];

    private ?string $replacementTokenPrefix = null;

    /**
     * @var list<string>
     */
    private array $conditionalSources = [];

    /**
     * Indique si les conditions dans le template en cours d'analyse sont restreintes
     * aux variables, littéraux, opérateurs arithmétiques, de comparaison et logiques.
     */
    private bool $restrictConditionals = false;

    /**
     * {@inheritDoc}
     */
    public function __construct(protected array $config, $viewPathLocator = null, protected bool $debug = BLITZ_DEBUG)
    {
        // S'assure que les plugins utilisateur remplacent les plugins principaux.
        $this->plugins = $config['plugins'] ?? [];

        parent::__construct($config, $viewPathLocator, $debug);
    }

    /**
     * Analyse un template.
     *
     * Analyse les pseudo-variables contenues dans la vue spécifiée,
     * en les remplaçant par les données déjà définies.
     */
    public function render(string $view, ?array $options = null, ?bool $saveData = null): string
    {
        $this->synchronizeSavedDataContexts();

        $start = microtime(true);
        if ($saveData === null) {
            $saveData = $this->saveData;
        }

        if ('' === $ext = pathinfo($view, PATHINFO_EXTENSION)) {
            $view .= '.php';
            $ext = 'php';
        }

        $cacheName = $options['cache_name'] ?? str_replace('.' . $ext, '', $view);

        // A-t-il été mis en cache ?
        if (isset($options['cache'])) {
            $output = cache($cacheName);

            if (is_string($output) && $output !== '') {
                $this->logPerformance($start, microtime(true), $view);

                return $output;
            }
        }

        $file = $this->viewPath . $view;

        if (! is_file($file)) {
            $fileOrig = $file;
            $file     = $this->locator->locateFile($view, 'Views', $ext);

            // locateFile retourne une chaîne vide si le fichier est introuvable.
            if (empty($file)) {
                throw ViewException::invalidFile($fileOrig);
            }
        }

        if ($this->tempData === null) {
            $this->tempData = $this->data;
        }

        $template = file_get_contents($file);
        $output   = $this->parse($template, $this->tempData, $options);
        $this->logPerformance($start, microtime(true), $view);

        if ($saveData) {
            $this->data                   = $this->tempData;
            $this->savedDataContexts      = $this->dataContexts;
            $this->savedDataContextValues = $this->dataContextValues;
        }

        $output = $this->decorate($output);

        // Faut-il mettre en cache ?
        if (isset($options['cache'])) {
            cache()->write($cacheName, $output, (int) $options['cache']);
        }
        $this->tempData = null;
        $this->restoreSavedDataContexts();

        return $output;
    }

    /**
     * Analyse une chaîne.
     *
     * Analyse les pseudo-variables contenues dans la chaîne spécifiée,
     * en les remplaçant par les données déjà définies.
     */
    public function renderString(string $template, ?array $options = null, ?bool $saveData = null): string
    {
        $this->synchronizeSavedDataContexts();

        $start = microtime(true);
        if ($saveData === null) {
            $saveData = $this->saveData;
        }

        if ($this->tempData === null) {
            $this->tempData = $this->data;
        }

        $output = $this->parse($template, $this->tempData, $options);

        $this->logPerformance($start, microtime(true), $this->excerpt($template));

        if ($saveData) {
            $this->data                   = $this->tempData;
            $this->savedDataContexts      = $this->dataContexts;
            $this->savedDataContextValues = $this->dataContextValues;
        }

        $this->tempData = null;
        $this->restoreSavedDataContexts();

        return $output;
    }

    /**
     * Définit plusieurs données de vue en une seule fois.
     * Dans le Parser, il faut mémoriser le contexte afin que la variable soit
     * correctement traitée lors de l'analyse et que les contextes (dont `raw`) soient respectés.
     *
     * @param string|null $context Le contexte d'échappement : html, css, js, url, raw.
     *                             Si 'raw', aucun échappement ne sera appliqué.
     */
    public function setData(array $data = [], ?string $context = null): static
    {
        $this->synchronizeSavedDataContexts();

        if ($context !== null && $context !== '') {
            foreach ($data as $key => &$value) {
                if (is_array($value)) {
                    foreach ($value as &$obj) {
                        $obj = $this->objectToArray($obj);
                    }
                } else {
                    $value = $this->objectToArray($value);
                }

                $this->dataContexts[$key]      = $context;
                $this->dataContextValues[$key] = $value;
            }
        } else {
            foreach (array_keys($data) as $key) {
                unset($this->dataContexts[$key], $this->dataContextValues[$key]);
            }
        }

        $this->tempData ??= $this->data;
        $this->tempData = array_merge($this->tempData, $data);

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function setVar(string $name, $value = null, ?string $context = null): static
    {
        $this->synchronizeSavedDataContexts();

        parent::setVar($name, $value, $context);

        if ($context === null) {
            unset($this->dataContexts[$name], $this->dataContextValues[$name]);
        } elseif (array_key_exists($name, $this->dataContexts)) {
            $this->dataContextValues[$name] = $this->tempData[$name] ?? $this->data[$name] ?? null;
        }

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function resetData(): static
    {
        parent::resetData();

        $this->dataContexts           = [];
        $this->dataContextValues      = [];
        $this->savedDataContexts      = [];
        $this->savedDataContextValues = [];

        return $this;
    }

    /**
     * Analyse un template.
     *
     * Analyse les pseudo-variables contenues dans le template spécifié,
     * en les remplaçant par les données fournies en second paramètre.
     *
     * @param array $options Options futures
     */
    protected function parse(string $template, array $data = [], ?array $options = null): string
    {
        if ($template === '') {
            return '';
        }

        $parseState = [
            $this->replacementTokens,
            $this->replacementTokenPrefix,
            $this->renderDataContexts,
        ];

        $this->replacementTokens      = [];
        $this->replacementTokenPrefix = bin2hex(random_bytes(16));
        $this->renderDataContexts     = $this->applicableDataContexts($data);

        try {
            return $this->parseTemplate($template, $data, $options);
        } finally {
            [
                $this->replacementTokens,
                $this->replacementTokenPrefix,
                $this->renderDataContexts,
            ] = $parseState;
        }
    }

    /**
     * Adopte les contextes d'échappement actuels comme contextes sauvegardés
     * lorsqu'un rendu s'est terminé sans les mettre à jour.
     */
    private function synchronizeSavedDataContexts(): void
    {
        if ($this->tempData !== null) {
            return;
        }

        if ($this->dataContexts !== $this->savedDataContexts || $this->dataContextValues !== $this->savedDataContextValues) {
            $this->savedDataContexts      = $this->dataContexts;
            $this->savedDataContextValues = $this->dataContextValues;
        }
    }

    /**
     * Rétablit les contextes d'échappement sauvegardés après le rendu.
     */
    private function restoreSavedDataContexts(): void
    {
        $contexts = $this->savedDataContexts;
        $values   = $this->savedDataContextValues;

        foreach ($this->dataContexts as $key => $context) {
            if ($context === 'raw' || ($contexts[$key] ?? null) !== 'raw') {
                continue;
            }

            if (! array_key_exists($key, $this->dataContextValues)) {
                $contexts[$key] = $context;
                unset($values[$key]);
            } elseif (array_key_exists($key, $this->data) && $this->data[$key] === $this->dataContextValues[$key]) {
                $contexts[$key] = $context;
                $values[$key]   = $this->dataContextValues[$key];
            }
        }

        $this->dataContexts      = $contexts;
        $this->dataContextValues = $values;
    }

    /**
     * Retourne les contextes d'échappement applicables aux données fournies.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function applicableDataContexts(array $data): array
    {
        $contexts = $this->dataContexts;

        foreach ($this->dataContextValues as $key => $value) {
            if (($contexts[$key] ?? null) === 'raw' && (! array_key_exists($key, $data) || $data[$key] !== $value)) {
                unset($contexts[$key]);
            }
        }

        return $contexts;
    }

    /**
     * @param array<string, mixed>      $data
     * @param array<string, mixed>|null $options
     */
    private function parseTemplate(string $template, array $data, ?array $options): string
    {
        $template = $this->parseComments($template);

        // Neutralise les balises PHP après suppression des commentaires (qui pourraient en assembler).
        // parseConditionals() évalue le template comme du code PHP.
        $template = str_replace(['<?', '?>'], ['&lt;?', '?&gt;'], $template);

        $template = $this->extractNoparse($template);

        $restrictConditionals = $this->restrictConditionals;

        // Les rendus imbriqués ne doivent pas affaiblir la restriction du rendu parent.
        $this->restrictConditionals = $restrictConditionals
            || (bool) ($options['restrictConditionals'] ?? $this->config['restrict_parser_conditionals'] ?? false);

        try {
            // Remplace d'abord le code conditionnel pour limiter la portée de l'analyse suivante
            $template = $this->parseConditionals($template);

            // Traite les plugins avant les données normales afin qu'ils puissent
            // modifier le template situé entre leurs balises.
            $template = $this->parsePlugins($template);

            // Piles d'analyse pour chaque type (variables simples et paires)
            $replaceSingleStack = [];
            $replacePairsStack  = [];

            // Parcourt les variables de données en préparant les motifs et valeurs pour le remplacement.
            foreach ($data as $key => $val) {
                $escape = true;

                if (is_array($val)) {
                    $escape              = false;
                    $replacePairsStack[] = [
                        'replace' => $this->parsePair($key, $val, $template),
                        'escape'  => $escape,
                    ];
                } else {
                    $replaceSingleStack[] = [
                        'replace' => $this->parseSingle($key, (string) $val),
                        'escape'  => $escape,
                    ];
                }
            }

            // Fusionne les deux piles (paires en premier puis variables simples)
            // pour permettre le remplacement correct des données imbriquées portant la même clé.
            $replace = array_merge($replacePairsStack, $replaceSingleStack);

            // Parcourt chaque élément de remplacement
            foreach ($replace as $replaceItem) {
                foreach ($replaceItem['replace'] as $pattern => $content) {
                    $template = $this->replaceSingle($pattern, $content, $template, $replaceItem['escape']);
                }
            }

            $template = $this->insertNoparse($template);

            return strtr($template, $this->replacementTokens);
        } finally {
            $this->restrictConditionals = $restrictConditionals;
        }
    }

    /**
     * Analyse une paire clé/valeur simple.
     */
    protected function parseSingle(string $key, string $val): array
    {
        $pattern = '#' . $this->leftDelimiter . '!?\s*' . preg_quote($key, '#')
            . '(?(?=\s*\|\s*)(\s*\|*\s*([|\w<>=\(\),:.\-\s\+\\\\/]+)*\s*))(\s*)!?'
            . $this->rightDelimiter . '#ums';

        return [$pattern => $val];
    }

    /**
     * Analyse une paire de balises : {ma_balise} contenu... {/ma_balise}.
     */
    protected function parsePair(string $variable, array $data, string $template): array
    {
        // Contient les motifs et contenus utilisés pour le remplacement.
        $replace = [];

        // Recherche toutes les occurrences {tag}...{/tag} (avec espaces flexibles).
        preg_match_all(
            '#' . $this->leftDelimiter . '\s*' . preg_quote($variable, '#') . '\s*' . $this->rightDelimiter . '(.+?)' .
            $this->leftDelimiter . '\s*/' . preg_quote($variable, '#') . '\s*' . $this->rightDelimiter . '#us',
            $template,
            $matches,
            PREG_SET_ORDER,
        );

        /*
         * Chaque correspondance a la forme :
         *
         * $match[0] {tag}...{/tag}
         * $match[1] Contenu à l'intérieur de la balise
         */
        foreach ($matches as $match) {
            // Parcourt chaque élément de $data et remplace son contenu.
            $str = '';  // Contient le nouveau rendu pour cette paire de balises.

            foreach ($data as $row) {
                // Les objets possédant une méthode `toArray()` sont convertis via celle-ci (ex. entités).
                if (is_object($row) && method_exists($row, 'toArray')) {
                    $row = $row->toArray();
                }
                // Sinon, transtypage en tableau pour récupérer les propriétés publiques.
                elseif (is_object($row)) {
                    $row = (array) $row;
                }

                $temp  = [];
                $pairs = [];
                $out   = $match[1];

                foreach ($row as $key => $val) {
                    // Pour les données imbriquées, rappel récursif de cette méthode...
                    if (is_array($val)) {
                        $pair = $this->parsePair($key, $val, $match[1]);

                        if ($pair !== []) {
                            foreach (array_keys($pair) as $pattern) {
                                $pairs[$pattern] = true;
                            }

                            $temp = array_merge($temp, $pair);
                        }

                        continue;
                    }

                    if (is_object($val)) {
                        $val = 'Class: ' . $val::class;
                    } elseif (is_resource($val)) {
                        $val = 'Resource';
                    }

                    $temp['#' . $this->leftDelimiter . '!?\s*' . preg_quote($key, '#') . '(?(?=\s*\|\s*)(\s*\|*\s*([|\w<>=\(\),:.\-\s\+\\\\/]+)*\s*))(\s*)!?' . $this->rightDelimiter . '#us'] = $val;
                }

                // Un contexte `raw` assigné à une valeur de premier niveau ne doit pas
                // désactiver l'échappement d'une valeur de ligne portant le même nom.
                $renderDataContexts       = $this->renderDataContexts;
                $this->renderDataContexts = array_filter(
                    $renderDataContexts ?? $this->applicableDataContexts($this->getData()),
                    static fn ($context): bool => $context !== 'raw',
                );

                try {
                    foreach ($temp as $pattern => $content) {
                        $out = $this->replaceSingle($pattern, $content, $out, ! isset($pairs[$pattern]));
                    }
                } finally {
                    $this->renderDataContexts = $renderDataContexts;
                }

                $str .= $out;
            }

            $escapedMatch = preg_quote($match[0], '#');

            $replace['#' . $escapedMatch . '#us'] = $str;
        }

        return $replace;
    }

    /**
     * Supprime les commentaires du fichier. Les commentaires sont délimités par {# #} :
     *
     *      {# Ceci est un commentaire #}
     */
    protected function parseComments(string $template): string
    {
        return preg_replace('/\{#.*?#\}/us', '', $template);
    }

    /**
     * Extrait les blocs noparse en insérant une empreinte à la place afin
     * qu'ils ne soient pas affectés par l'analyse.
     */
    protected function extractNoparse(string $template): string
    {
        $pattern = '/\{\s*noparse\s*\}(.*?)\{\s*\/noparse\s*\}/ums';

        /*
         * $matches[][0] est la correspondance brute
         * $matches[][1] est le contenu
         */
        if (preg_match_all($pattern, $template, $matches, PREG_SET_ORDER) >= 1) {
            foreach ($matches as $match) {
                // Crée un hash du contenu à insérer à la place.
                $hash                       = md5($match[1]);
                $this->noparseBlocks[$hash] = $match[1];
                $template                   = str_replace($match[0], "noparse_{$hash}", $template);
            }
        }

        return $template;
    }

    /**
     * Réinsère les contenus noparse dans le template.
     */
    public function insertNoparse(string $template): string
    {
        foreach ($this->noparseBlocks as $hash => $replace) {
            $template = str_replace("noparse_{$hash}", $replace, $template);
            unset($this->noparseBlocks[$hash]);
        }

        return $template;
    }

    /**
     * Analyse les conditions dans le code et supprime les blocs dont la condition échoue.
     *
     * Conditions valides :
     *  - if
     *  - elseif
     *  - else
     */
    protected function parseConditionals(string $template): string
    {
        $leftDelimiter  = preg_quote($this->leftConditionalDelimiter, '/');
        $rightDelimiter = preg_quote($this->rightConditionalDelimiter, '/');

        $pattern = '/'
            . $leftDelimiter
            . '\s*(if|elseif)\s*((?:\()?(.*?)(?:\))?)\s*'
            . $rightDelimiter
            . '/ums';

        /*
         * Pour chaque correspondance :
         * [0] = correspondance brute `{if var}`
         * [1] = mot-clé `if`
         * [2] = condition `do === true`
         * [3] = identique à [2]
         */
        preg_match_all($pattern, $template, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            // Construit l'instruction PHP de remplacement.
            $condition = $match[2];

            if ($this->restrictConditionals && ! $this->isRestrictedCondition($condition)) {
                throw ViewException::restrictedConditional($match[0]);
            }

            $statement = $match[1] === 'elseif' ? '<?php elseif (' . $condition . '): ?>' : '<?php if (' . $condition . '): ?>';
            $template  = str_replace($match[0], $statement, $template);
        }

        $template = preg_replace(
            '/' . $leftDelimiter . '\s*else\s*' . $rightDelimiter . '/ums',
            '<?php else: ?>',
            $template,
        );
        $template = preg_replace(
            '/' . $leftDelimiter . '\s*endif\s*' . $rightDelimiter . '/ums',
            '<?php endif; ?>',
            $template,
        );

        // Exécute le PHP généré ou lève une erreur pour faciliter le débogage
        ob_start();

        $this->tempData ??= $this->data;

        $this->conditionalSources[] = $template;

        try {
            extract($this->tempData);
            // La source doit résister à une variable de vue nommée $template.
            eval('?>' . $this->conditionalSources[count($this->conditionalSources) - 1] . '<?php ');
        } catch (ParseError) {
            ob_end_clean();

            throw ViewException::tagSyntaxError(str_replace(
                ['?>', '<?php '],
                '',
                $this->conditionalSources[count($this->conditionalSources) - 1],
            ));
        } finally {
            array_pop($this->conditionalSources);
        }

        return (string) ob_get_clean();
    }

    /**
     * Vérifie qu'une expression conditionnelle ne contient que des variables,
     * des littéraux, des opérateurs arithmétiques, de comparaison et logiques, et des parenthèses.
     */
    private function isRestrictedCondition(string $condition): bool
    {
        $allowedTokens = [
            T_VARIABLE,
            T_CONSTANT_ENCAPSED_STRING,
            T_LNUMBER,
            T_DNUMBER,
            T_POW,
            T_IS_EQUAL,
            T_IS_NOT_EQUAL,
            T_IS_IDENTICAL,
            T_IS_NOT_IDENTICAL,
            T_IS_SMALLER_OR_EQUAL,
            T_IS_GREATER_OR_EQUAL,
            T_BOOLEAN_AND,
            T_BOOLEAN_OR,
            T_LOGICAL_AND,
            T_LOGICAL_OR,
        ];
        $valueTokens = [
            T_VARIABLE,
            T_CONSTANT_ENCAPSED_STRING,
            T_LNUMBER,
            T_DNUMBER,
            T_STRING,
        ];

        $afterValue = false;

        foreach (PhpToken::tokenize('<?php ' . $condition) as $index => $token) {
            if ($index === 0 || $token->is(T_WHITESPACE)) {
                continue;
            }

            if ($token->text === '(') {
                // Une parenthèse après une valeur indiquerait un appel de fonction.
                if ($afterValue) {
                    return false;
                }
            } elseif ($token->is(T_STRING)) {
                if (! in_array(strtolower($token->text), ['true', 'false', 'null'], true)) {
                    return false;
                }
            } elseif ($token->is(T_VARIABLE)) {
                if ($token->text === '$this') {
                    return false;
                }
            } elseif (! $token->is($allowedTokens) && ! in_array($token->text, [')', '<', '>', '!', '+', '-', '*', '/', '%'], true)) {
                return false;
            }

            $afterValue = $token->is($valueTokens) || $token->text === ')';
        }

        return true;
    }

    /**
     * Redéfinit les délimiteurs des variables de substitution.
     */
    public function setDelimiters(string $leftDelimiter = '{', string $rightDelimiter = '}'): static
    {
        $this->leftDelimiter  = $leftDelimiter;
        $this->rightDelimiter = $rightDelimiter;

        return $this;
    }

    /**
     * Redéfinit les délimiteurs des expressions conditionnelles.
     */
    public function setConditionalDelimiters(string $leftDelimiter = '{', string $rightDelimiter = '}'): static
    {
        $this->leftConditionalDelimiter  = $leftDelimiter;
        $this->rightConditionalDelimiter = $rightDelimiter;

        return $this;
    }

    /**
     * Gère le remplacement d'une pseudo-variable par sa valeur réelle,
     * en vérifiant l'échappement des accolades.
     */
    protected function replaceSingle(array|string $pattern, string $content, string $template, bool $escape = false): string
    {
        $content = (string) $content;

        // Active la protection pour les scalaires, mais pas pour les paires assemblées.
        // Protège les données scalaires même lorsque {! !} désactive l'échappement ci-dessous.
        $protectReplacement = $escape;

        // Remplace le contenu dans le template
        return preg_replace_callback($pattern, function ($matches) use ($content, $escape, $protectReplacement): string {
            // Vérifie la syntaxe {! !} pour ne pas échapper cette variable.
            if (
                str_starts_with($matches[0], $this->leftDelimiter . '!')
                && substr($matches[0], -1 - strlen($this->rightDelimiter)) === '!' . $this->rightDelimiter
            ) {
                $escape = false;
            }

            $replacement = $this->prepareReplacement($matches, $content, $escape);

            if (! $protectReplacement || $this->replacementTokenPrefix === null) {
                return $replacement;
            }

            return $this->protectReplacement($replacement);
        }, (string) $template);
    }

    /**
     * Garde les données rendues opaques jusqu'à la fin complète du traitement du template.
     */
    private function protectReplacement(string $replacement): string
    {
        if ($this->replacementTokenPrefix === null) {
            return $replacement;
        }

        $token                           = "\x1A{$this->replacementTokenPrefix}:" . count($this->replacementTokens) . "\x1A";
        $this->replacementTokens[$token] = $replacement;

        return $token;
    }

    /**
     * Callback utilisé pendant parse() pour appliquer les filtres à la valeur.
     */
    protected function prepareReplacement(array $matches, string $replace, bool $escape = true): string
    {
        $orig = array_shift($matches);

        // La regex regroupe toutes les valeurs chaînées sur une ligne ; on les sépare pour les appliquer.
        $filters = (isset($matches[1]) && $matches[1] !== '') ? explode('|', $matches[1]) : [];

        if ($escape && $filters === [] && ($context = $this->shouldAddEscaping($orig))) {
            $filters[] = "esc({$context})";
        }

        return $this->applyFilters($replace, $filters);
    }

    /**
     * Vérifie le placeholder fourni dans la vue afin de déterminer s'il faut appliquer un auto-échappement.
     *
     * @return false|string
     */
    public function shouldAddEscaping(string $key)
    {
        $escape = false;

        $key = trim(str_replace(['{', '}'], '', $key));

        $dataContexts = $this->renderDataContexts ?? $this->applicableDataContexts($this->getData());

        // Si la clé dispose d'un contexte enregistré (via setData), il faut le respecter.
        if (array_key_exists($key, $dataContexts)) {
            if ($dataContexts[$key] !== 'raw') {
                return $dataContexts[$key];
            }
        }
        // Aucun pipe : il faut appliquer l'échappement par défaut
        elseif (! str_contains($key, '|')) {
            $escape = 'html';
        }
        // Si `noescape` est présent, aucun échappement n'est appliqué.
        elseif (str_contains($key, 'noescape')) {
            $escape = false;
        }
        // Si aucun filtre `esc` n'est présent, on en ajoute un par défaut.
        elseif (preg_match('/\s+esc/u', $key) !== 1) {
            $escape = 'html';
        }

        return $escape;
    }

    /**
     * Applique successivement un ensemble de filtres à $replace et retourne la chaîne modifiée.
     */
    protected function applyFilters(string $replace, array $filters): string
    {
        // Détermine les filtres demandés
        foreach ($filters as $filter) {
            // Récupère les paramètres éventuels
            preg_match('/\([\w<>=\/\\\,:.\-\s\+]+\)/u', $filter, $param);

            // Supprime les parenthèses et espaces superflus
            $param = $param !== [] ? trim($param[0], '() ') : null;

            // Les paramètres peuvent être séparés par des virgules
            if ($param !== null && $param !== '') {
                $param = explode(',', $param);

                // Nettoyage des paramètres
                foreach ($param as &$p) {
                    $p = trim($p, ' "');
                }
            } else {
                $param = [];
            }

            // Récupère le nom du filtre
            $filter = $param !== [] ? trim(strtolower(substr($filter, 0, strpos($filter, '(')))) : trim($filter);

            $this->config['filters'] ??= [];
            if (! array_key_exists($filter, $this->config['filters'])) {
                continue;
            }

            // Applique le filtre
            $replace = $this->config['filters'][$filter]($replace, ...$param);
        }

        return (string) $replace;
    }

    // Plugins

    /**
     * Analyse le template à la recherche de plugins et tente de les exécuter.
     * Les plugins sont délimités par {+ ... +}
     */
    protected function parsePlugins(string $template): string
    {
        foreach ($this->plugins as $plugin => $callable) {
            // Les balises appariées sont encapsulées dans un tableau de configuration.
            $isPair   = is_array($callable);
            $callable = $isPair ? array_shift($callable) : $callable;

            // See https://regex101.com/r/BCBBKB/1
            $pattern = $isPair
                ? '#\{\+\s*' . $plugin . '([\w=\-_:\+\s\(\)/"@.]*)?\s*\+\}(.+?)\{\+\s*/' . $plugin . '\s*\+\}#uims'
                : '#\{\+\s*' . $plugin . '([\w=\-_:\+\s\(\)/"@.]*)?\s*\+\}#uims';

            /**
             * Correspondance des paires de balises
             *
             * Chaque correspondance est un tableau :
             *   $matches[0] = chaîne complète capturée
             *   $matches[1] = chaîne des paramètres de la balise ouvrante
             *   $matches[2] = contenu entre les balises à transmettre au plugin.
             */
            if (preg_match_all($pattern, $template, $matches, PREG_SET_ORDER) < 1) {
                continue;
            }

            foreach ($matches as $match) {
                $params = [];

                preg_match_all('/([\w-]+=\"[^"]+\")|([\w-]+=[^\"\s=]+)|(\"[^"]+\")|(\S+)/u', trim($match[1]), $matchesParams);

                foreach ($matchesParams[0] as $item) {
                    $keyVal = explode('=', $item);

                    if (count($keyVal) === 2) {
                        $params[$keyVal[0]] = str_replace('"', '', $keyVal[1]);
                    } else {
                        $params[] = str_replace('"', '', $item);
                    }
                }

                $template = $isPair
                    ? str_replace($match[0], $callable($match[2], $params), $template)
                    : str_replace($match[0], $callable($params), $template);
            }
        }

        return $template;
    }

    /**
     * Rend un nouveau plugin disponible lors de l'analyse du template.
     */
    public function addPlugin(string $alias, callable $callback, bool $isPair = false): self
    {
        $this->plugins[$alias] = $isPair ? [$callback] : $callback;

        return $this;
    }

    /**
     * Supprime un plugin de la liste des plugins disponibles.
     */
    public function removePlugin(string $alias): self
    {
        unset($this->plugins[$alias]);

        return $this;
    }

    /**
     * Convertit un objet en tableau en respectant son éventuelle méthode `toArray()`.
     *
     * @param array|bool|float|int|object|string|null $value
     *
     * @return array|bool|float|int|string|null
     */
    protected function objectToArray($value)
    {
        // Les objets dotés de `toArray()` doivent être convertis avec cette méthode (ex. entités).
        if (is_object($value) && method_exists($value, 'toArray')) {
            $value = $value->toArray();
        }
        // Sinon, transtypage en tableau pour récupérer les propriétés publiques.
        elseif (is_object($value)) {
            $value = (array) $value;
        }

        return $value;
    }
}
