<?php

declare(strict_types=1);

namespace DebugBundle\Framework;

use DebugBundle\SecurityEvents;
use Illuminate\Contracts\Events\Dispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/** Bind once to a login dispatcher for its lifetime. Never inspect event arguments. */
final class LoginFailures
{
    /** @var \WeakMap<object, bool>|null */
    private static ?\WeakMap $registered = null;

    /** @param callable(string): void $enqueue */
    public static function laravel(Dispatcher $events, SecurityEvents $client, callable $enqueue): bool
    {
        return self::register($events, $client, $enqueue);
    }

    /** @param callable(string): void $enqueue */
    public static function symfony(EventDispatcherInterface $events, SecurityEvents $client, callable $enqueue): bool
    {
        return self::register($events, $client, $enqueue);
    }

    /** @param callable(string): void $enqueue */
    private static function register(Dispatcher|EventDispatcherInterface $events, SecurityEvents $client, callable $enqueue): bool
    {
        self::$registered ??= new \WeakMap();
        if (isset(self::$registered[$events]) || !$client->isReady()) {
            return false;
        }
        $listener = static function () use ($client, $enqueue): void {
            try {
                $body = $client->frameworkDecision('sign_in_failed');
                if ($body !== null) {
                    $enqueue($body);
                }
            } catch (\Throwable) {
                // A failed telemetry queue must not affect login.
            }
        };
        try {
            if ($events instanceof Dispatcher) {
                $events->listen('Illuminate\\Auth\\Events\\Failed', $listener);
            } else {
                $events->addListener('Symfony\\Component\\Security\\Http\\Event\\LoginFailureEvent', $listener);
            }
            self::$registered[$events] = true;
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
