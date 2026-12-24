<?php

namespace urgesta\polls\tests\unit;

use PHPUnit\Framework\TestCase;

/** The ready-made poll template, read as text: the accessibility and no-script promises. */
class TemplateTest extends TestCase
{
    private string $twig;

    protected function setUp(): void
    {
        $this->twig = (string)file_get_contents(__DIR__ . '/../../src/templates/_poll.twig');
    }

    public function testEachInputHasItsOwnLabel(): void
    {
        $this->assertStringContainsString('<label for="{{ uid }}-a{{ answer.id }}">', $this->twig);
        $this->assertStringContainsString('<input id="{{ uid }}-a{{ answer.id }}"', $this->twig);
        $this->assertStringContainsString('<legend>', $this->twig);
        $this->assertStringContainsString("'radio'", $this->twig);
        $this->assertStringContainsString("'checkbox'", $this->twig);
    }

    public function testResultsHaveNumbersInText(): void
    {
        $this->assertStringContainsString('urgesta-poll__numbers', $this->twig);
        $this->assertMatchesRegularExpression('/answer\.votes.*vote.*answer\.percent/s', $this->twig);
        $this->assertStringContainsString('<progress', $this->twig);
        $this->assertStringContainsString('role="status"', $this->twig);
    }

    public function testScriptOnlyWhenAjaxIsAsked(): void
    {
        $this->assertSame(1, substr_count($this->twig, '<script>'));
        $before = substr($this->twig, 0, strpos($this->twig, '<script>'));
        $this->assertMatchesRegularExpression('/\{% if ajax and /', substr($before, -80));
        $this->assertStringNotContainsString('http://', $this->twig);
        $this->assertStringNotContainsString('https://', $this->twig);
        $this->assertStringNotContainsString('innerHTML', $this->twig, 'The script must not build markup from text');
    }
}
