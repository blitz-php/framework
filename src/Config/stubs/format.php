<?php

/**
 * --------------------------------------------------------------------------
 * Configuration des formateurs de données
 * --------------------------------------------------------------------------
 *
 * Ce fichier permet d'enregistrer vos propres formateurs (ou de remplacer
 * ceux fournis par défaut) ainsi que leurs options d'instanciation.
 */

use BlitzPHP\Formatter\Formatter;
use BlitzPHP\Formatter\FormatterInterface;

return [
    /**
     * Format par défaut utilisé lorsque la façade Formatter est appelée directement.
     */
    'default' => 'json',

    /**
     * Correspondance type MIME / alias => classe, instance ou factory callable
     *
     * @var array<string, callable|FormatterInterface|string>
     */
    'formatters' => Formatter::DEFAULT_FORMATTERS,

    /**
     * Options par défaut passées au constructeur (ou à la factory) de chaque formateur.
     *
     * Exemple :
     * 'options' => [
     *     'application/json' => ['flags' => JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT],
     *     'text/csv'         => ['delimiter' => ';', 'useBom' => true],
     * ],
     *
     * @var array<string, array<int|string, mixed>>
     */
    'options' => [],
];
