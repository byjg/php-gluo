<?php

namespace Tests;

use ByJG\Mail\Wrapper\PHPMailerWrapper;
use PHPUnit\Framework\TestCase;

/**
 * The mailer bound in config/dev (inherited by staging and prod) must build the wrapper of the
 * EMAIL_CONNECTION those environments ship with: `smtp://...`.
 */
class MailerBindingTest extends TestCase
{
    /**
     * The class of the MailWrapperInterface binding, resolved in its own process for $env
     * (the tests run with APP_ENV=test, which binds its own mailer).
     */
    protected function mailerClassIn(string $env): string
    {
        $script = 'require ' . var_export(__DIR__ . '/../vendor/autoload.php', true) . ';'
            . ' try { echo get_class(\ByJG\Config\Config::get(\ByJG\Mail\Wrapper\MailWrapperInterface::class)); }'
            . ' catch (\Throwable $e) { echo get_class($e) . ": " . $e->getMessage(); }';
        $env = ['APP_ENV' => $env] + getenv();

        $process = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w']], $pipes, null, $env);
        $output = (string)stream_get_contents($pipes[1]);
        proc_close($process);

        return $output;
    }

    public function testDevBuildsTheSmtpMailer(): void
    {
        preg_match('/^EMAIL_CONNECTION=(.*)$/m', (string)file_get_contents(__DIR__ . '/../config/dev/credentials.env'), $match);
        $this->assertStringStartsWith('smtp://', $match[1]);

        $this->assertSame(PHPMailerWrapper::class, $this->mailerClassIn('dev'));
    }
}
