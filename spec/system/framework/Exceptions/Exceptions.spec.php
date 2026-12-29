<?php

/**
 * This file is part of Blitz PHP framework.
 *
 * (c) 2022 Dimitri Sitchet Tomkeu <devcode.dst@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use BlitzPHP\Exceptions\AlertError;
use BlitzPHP\Exceptions\AuthorizationException;
use BlitzPHP\Exceptions\BadRequestException;
use BlitzPHP\Exceptions\CLIException;
use BlitzPHP\Exceptions\ConfigException;
use BlitzPHP\Exceptions\CriticalError;
use BlitzPHP\Exceptions\EmergencyError;
use BlitzPHP\Exceptions\EncryptionException;
use BlitzPHP\Exceptions\FormatException;
use BlitzPHP\Exceptions\FrameworkException;
use BlitzPHP\Exceptions\HashingException;
use BlitzPHP\Exceptions\HoneypotException;
use BlitzPHP\Exceptions\HttpException;
use BlitzPHP\Exceptions\LoadException;
use BlitzPHP\Exceptions\LockException;
use BlitzPHP\Exceptions\MailException;
use BlitzPHP\Exceptions\MethodNotFoundException;
use BlitzPHP\Exceptions\PageNotFoundException;
use BlitzPHP\Exceptions\PublisherException;
use BlitzPHP\Exceptions\RateLimitExceededException;
use BlitzPHP\Exceptions\RouterException;
use BlitzPHP\Exceptions\RuntimeException;
use BlitzPHP\Exceptions\TokenMismatchException;
use BlitzPHP\Exceptions\UnknownOptionException;
use BlitzPHP\Exceptions\ValidationException;
use BlitzPHP\Exceptions\ViewException;

use function Kahlan\expect;

describe('Exceptions / Factories', function (): void {
    it('Construit Authorization, BadRequest, CLI et Config exceptions', function (): void {
        expect(AuthorizationException::deny('Denied'))->toBeAnInstanceOf(AuthorizationException::class);
        expect(new BadRequestException('Bad'))->toBeAnInstanceOf(BadRequestException::class);
        expect(CLIException::invalidColor('fg', 'pink'))->toBeAnInstanceOf(CLIException::class);
        expect(CLIException::invalidCommand('foo'))->toBeAnInstanceOf(CLIException::class);
        expect(CLIException::commandNotFound('bar'))->toBeAnInstanceOf(CLIException::class);
        expect(ConfigException::disabledMigrations())->toBeAnInstanceOf(ConfigException::class);
        expect(ConfigException::configDontExist('db', 'database.php'))->toBeAnInstanceOf(ConfigException::class);
        expect(ConfigException::fileDontExist('db'))->toBeAnInstanceOf(ConfigException::class);
        expect(ConfigException::notFound('app.foo'))->toBeAnInstanceOf(ConfigException::class);
        expect(ConfigException::viewAdapterConfigNotFound('twig'))->toBeAnInstanceOf(ConfigException::class);
    });

    it('Construit Encryption, Format, Framework, Hashing, Honeypot et Http exceptions', function (): void {
        expect(EncryptionException::noDriverRequested())->toBeAnInstanceOf(EncryptionException::class);
        expect(EncryptionException::noHandlerAvailable('sodium'))->toBeAnInstanceOf(EncryptionException::class);
        expect(EncryptionException::unKnownHandler('foo'))->toBeAnInstanceOf(EncryptionException::class);
        expect(EncryptionException::needsStarterKey())->toBeAnInstanceOf(EncryptionException::class);
        expect(EncryptionException::authenticationFailed())->toBeAnInstanceOf(EncryptionException::class);
        expect(EncryptionException::encryptionFailed())->toBeAnInstanceOf(EncryptionException::class);

        expect(FormatException::invalidFormatter('Foo'))->toBeAnInstanceOf(FormatException::class);
        expect(FormatException::invalidJSON('syntax'))->toBeAnInstanceOf(FormatException::class);
        expect(FormatException::invalidXml('syntax'))->toBeAnInstanceOf(FormatException::class);
        expect(FormatException::invalidCsv('columns'))->toBeAnInstanceOf(FormatException::class);
        expect(FormatException::invalidMime('text/foo'))->toBeAnInstanceOf(FormatException::class);
        expect(FormatException::missingExtension())->toBeAnInstanceOf(FormatException::class);
        expect(FormatException::missingExtension('dom'))->toBeAnInstanceOf(FormatException::class);
        expect(FormatException::circularReference(stdClass::class))->toBeAnInstanceOf(FormatException::class);
        expect(FormatException::maxDepthExceeded(512))->toBeAnInstanceOf(FormatException::class);
        expect(FormatException::unsupportedType('resource'))->toBeAnInstanceOf(FormatException::class);
        expect(FormatException::encodingFailed('xml', 'error'))->toBeAnInstanceOf(FormatException::class);

        expect(FrameworkException::enabledZlibOutputCompression())->toBeAnInstanceOf(FrameworkException::class);
        expect(FrameworkException::invalidDirectory('/tmp/x'))->toBeAnInstanceOf(FrameworkException::class);
        expect(FrameworkException::invalidFile('/tmp/x'))->toBeAnInstanceOf(FrameworkException::class);
        expect(FrameworkException::copyError('/tmp/x'))->toBeAnInstanceOf(FrameworkException::class);
        expect(FrameworkException::missingExtension('mbstring'))->toBeAnInstanceOf(FrameworkException::class);
        expect(FrameworkException::noHandlers('Cache'))->toBeAnInstanceOf(FrameworkException::class);
        expect(FrameworkException::fabricatorCreateFailed('users', 'err'))->toBeAnInstanceOf(FrameworkException::class);

        expect(new HashingException('hash'))->toBeAnInstanceOf(HashingException::class);
        expect(HoneypotException::noTemplate())->toBeAnInstanceOf(HoneypotException::class);
        expect(HoneypotException::noNameField())->toBeAnInstanceOf(HoneypotException::class);
        expect(HoneypotException::isBot())->toBeAnInstanceOf(HoneypotException::class);

        expect(HttpException::methodNotAllowed('PATCH'))->toBeAnInstanceOf(MethodNotFoundException::class);
        expect(HttpException::invalidStatusCode(999))->toBeAnInstanceOf(HttpException::class);
        expect(HttpException::unkownStatusCode(999))->toBeAnInstanceOf(HttpException::class);
        expect(HttpException::invalidRedirectRoute('nope'))->toBeAnInstanceOf(HttpException::class);
        expect(HttpException::badRequest())->toBeAnInstanceOf(HttpException::class);
        expect(HttpException::unableToParseURI('http://:::'))->toBeAnInstanceOf(HttpException::class);
        expect(HttpException::uriSegmentOutOfRange(5))->toBeAnInstanceOf(HttpException::class);
        expect(HttpException::invalidPort(99999))->toBeAnInstanceOf(HttpException::class);
        expect(HttpException::malformedQueryString())->toBeAnInstanceOf(HttpException::class);
    });

    it('Construit Load, Lock, Mail, PageNotFound, Publisher, Router, View et erreurs diverses', function (): void {
        expect(LoadException::fileNotFound('a.php'))->toBeAnInstanceOf(LoadException::class);
        expect(LoadException::helperNotFound('h'))->toBeAnInstanceOf(LoadException::class);
        expect(LoadException::libraryNotFound('l'))->toBeAnInstanceOf(LoadException::class);
        expect(LoadException::libraryDontExist('l'))->toBeAnInstanceOf(LoadException::class);
        expect(LoadException::modelNotFound('m'))->toBeAnInstanceOf(LoadException::class);
        expect(LoadException::modelDontExist('m', 'p'))->toBeAnInstanceOf(LoadException::class);
        expect(LoadException::langNotFound('fr'))->toBeAnInstanceOf(LoadException::class);
        expect(LoadException::controllerNotFound('c', 'p'))->toBeAnInstanceOf(LoadException::class);
        expect(LoadException::controllerDontExist('c', 'p'))->toBeAnInstanceOf(LoadException::class);
        expect(LoadException::providersDefinitionDontExist('p'))->toBeAnInstanceOf(LoadException::class);

        expect(LockException::unsupportedHandler('x'))->toBeAnInstanceOf(LockException::class);
        expect(LockException::forMissingExtension('redis', 'redis'))->toBeAnInstanceOf(LockException::class);
        expect(LockException::invalidResource())->toBeAnInstanceOf(LockException::class);
        expect(LockException::invalidTtl())->toBeAnInstanceOf(LockException::class);
        expect(LockException::invalidOwner())->toBeAnInstanceOf(LockException::class);

        expect(MailException::invalidConfig('bad'))->toBeAnInstanceOf(MailException::class);
        expect(MailException::sendFailed('fail'))->toBeAnInstanceOf(MailException::class);
        expect(MailException::validationFailed(['to' => 'req']))->toBeAnInstanceOf(MailException::class);
        expect(MailException::invalidAttachment('a.pdf', 'missing'))->toBeAnInstanceOf(MailException::class);

        expect(PageNotFoundException::pageNotFound('404'))->toBeAnInstanceOf(PageNotFoundException::class);
        expect(PageNotFoundException::emptyController())->toBeAnInstanceOf(PageNotFoundException::class);
        expect(PageNotFoundException::controllerNotFound('C', 'm'))->toBeAnInstanceOf(PageNotFoundException::class);
        expect(PageNotFoundException::methodNotFound('m'))->toBeAnInstanceOf(PageNotFoundException::class);
        expect(PageNotFoundException::localeNotSupported('xx'))->toBeAnInstanceOf(PageNotFoundException::class);

        expect(PublisherException::collision(__FILE__, __FILE__))->toBeAnInstanceOf(PublisherException::class);
        expect(PublisherException::destinationNotAllowed('d'))->toBeAnInstanceOf(PublisherException::class);
        expect(PublisherException::fileNotAllowed('f', 'd', '*'))->toBeAnInstanceOf(PublisherException::class);

        expect(RouterException::invalidParameterType())->toBeAnInstanceOf(RouterException::class);
        expect(RouterException::missingDefaultRoute())->toBeAnInstanceOf(RouterException::class);
        expect(RouterException::controllerNotFound('C', 'm'))->toBeAnInstanceOf(RouterException::class);
        expect(RouterException::actionNotDefined('a'))->toBeAnInstanceOf(RouterException::class);
        expect(RouterException::invalidRoute('r'))->toBeAnInstanceOf(RouterException::class);
        expect(RouterException::dynamicController('h'))->toBeAnInstanceOf(RouterException::class);
        expect(RouterException::invalidControllerName('h'))->toBeAnInstanceOf(RouterException::class);

        expect(ViewException::invalidComponentMethod('C', 'm'))->toBeAnInstanceOf(ViewException::class);
        expect(ViewException::missingComponentParameters('C', 'm'))->toBeAnInstanceOf(ViewException::class);
        expect(ViewException::invalidComponentParameter('k'))->toBeAnInstanceOf(ViewException::class);
        expect(ViewException::noComponentClass())->toBeAnInstanceOf(ViewException::class);
        expect(ViewException::invalidComponentClass('C'))->toBeAnInstanceOf(ViewException::class);
        expect(ViewException::tagSyntaxError('tag'))->toBeAnInstanceOf(ViewException::class);
        expect(ViewException::invalidDecorator('D'))->toBeAnInstanceOf(ViewException::class);
        expect(ViewException::restrictedConditional('if'))->toBeAnInstanceOf(ViewException::class);

        expect(new AlertError('a'))->toBeAnInstanceOf(AlertError::class);
        expect(new CriticalError('c'))->toBeAnInstanceOf(CriticalError::class);
        expect(new EmergencyError('e'))->toBeAnInstanceOf(EmergencyError::class);
        expect(new RateLimitExceededException(60))->toBeAnInstanceOf(RateLimitExceededException::class);
        expect(new RuntimeException('rt'))->toBeAnInstanceOf(RuntimeException::class);
        expect(new TokenMismatchException('csrf'))->toBeAnInstanceOf(TokenMismatchException::class);
        expect(new UnknownOptionException('bad', 'opt'))->toBeAnInstanceOf(UnknownOptionException::class);
        expect(new ValidationException('val'))->toBeAnInstanceOf(ValidationException::class);
    });
});
