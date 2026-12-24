<?php

namespace urgesta\polls\tests\unit;

use PHPUnit\Framework\TestCase;

/** Keeps the privacy promise in the README true: nothing about the visitor is stored or sent out. */
class PrivacyTest extends TestCase
{
    private function sources(): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src'));
        foreach ($it as $f) {
            if ($f->isFile() && preg_match('/\.(php|twig)$/', $f->getFilename())) {
                $out[$f->getPathname()] = file_get_contents($f->getPathname());
            }
        }

        return $out;
    }

    public function testNoIpOrUserAgentIsReadAnywhere(): void
    {
        foreach ($this->sources() as $path => $code) {
            $this->assertDoesNotMatchRegularExpression(
                '/getUserIP|getRemoteIP|getUserAgent|REMOTE_ADDR|HTTP_USER_AGENT|HTTP_X_FORWARDED|->getUserIp/i',
                $code,
                basename($path) . ' must not read an IP address or user agent'
            );
        }
    }

    public function testNoOutgoingHttpCall(): void
    {
        foreach ($this->sources() as $path => $code) {
            $this->assertDoesNotMatchRegularExpression(
                '/GuzzleHttp|curl_init|file_get_contents\(\s*[\'"]https?:|createClient\(|fsockopen|stream_socket_client/',
                $code,
                basename($path) . ' must not call an outside server'
            );
        }
    }

    public function testVotersTableHoldsOnlyAHashAndThePollId(): void
    {
        $migration = file_get_contents(dirname(__DIR__, 2) . '/src/migrations/Install.php');
        preg_match("/createTable\(Votes::VOTERS, \[(.*?)\]\);/s", $migration, $m);
        $this->assertNotEmpty($m, 'voters table definition found');
        $this->assertStringContainsString("'pollId'", $m[1]);
        $this->assertStringContainsString("'tokenHash'", $m[1]);
        $this->assertDoesNotMatchRegularExpression('/userId|ip|agent|email|dateCreated/i', $m[1]);
    }
}
