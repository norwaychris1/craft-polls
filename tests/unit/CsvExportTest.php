<?php

namespace urgesta\polls\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\polls\services\CsvExport;

class CsvExportTest extends TestCase
{
    public function testCountsAndPercentAreWritten(): void
    {
        $csv = CsvExport::build('Best colour?', [
            ['label' => 'Red', 'votes' => 3],
            ['label' => 'Blue, dark', 'votes' => 1],
        ], 4);
        $rows = array_map('str_getcsv', explode("\n", trim($csv)), array_fill(0, 6, ','), array_fill(0, 6, '"'), array_fill(0, 6, ''));
        $this->assertSame(['Question', 'Best colour?'], $rows[0]);
        $this->assertSame(['Answer', 'Votes', 'Percent of votes'], $rows[1]);
        $this->assertSame(['Red', '3', '75'], $rows[2]);
        $this->assertSame(['Blue, dark', '1', '25'], $rows[3]);
        $this->assertSame(['Total votes', '4', ''], $rows[4]);
        $this->assertSame(['Voters', '4', ''], $rows[5]);
    }

    public function testFormulaCellsAreDefused(): void
    {
        $this->assertSame("'=SUM(A1)", CsvExport::safe('=SUM(A1)'));
        $this->assertSame("'+1", CsvExport::safe('+1'));
        $this->assertSame("'-1", CsvExport::safe('-1'));
        $this->assertSame("'@x", CsvExport::safe('@x'));
        $this->assertSame('Plain', CsvExport::safe('Plain'));
        $this->assertSame('', CsvExport::safe(''));
        $csv = CsvExport::build('=1+1', [['label' => '@a', 'votes' => 0], ['label' => 'b', 'votes' => 0]], 0);
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringContainsString("'@a", $csv);
    }

    public function testEmptyPollDoesNotDivideByZero(): void
    {
        $csv = CsvExport::build('Q', [['label' => 'a', 'votes' => 0], ['label' => 'b', 'votes' => 0]], 0);
        $this->assertStringContainsString("a,0,0\n", $csv);
    }

    public function testFileNameIsSafe(): void
    {
        $this->assertSame('poll-7-best-colour.csv', CsvExport::fileName('Best colour?', 7));
        $this->assertSame('poll-8.csv', CsvExport::fileName('???', 8));
        $name = CsvExport::fileName("a\r\nb\"; x=y/../../etc", 9);
        $this->assertMatchesRegularExpression('/^[a-z0-9.-]+$/', $name);
    }
}
