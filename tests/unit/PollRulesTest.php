<?php

namespace urgesta\polls\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\polls\services\PollRules;

class PollRulesTest extends TestCase
{
    private function d(string $s): \DateTimeImmutable
    {
        return new \DateTimeImmutable($s, new \DateTimeZone('UTC'));
    }

    public function testOpenWithNoDatesIsAlwaysOpen(): void
    {
        $this->assertTrue(PollRules::isOpen(null, null, $this->d('2030-01-01')));
    }

    public function testNotOpenBeforeOpenDate(): void
    {
        $this->assertFalse(PollRules::isOpen($this->d('2026-12-01 10:00'), null, $this->d('2026-12-01 09:59:59')));
        $this->assertTrue(PollRules::isOpen($this->d('2026-12-01 10:00'), null, $this->d('2026-12-01 10:00')));
    }

    public function testClosedFromTheCloseDateOn(): void
    {
        $close = $this->d('2026-12-31 23:00');
        $this->assertTrue(PollRules::isOpen(null, $close, $this->d('2026-12-31 22:59:59')));
        $this->assertFalse(PollRules::isOpen(null, $close, $this->d('2026-12-31 23:00')));
        $this->assertTrue(PollRules::isClosed($close, $this->d('2027-01-01')));
        $this->assertFalse(PollRules::isClosed(null, $this->d('2027-01-01')));
    }

    public function testResultsSettings(): void
    {
        $this->assertTrue(PollRules::canSeeResults('always', false, false));
        $this->assertFalse(PollRules::canSeeResults('afterVoting', false, false));
        $this->assertTrue(PollRules::canSeeResults('afterVoting', true, false));
        $this->assertTrue(PollRules::canSeeResults('afterVoting', false, true), 'A visitor who never voted sees results once the poll is closed');
        $this->assertFalse(PollRules::canSeeResults('afterClosing', true, false));
        $this->assertTrue(PollRules::canSeeResults('afterClosing', false, true));
        $this->assertFalse(PollRules::canSeeResults('never', true, true));
        $this->assertFalse(PollRules::canSeeResults('nonsense', true, true));
    }

    public function testAnswerLinesAreCleaned(): void
    {
        $lines = PollRules::parseAnswerLines("  Red \r\n\r\nblue\n RED\nGreen   dark\n");
        $this->assertSame(['Red', 'blue', 'Green dark'], $lines);
    }

    public function testLongLabelsAreCut(): void
    {
        $lines = PollRules::parseAnswerLines(str_repeat('a', 400));
        $this->assertSame(255, mb_strlen($lines[0]));
    }

    public function testAnswerCountLimits(): void
    {
        $this->assertNotNull(PollRules::answerCountError(1));
        $this->assertNull(PollRules::answerCountError(2));
        $this->assertNull(PollRules::answerCountError(10));
        $this->assertNotNull(PollRules::answerCountError(11));
    }

    public function testSingleChoiceBallot(): void
    {
        $this->assertSame([[3], null], PollRules::checkBallot('single', [3], [1, 2, 3]));
        $this->assertSame('Pick one answer only.', PollRules::checkBallot('single', [1, 2], [1, 2, 3])[1]);
    }

    public function testMultipleChoiceBallot(): void
    {
        $this->assertSame([[1, 3], null], PollRules::checkBallot('multiple', ['1', '3', '3'], [1, 2, 3]));
    }

    public function testEmptyAndForeignBallotsAreRefused(): void
    {
        $this->assertSame('Pick an answer.', PollRules::checkBallot('single', [], [1, 2])[1]);
        $this->assertSame('That answer is not part of this poll.', PollRules::checkBallot('multiple', [1, 99], [1, 2])[1]);
        $this->assertSame('That answer is not part of this poll.', PollRules::checkBallot('single', ['abc'], [1, 2])[1], 'Text becomes 0, which is not an answer');
    }

    public function testPercentNeverDividesByZero(): void
    {
        $this->assertSame(0.0, PollRules::percent(0, 0));
        $this->assertSame(33.3, PollRules::percent(1, 3));
        $this->assertSame(100.0, PollRules::percent(5, 5));
    }
}
