<?php

declare(strict_types=1);

namespace DebugBundle\Tests;

use DebugBundle\DebugBundleSdk;
use DebugBundle\Tests\Support\FakeTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use PHPUnit\Framework\TestCase;

final class HooksTest extends TestCase
{
    private ?DebugBundleSdk $sdk = null;

    /** @return iterable<string, array{int}> */
    public static function maskedSeverities(): iterable
    {
        foreach ([E_WARNING, E_NOTICE, E_DEPRECATED, E_USER_WARNING, E_USER_NOTICE, E_USER_DEPRECATED] as $severity) {
            yield (string) $severity => [$severity];
        }
    }

    #[DataProvider('maskedSeverities')]
    public function testErrorHookRespectsCurrentReportingMask(int $severity): void
    {
        $transport = $this->initializeSdk();
        $handler = set_error_handler(static fn () => false);
        restore_error_handler();
        self::assertIsCallable($handler);
        $previous = error_reporting();
        try {
            error_reporting(E_ALL & ~$severity);
            self::assertFalse($handler($severity, 'masked', __FILE__, __LINE__));
            $this->sdk?->flush();
            self::assertCount(0, $transport->calls);
            error_reporting(E_ALL);
            self::assertFalse($handler($severity, 'enabled', __FILE__, __LINE__));
            $this->sdk?->flush();
            self::assertSame('enabled', $transport->calls[0]['events'][0]['payload']['message']);
        } finally {
            error_reporting($previous);
        }
    }

    #[WithoutErrorHandler]
    public function testAtOperatorSuppressesNativeAndUserWarnings(): void
    {
        $transport = $this->initializeSdk();
        $previous = error_reporting(E_ALL);
        try {
            @trigger_error('suppressed user warning', E_USER_WARNING);
            @fopen(__DIR__ . '/missing-suppressed-error-fixture', 'r');
            $this->sdk?->flush();
            self::assertSame([], $transport->calls);
        } finally {
            error_reporting($previous);
            error_clear_last();
        }
    }

    public function testReportingMaskDoesNotDisableExplicitCaptureOrFatalShutdown(): void
    {
        $transport = $this->initializeSdk();
        $previous = error_reporting(0);
        try {
            $this->sdk?->captureException(new \RuntimeException('explicit'));
            $method = (new \ReflectionClass(DebugBundleSdk::class))->getMethod('handleShutdown');
            $method->invoke($this->sdk, ['type' => E_ERROR, 'message' => 'fatal', 'file' => __FILE__, 'line' => __LINE__]);
            self::assertSame(['explicit', 'fatal'], array_column(array_column($transport->calls[0]['events'], 'payload'), 'message'));
        } finally {
            error_reporting($previous);
        }
    }

    private function initializeSdk(): FakeTransport
    {
        $transport = new FakeTransport();
        $this->sdk = new DebugBundleSdk($transport);
        $this->sdk->init(['projectToken' => 'dbundle_proj_test', 'service' => 'hooks-test', 'environment' => 'production']);
        return $transport;
    }

    protected function tearDown(): void
    {
        $this->sdk?->reset();
        $this->sdk = null;

        parent::tearDown();
    }

    public function testCaptureErrorsHooksSetErrorHandlerAndCapturesError(): void
    {
        $previous = error_reporting(E_ALL);
        $transport = new FakeTransport();
        $sdk = new DebugBundleSdk($transport);
        $this->sdk = $sdk;
        $sdk->init([
            'projectToken' => 'dbundle_proj_test',
            'service' => 'checkout-api',
            'environment' => 'production',
        ]);

        $sdk->captureErrors();
        $registeredHandler = set_error_handler(static fn () => false);
        restore_error_handler();

        self::assertIsCallable($registeredHandler);
        try {
            $registeredHandler(E_USER_WARNING, 'boom', __FILE__, __LINE__);
        } finally {
            error_reporting($previous);
        }
        $sdk->flush();

        self::assertSame('backend_exception', $transport->calls[0]['events'][0]['event_type']);
        self::assertSame('boom', $transport->calls[0]['events'][0]['payload']['message']);

    }

    public function testCaptureExceptionsHooksSetExceptionHandlerAndCapturesException(): void
    {
        $transport = new FakeTransport();
        $sdk = new DebugBundleSdk($transport);
        $this->sdk = $sdk;
        $sdk->init([
            'projectToken' => 'dbundle_proj_test',
            'service' => 'checkout-api',
            'environment' => 'production',
        ]);

        $sdk->captureExceptions();
        $registeredHandler = set_exception_handler(static fn () => null);
        restore_exception_handler();

        self::assertIsCallable($registeredHandler);
        $error = new \RuntimeException('uncaught');
        $rethrown = null;
        try {
            $registeredHandler($error);
        } catch (\Throwable $caught) {
            $rethrown = $caught;
        }
        $sdk->flush();

        self::assertSame($error, $rethrown);
        self::assertSame('backend_exception', $transport->calls[0]['events'][0]['event_type']);
        self::assertSame('uncaught', $transport->calls[0]['events'][0]['payload']['message']);

    }

    public function testCaptureShutdownFlushesBufferedEventsOnFatalError(): void
    {
        $transport = new FakeTransport();
        $sdk = new DebugBundleSdk($transport);
        $this->sdk = $sdk;
        $sdk->init([
            'projectToken' => 'dbundle_proj_test',
            'service' => 'checkout-api',
            'environment' => 'production',
        ]);

        $sdk->captureShutdown();

        $reflection = new \ReflectionClass($sdk);
        $method = $reflection->getMethod('handleShutdown');
        $method->invoke($sdk, [
            'type' => E_ERROR,
            'message' => 'fatal shutdown',
            'file' => __FILE__,
            'line' => __LINE__,
        ]);

        self::assertCount(1, $transport->calls);
        self::assertSame('fatal shutdown', $transport->calls[0]['events'][0]['payload']['message']);
    }

    public function testCaptureExceptionsChainsPreviousHandlerAndRestoresOnReset(): void
    {
        $chained = [];
        $previous = static function (\Throwable $error) use (&$chained): void {
            $chained[] = $error;
        };
        set_exception_handler($previous);

        try {
            $transport = new FakeTransport();
            $sdk = new DebugBundleSdk($transport);
            $this->sdk = $sdk;
            $sdk->init([
                'projectToken' => 'dbundle_proj_test',
                'service' => 'checkout-api',
                'environment' => 'production',
            ]);

            $registeredHandler = set_exception_handler(static fn () => null);
            restore_exception_handler();
            self::assertIsCallable($registeredHandler);

            $error = new \RuntimeException('chained exception');
            $registeredHandler($error);
            $sdk->flush();

            self::assertSame([$error], $chained);
            self::assertCount(1, $transport->calls);
            self::assertSame('chained exception', $transport->calls[0]['events'][0]['payload']['message']);

            $sdk->reset();
            $this->sdk = null;

            $afterReset = set_exception_handler(static fn () => null);
            restore_exception_handler();
            self::assertSame($previous, $afterReset);
        } finally {
            restore_exception_handler();
        }
    }

    public function testUncaughtExceptionWithoutPreviousHandlerStillRunsPhpDefaultFatalHandling(): void
    {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        $script = sprintf(
            'require %s; '
            . '$t = new class implements \DebugBundle\Transport\TransportInterface { '
            . '  public function send(array $r): \DebugBundle\Transport\TransportResponse { '
            . '    echo "CAPTURED:" . ($r["events"][0]["payload"]["message"] ?? "") . "\n"; '
            . '    return new \DebugBundle\Transport\TransportResponse(202, null, ["accepted" => 1, "rejected" => 0, "errors" => []]); '
            . '  } '
            . '}; '
            . '$sdk = new \DebugBundle\DebugBundleSdk($t); '
            . '$sdk->init(["projectToken" => "dbundle_proj_test"]); '
            . 'throw new \RuntimeException("uncaught fatal");',
            var_export($autoload, true)
        );
        [$exitCode, $stdout, $stderr] = $this->runPhpSnippet($script);

        self::assertNotSame(0, $exitCode);
        self::assertStringContainsString('CAPTURED:uncaught fatal', $stdout);
        self::assertStringContainsString('uncaught fatal', $stdout . $stderr);
    }

    public function testShutdownCallsFastCgiFinishRequestBeforeNetworkFlush(): void
    {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        $script = sprintf(
            'require %s; '
            . '$GLOBALS["order"] = []; '
            . 'function fastcgi_finish_request(): bool { $GLOBALS["order"][] = "fastcgi_finish_request"; return true; } '
            . '$t = new class implements \DebugBundle\Transport\TransportInterface { '
            . '  public function send(array $r): \DebugBundle\Transport\TransportResponse { '
            . '    $GLOBALS["order"][] = "transport_send"; '
            . '    echo implode(",", $GLOBALS["order"]); '
            . '    return new \DebugBundle\Transport\TransportResponse(202, null, ["accepted" => 1, "rejected" => 0, "errors" => []]); '
            . '  } '
            . '}; '
            . '$sdk = new \DebugBundle\DebugBundleSdk($t); '
            . '$sdk->init(["projectToken" => "dbundle_proj_test"]); '
            . '$sdk->captureLog("shutdown order", "error");',
            var_export($autoload, true)
        );
        [$exitCode, $stdout, $stderr] = $this->runPhpSnippet($script);

        self::assertSame(0, $exitCode, $stderr);
        self::assertSame('fastcgi_finish_request,transport_send', trim($stdout));
    }

    public function testShutdownStillFlushesIfFastCgiFinishRequestThrows(): void
    {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        $script = sprintf(
            'require %s; '
            . 'function fastcgi_finish_request(): bool { throw new \RuntimeException("fpm error"); } '
            . '$t = new class implements \DebugBundle\Transport\TransportInterface { '
            . '  public function send(array $r): \DebugBundle\Transport\TransportResponse { '
            . '    echo "FLUSHED:" . ($r["events"][0]["payload"]["message"] ?? ""); '
            . '    return new \DebugBundle\Transport\TransportResponse(202, null, ["accepted" => 1, "rejected" => 0, "errors" => []]); '
            . '  } '
            . '}; '
            . '$sdk = new \DebugBundle\DebugBundleSdk($t); '
            . '$sdk->init(["projectToken" => "dbundle_proj_test"]); '
            . '$sdk->captureLog("resilient shutdown", "error");',
            var_export($autoload, true)
        );
        [$exitCode, $stdout, $stderr] = $this->runPhpSnippet($script);

        self::assertSame(0, $exitCode, $stderr);
        self::assertSame('FLUSHED:resilient shutdown', trim($stdout));
    }

    /** @return array{int, string, string} */
    private function runPhpSnippet(string $code): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=1'], $descriptors, $pipes);
        self::assertIsResource($process);
        fwrite($pipes[0], "<?php\n" . $code);
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        return [$exitCode, $stdout, $stderr];
    }
}
