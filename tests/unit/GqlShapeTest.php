<?php

namespace urgesta\polls\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\polls\gql\PollGql;

/** The GraphQL row, without a database: hidden results are null, not zero. */
class GqlShapeTest extends TestCase
{
    private function answers(): array
    {
        return [['id' => 1, 'label' => 'Red', 'votes' => 3], ['id' => 2, 'label' => 'Blue', 'votes' => 1]];
    }

    public function testVisibleResults(): void
    {
        $row = PollGql::shape(5, 'Q?', 'single', 'always', true, false, true, $this->answers(), 4);
        $this->assertSame(4, $row['voters']);
        $this->assertSame(3, $row['answers'][0]['votes']);
        $this->assertSame(75.0, $row['answers'][0]['percent']);
        $this->assertSame('single', $row['selectionMode']);
    }

    public function testHiddenResultsAreNull(): void
    {
        $row = PollGql::shape(5, 'Q?', 'multiple', 'never', true, false, false, $this->answers(), 4);
        $this->assertNull($row['voters']);
        foreach ($row['answers'] as $a) {
            $this->assertNull($a['votes']);
            $this->assertNull($a['percent']);
            $this->assertNotSame('', $a['label']);
        }
    }

    public function testNoPrivateFieldsInTheRow(): void
    {
        $row = PollGql::shape(5, 'Q?', 'single', 'always', true, false, true, $this->answers(), 4);
        $this->assertSame(
            ['id', 'question', 'selectionMode', 'resultsSetting', 'open', 'closed', 'canSeeResults', 'voters', 'answers'],
            array_keys($row)
        );
    }
}
