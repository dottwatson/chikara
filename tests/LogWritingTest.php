<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\Logging\Channel;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\NullHandler;
use PHPUnit\Framework\Attributes\Test;

class LogWritingTest extends TestCase
{
    #[Test]
    public function test_boot_registers_a_daily_channel_kept_for_fourteen_days(): void
    {
        $channel = config('logging.channels.chikara');

        $this->assertSame('daily', $channel['driver']);
        $this->assertSame(storage_path('logs/chikara.log'), $channel['path']);
        $this->assertSame('debug', $channel['level']);
        $this->assertSame(14, $channel['days']);
        $this->assertArrayNotHasKey('max_files', $channel);
    }

    #[Test]
    public function test_configured_retention_is_stored_as_channel_days(): void
    {
        config(['chikara.log.retention' => 30]);

        $this->clearRegisteredChikaraChannel();

        Channel::register();

        $channel = config('logging.channels.chikara');

        $this->assertSame('daily', $channel['driver']);
        $this->assertSame(30, $channel['days']);
        $this->assertArrayNotHasKey('max_files', $channel);
    }

    #[Test]
    public function test_disabled_log_uses_a_null_driver_and_writes_nothing(): void
    {
        config(['chikara.log.enabled' => false]);

        $storageLogsBefore = $this->storageChikaraLogFiles();

        $this->clearRegisteredChikaraChannel();

        Channel::register();

        Log::channel('chikara')->debug('chikara disabled probe');

        $channel = config('logging.channels.chikara');

        if ($channel['driver'] === 'monolog') {
            $this->assertSame(NullHandler::class, $channel['handler']);
        } else {
            $this->assertSame('null', $channel['driver']);
        }

        $this->assertSame('debug', $channel['level']);
        $this->assertInstanceOf(NullHandler::class, Log::channel('chikara')->getLogger()->getHandlers()[0]);
        $this->assertSame($storageLogsBefore, $this->storageChikaraLogFiles());
    }

    #[Test]
    public function test_a_write_creates_a_dated_file_in_the_given_directory(): void
    {
        $directory = sys_get_temp_dir().'/chikara-log-'.bin2hex(random_bytes(4));
        mkdir($directory);

        $logger = null;
        $storageLogsBefore = $this->storageChikaraLogFiles();

        try {
            $this->clearRegisteredChikaraChannel();

            Channel::register($directory.'/chikara.log');

            $logger = Log::channel('chikara');
            $logger->info('chikara channel probe');

            $files = glob($directory.'/chikara-*.log') ?: [];

            $this->assertSame($directory.'/chikara.log', config('logging.channels.chikara.path'));
            $this->assertCount(1, $files);
            $this->assertMatchesRegularExpression('/^chikara-\d{4}-\d{2}-\d{2}\.log$/', basename($files[0]));
            $this->assertStringContainsString('chikara channel probe', (string) file_get_contents($files[0]));
            $this->assertSame($storageLogsBefore, $this->storageChikaraLogFiles());
        } finally {
            if ($logger !== null) {
                foreach ($logger->getLogger()->getHandlers() as $handler) {
                    $handler->close();
                }

                Log::forgetChannel('chikara');
            }

            foreach (glob($directory.'/*') ?: [] as $file) {
                unlink($file);
            }

            rmdir($directory);
        }
    }

    #[Test]
    public function test_log_info_writes_an_info_line_in_the_daily_file(): void
    {
        $contents = $this->withIsolatedChikaraLog(function (): void {
            Chikara::logInfo('info probe');
        });

        $this->assertStringContainsString('.INFO: info probe', $contents);
    }

    #[Test]
    public function test_log_writes_a_debug_line(): void
    {
        $contents = $this->withIsolatedChikaraLog(function (): void {
            Chikara::log('debug level probe');
        });

        $this->assertStringContainsString('.DEBUG: debug level probe', $contents);
    }

    #[Test]
    public function test_log_writes_at_the_configured_channel_level(): void
    {
        $contents = $this->withIsolatedChikaraLog(function (): void {
            config(['logging.channels.'.Channel::NAME.'.level' => 'error']);

            Chikara::log('configured level probe');
        });

        $this->assertStringContainsString('.ERROR: configured level probe', $contents);
    }

    #[Test]
    public function test_log_falls_back_to_debug_when_the_channel_level_is_missing(): void
    {
        $contents = $this->withIsolatedChikaraLog(function (): void {
            $logging = config('logging');
            unset($logging['channels'][Channel::NAME]['level']);
            config(['logging' => $logging]);

            Chikara::log('fallback probe');
        });

        $this->assertStringContainsString('.DEBUG: fallback probe', $contents);
    }

    #[Test]
    public function test_log_debug_warning_and_error_write_their_levels(): void
    {
        $contents = $this->withIsolatedChikaraLog(function (): void {
            Chikara::logDebug('debug probe');
            Chikara::logWarning('warning probe');
            Chikara::logError('error probe');
        });

        $this->assertStringContainsString('.DEBUG: debug probe', $contents);
        $this->assertStringContainsString('.WARNING: warning probe', $contents);
        $this->assertStringContainsString('.ERROR: error probe', $contents);
    }

    #[Test]
    public function test_disabled_log_error_does_not_create_a_file(): void
    {
        $savedLog = config('chikara.log');
        $savedChannel = config('logging.channels.'.Channel::NAME);
        $directory = sys_get_temp_dir().'/chikara-log-'.bin2hex(random_bytes(4));
        mkdir($directory);

        $storageLogsBefore = $this->storageChikaraLogFiles();

        try {
            config(['chikara.log.enabled' => false]);

            $this->clearRegisteredChikaraChannel();

            Channel::register($directory.'/chikara.log');

            Chikara::logError('disabled error probe');

            $this->assertSame([], glob($directory.'/*') ?: []);
            $this->assertSame($storageLogsBefore, $this->storageChikaraLogFiles());
        } finally {
            $this->closeChikaraChannel();

            foreach (glob($directory.'/*') ?: [] as $file) {
                unlink($file);
            }

            rmdir($directory);

            config([
                'chikara.log' => $savedLog,
                'logging.channels.'.Channel::NAME => $savedChannel,
            ]);

            Log::forgetChannel(Channel::NAME);
        }
    }

    /**
     * @param  callable(): void  $write
     */
    private function withIsolatedChikaraLog(callable $write): string
    {
        $savedLog = config('chikara.log');
        $savedChannel = config('logging.channels.'.Channel::NAME);
        $directory = sys_get_temp_dir().'/chikara-log-'.bin2hex(random_bytes(4));
        mkdir($directory);
        $storageLogsBefore = $this->storageChikaraLogFiles();

        try {
            $this->clearRegisteredChikaraChannel();

            Channel::register($directory.'/chikara.log');

            $write();

            $files = glob($directory.'/chikara-*.log') ?: [];

            $this->assertCount(1, $files);
            $this->assertMatchesRegularExpression('/^chikara-\d{4}-\d{2}-\d{2}\.log$/', basename($files[0]));
            $this->assertSame($storageLogsBefore, $this->storageChikaraLogFiles());

            return (string) file_get_contents($files[0]);
        } finally {
            $this->closeChikaraChannel();

            foreach (glob($directory.'/*') ?: [] as $file) {
                unlink($file);
            }

            rmdir($directory);

            config([
                'chikara.log' => $savedLog,
                'logging.channels.'.Channel::NAME => $savedChannel,
            ]);

            Log::forgetChannel(Channel::NAME);
        }
    }

    /**
     * @return list<string>
     */
    private function storageChikaraLogFiles(): array
    {
        return glob(storage_path('logs/chikara*.log')) ?: [];
    }

    private function clearRegisteredChikaraChannel(): void
    {
        config(['logging.channels.chikara' => null]);
        Log::forgetChannel(Channel::NAME);
    }

    private function closeChikaraChannel(): void
    {
        $logger = Log::channel(Channel::NAME);

        foreach ($logger->getLogger()->getHandlers() as $handler) {
            $handler->close();
        }

        Log::forgetChannel(Channel::NAME);
    }
}
