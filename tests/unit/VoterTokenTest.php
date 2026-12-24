<?php

namespace urgesta\polls\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\polls\services\VoterToken;

class VoterTokenTest extends TestCase
{
    private function svc(string $secret = 'secret-one'): VoterToken
    {
        $s = new VoterToken();
        $s->secret = $secret;

        return $s;
    }

    public function testTokensAreRandomAndWellFormed(): void
    {
        $s = $this->svc();
        $a = $s->generate();
        $b = $s->generate();
        $this->assertNotSame($a, $b);
        $this->assertTrue($s->isWellFormed($a));
        $this->assertSame(32, strlen($a));
    }

    public function testBadTokensAreRefused(): void
    {
        $s = $this->svc();
        foreach ([null, '', 'short', str_repeat('g', 32), str_repeat('a', 33), "../etc/passwd"] as $bad) {
            $this->assertFalse($s->isWellFormed($bad));
        }
    }

    public function testHashIsStableAndDoesNotShowTheToken(): void
    {
        $s = $this->svc();
        $t = $s->generate();
        $h = $s->hash($t, 7);
        $this->assertSame($h, $s->hash($t, 7));
        $this->assertStringNotContainsString($t, $h);
        $this->assertSame(64, strlen($h));
    }

    public function testHashDiffersPerPollAndPerSecret(): void
    {
        $t = str_repeat('ab', 16);
        $this->assertNotSame($this->svc()->hash($t, 1), $this->svc()->hash($t, 2));
        $this->assertNotSame($this->svc('a')->hash($t, 1), $this->svc('b')->hash($t, 1));
    }
}
