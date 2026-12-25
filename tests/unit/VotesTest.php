<?php

namespace urgesta\polls\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\polls\services\Votes;
use yii\db\Connection;

/** The vote storage rules, run against a throw-away SQLite database. */
class VotesTest extends TestCase
{
    private Connection $db;
    private Votes $votes;

    protected function setUp(): void
    {
        // Runs on in-memory SQLite by default. Set URGESTA_TEST_DSN (and URGESTA_TEST_USER, URGESTA_TEST_PASS)
        // to run the same tests on MySQL, MariaDB or PostgreSQL; the tables are dropped and made again each time.
        $dsn = getenv('URGESTA_TEST_DSN') ?: 'sqlite::memory:';
        if (str_starts_with($dsn, 'sqlite') && !extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not loaded');
        }
        $this->db = new Connection([
            'dsn' => $dsn,
            'username' => getenv('URGESTA_TEST_USER') ?: null,
            'password' => getenv('URGESTA_TEST_PASS') ?: null,
            'tablePrefix' => '',
        ]);
        $this->db->open();
        foreach (['urgestapolls_voters', 'urgestapolls_answers', 'urgestapolls_polls'] as $table) {
            $this->db->createCommand('DROP TABLE IF EXISTS ' . $table)->execute();
        }
        $driver = $this->db->getDriverName();
        $pk = ['mysql' => 'INT AUTO_INCREMENT PRIMARY KEY', 'pgsql' => 'SERIAL PRIMARY KEY'][$driver] ?? 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $dt = $driver === 'pgsql' ? 'TIMESTAMP' : 'DATETIME';
        // [[name]] is quoted for each database, so PostgreSQL keeps the camelCase column names.
        $this->db->createCommand('CREATE TABLE urgestapolls_polls ([[id]] INTEGER NOT NULL PRIMARY KEY)')->execute();
        $this->db->createCommand("CREATE TABLE urgestapolls_answers ([[id]] $pk, [[pollId]] INTEGER NOT NULL, [[label]] VARCHAR(255) NOT NULL, [[sortOrder]] INTEGER NOT NULL DEFAULT 0, [[votes]] INTEGER NOT NULL DEFAULT 0, [[dateCreated]] $dt NULL, [[dateUpdated]] $dt NULL, [[uid]] CHAR(36) NULL)")->execute();
        $this->db->createCommand('CREATE TABLE urgestapolls_voters ([[pollId]] INTEGER NOT NULL, [[tokenHash]] CHAR(64) NOT NULL, PRIMARY KEY ([[pollId]], [[tokenHash]]))')->execute();
        $this->db->createCommand()->insert('urgestapolls_polls', ['id' => 1])->execute();
        $this->db->createCommand()->insert('urgestapolls_polls', ['id' => 2])->execute();

        $this->votes = new Votes();
        $this->votes->connection = $this->db;
    }

    private function add(int $poll, string $label, int $order): int
    {
        $this->db->createCommand()->insert('urgestapolls_answers', ['pollId' => $poll, 'label' => $label, 'sortOrder' => $order])->execute();

        return (int)$this->db->getLastInsertID();
    }

    private function counts(int $poll): array
    {
        return array_column($this->votes->answers($poll), 'votes', 'label');
    }

    public function testVoteCountsAndRepeatIsRefused(): void
    {
        $red = $this->add(1, 'Red', 0);
        $this->add(1, 'Blue', 1);

        $this->assertTrue($this->votes->cast(1, str_repeat('a', 64), [$red]));
        $this->assertFalse($this->votes->cast(1, str_repeat('a', 64), [$red]), 'Same browser, same poll: refused');
        $this->assertSame(['Red' => 1, 'Blue' => 0], $this->counts(1));
        $this->assertSame(1, $this->votes->voterCount(1));
    }

    public function testAnotherBrowserCanVote(): void
    {
        $red = $this->add(1, 'Red', 0);
        $this->votes->cast(1, str_repeat('a', 64), [$red]);
        $this->assertTrue($this->votes->cast(1, str_repeat('b', 64), [$red]));
        $this->assertSame(2, $this->counts(1)['Red']);
    }

    public function testSameHashInAnotherPollIsAnotherVoter(): void
    {
        $a = $this->add(1, 'A', 0);
        $b = $this->add(2, 'B', 0);
        $this->assertTrue($this->votes->cast(1, str_repeat('a', 64), [$a]));
        $this->assertTrue($this->votes->cast(2, str_repeat('a', 64), [$b]));
    }

    public function testMultipleAnswersAddOneVoteEach(): void
    {
        $a = $this->add(1, 'A', 0);
        $b = $this->add(1, 'B', 1);
        $this->add(1, 'C', 2);
        $this->votes->cast(1, str_repeat('c', 64), [$a, $b]);
        $this->assertSame(['A' => 1, 'B' => 1, 'C' => 0], $this->counts(1));
        $this->assertSame(1, $this->votes->voterCount(1));
    }

    public function testAnAnswerOfAnotherPollIsNotCounted(): void
    {
        $this->add(1, 'A', 0);
        $other = $this->add(2, 'Other', 0);
        $this->votes->cast(1, str_repeat('d', 64), [$other]);
        $this->assertSame(0, $this->counts(2)['Other']);
    }

    public function testHasVoted(): void
    {
        $a = $this->add(1, 'A', 0);
        $this->assertFalse($this->votes->hasVoted(1, str_repeat('e', 64)));
        $this->votes->cast(1, str_repeat('e', 64), [$a]);
        $this->assertTrue($this->votes->hasVoted(1, str_repeat('e', 64)));
        $this->assertFalse($this->votes->hasVoted(2, str_repeat('e', 64)));
    }

    public function testAnswersComeBackInOrder(): void
    {
        $this->add(1, 'Second', 1);
        $this->add(1, 'First', 0);
        $this->assertSame(['First', 'Second'], array_column($this->votes->answers(1), 'label'));
    }

    public function testSavingAnswersKeepsVotesForSameLabels(): void
    {
        $red = $this->add(1, 'Red', 0);
        $this->add(1, 'Green', 1);
        $this->votes->cast(1, str_repeat('f', 64), [$red]);

        $this->votes->saveAnswers(1, ['Blue', 'red', 'Pink']);

        $this->assertSame(['Blue', 'red', 'Pink'], array_column($this->votes->answers(1), 'label'));
        $this->assertSame(['Blue' => 0, 'red' => 1, 'Pink' => 0], $this->counts(1));
    }
}
