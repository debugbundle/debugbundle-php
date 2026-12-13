<?php

declare(strict_types=1);

namespace DebugBundle\Tests;

use PHPUnit\Framework\TestCase;

final class SecurityTest extends TestCase
{
    public function testLoginHooksOnlyPassTheDecisionAndDoNotLeakOrThrow(): void
    {
        $client = \DebugBundle\DebugBundle::security(str_repeat('2', 64), 1, 'acme');
        $bodies = [];
        $enqueue = static function (string $body) use (&$bodies): void {
            $bodies[] = $body;
            throw new \RuntimeException('queue unavailable');
        };
        $laravel = $this->createMock(\Illuminate\Contracts\Events\Dispatcher::class);
        $laravel->expects(self::once())->method('listen')
            ->with('Illuminate\\Auth\\Events\\Failed', self::isCallable())
            ->willReturnCallback(static function (string $name, callable $callback): void {
                $callback((object) ['credentials' => 'sensitive']);
            });
        self::assertTrue(\DebugBundle\Framework\LoginFailures::laravel($laravel, $client, $enqueue));
        self::assertFalse(\DebugBundle\Framework\LoginFailures::laravel($laravel, $client, $enqueue));
        $symfony = new \Symfony\Component\EventDispatcher\EventDispatcher();
        self::assertTrue(\DebugBundle\Framework\LoginFailures::symfony($symfony, $client, $enqueue));
        self::assertFalse(\DebugBundle\Framework\LoginFailures::symfony($symfony, $client, $enqueue));
        $symfony->dispatch(new \stdClass(), 'Symfony\\Component\\Security\\Http\\Event\\LoginSuccessEvent');
        $symfony->dispatch((object) ['exception'=>'sensitive'], 'Symfony\\Component\\Security\\Http\\Event\\LoginFailureEvent');
        self::assertCount(2, $bodies);
        foreach ($bodies as $body) {
            self::assertStringNotContainsString('sensitive', $body);
            self::assertStringContainsString('sign_in_failed', $body);
            self::assertStringNotContainsString('_ref', $body);
        }
    }

    public function testServerDecisions(): void
    {
        $client = \DebugBundle\DebugBundle::security(str_repeat('2', 64), 1, 'acme');
        self::assertStringContainsString('framework.decision', (string) $client->frameworkDecision('account_locked'));
        self::assertNull($client->frameworkDecision('unknown'));
        $body = $client->signInFailed('opaque-7');
        self::assertNotNull($body);
        self::assertSame(['version'=>1], $client->__debugInfo());
        self::assertNull(\DebugBundle\DebugBundle::security('invalid', 1, 'acme')->signInFailed('opaque-7'));
        self::assertStringContainsString('384daec88bf9ab16f35e05ca7b50954529d67e194db4d0cf6458c12c045a0da5', (string) $body);
        self::assertStringNotContainsString('opaque-7', (string) $body);
        self::assertStringNotContainsString('account_ref', (string) $client->signInFailed());
        self::assertNull($client->accessDenied('actor', 'other'));
        self::assertNotNull($client->accessDenied('actor', 'data_export'));
        self::assertNotNull($client->credentialRevokedUse('id'));
        self::assertNull($client->signInFailed('person@example.org'));

        $frameworkOnly = \DebugBundle\DebugBundle::security();
        self::assertTrue($frameworkOnly->isReady());
        self::assertStringContainsString('framework.decision', (string) $frameworkOnly->frameworkDecision('sign_in_failed'));
        self::assertNotNull($frameworkOnly->signInFailed());
        self::assertNull($frameworkOnly->signInFailed('opaque-7'));
        self::assertNull($frameworkOnly->accessDenied('actor', 'data_export'));
        self::assertNull($frameworkOnly->credentialRevokedUse('id'));

        $invalid = \DebugBundle\DebugBundle::security('bad', 1, 'acme');
        self::assertFalse($invalid->isReady());
        $dispatcher = new \Symfony\Component\EventDispatcher\EventDispatcher();
        self::assertFalse(\DebugBundle\Framework\LoginFailures::symfony($dispatcher, $invalid, static function (): void {}));
        self::assertTrue(\DebugBundle\Framework\LoginFailures::symfony($dispatcher, $frameworkOnly, static function (): void {}));
    }
}
