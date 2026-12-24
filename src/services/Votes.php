<?php

namespace urgesta\polls\services;

use Craft;
use craft\db\Query;
use yii\base\Component;
use yii\db\Connection;
use yii\db\Expression;

/**
 * Reads and writes the answer counts and the one-row-per-browser guard table.
 */
class Votes extends Component
{
    public const POLLS = '{{%urgestapolls_polls}}';
    public const ANSWERS = '{{%urgestapolls_answers}}';
    public const VOTERS = '{{%urgestapolls_voters}}';

    /** Set in tests to use another connection. Normally null: Craft's own database. */
    public ?Connection $connection = null;

    private function db(): Connection
    {
        return $this->connection ?? Craft::$app->getDb();
    }

    /** @return array<int,array{id:int,label:string,votes:int}> in display order */
    public function answers(int $pollId): array
    {
        $rows = (new Query())
            ->select(['id', 'label', 'votes'])
            ->from(self::ANSWERS)
            ->where(['pollId' => $pollId])
            ->orderBy(['sortOrder' => SORT_ASC, 'id' => SORT_ASC])
            ->all($this->db());

        return array_map(static fn(array $r) => [
            'id' => (int)$r['id'],
            'label' => (string)$r['label'],
            'votes' => (int)$r['votes'],
        ], $rows);
    }

    public function hasVoted(int $pollId, string $tokenHash): bool
    {
        return (new Query())
            ->from(self::VOTERS)
            ->where(['pollId' => $pollId, 'tokenHash' => $tokenHash])
            ->exists($this->db());
    }

    /** How many browsers have voted. Not the same as the answer total in a multiple choice poll. */
    public function voterCount(int $pollId): int
    {
        return (int)(new Query())->from(self::VOTERS)->where(['pollId' => $pollId])->count('*', $this->db());
    }

    /**
     * Records one ballot. The guard row goes in first; the primary key on
     * (pollId, tokenHash) makes the second try from the same browser fail, even
     * when two requests arrive at once. All of it runs in one transaction.
     *
     * @param int[] $answerIds already checked with PollRules::checkBallot
     * @return bool false when this browser has already voted
     */
    public function cast(int $pollId, string $tokenHash, array $answerIds): bool
    {
        $db = $this->db();
        $transaction = $db->beginTransaction();

        try {
            $inserted = $db->createCommand()
                ->upsert(self::VOTERS, ['pollId' => $pollId, 'tokenHash' => $tokenHash], false)
                ->execute();
            if ($inserted === 0) {
                $transaction->rollBack();

                return false;
            }

            $db->createCommand()
                ->update(
                    self::ANSWERS,
                    ['votes' => new Expression('[[votes]] + 1')],
                    ['pollId' => $pollId, 'id' => $answerIds]
                )
                ->execute();

            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }

        return true;
    }

    /**
     * Replaces a poll's answers with a new list. A label that already exists keeps
     * its id and its votes; a new label starts at 0; a label that is gone is deleted
     * with its votes.
     *
     * @param string[] $labels cleaned by PollRules::parseAnswerLines
     */
    public function saveAnswers(int $pollId, array $labels): void
    {
        $db = $this->db();
        $existing = (new Query())->select(['id', 'label'])->from(self::ANSWERS)->where(['pollId' => $pollId])->all($this->db());
        $byLabel = [];
        foreach ($existing as $row) {
            $byLabel[mb_strtolower($row['label'])] = (int)$row['id'];
        }

        $keep = [];
        $now = \craft\helpers\Db::prepareDateForDb(new \DateTime());
        foreach (array_values($labels) as $i => $label) {
            $key = mb_strtolower($label);
            if (isset($byLabel[$key])) {
                $id = $byLabel[$key];
                $keep[] = $id;
                $db->createCommand()->update(
                    self::ANSWERS,
                    ['label' => $label, 'sortOrder' => $i, 'dateUpdated' => $now],
                    ['id' => $id]
                )->execute();
            } else {
                $pk = $db->getSchema()->insert(self::ANSWERS, [
                    'pollId' => $pollId,
                    'label' => $label,
                    'sortOrder' => $i,
                    'votes' => 0,
                    'dateCreated' => $now,
                    'dateUpdated' => $now,
                    'uid' => \craft\helpers\StringHelper::UUID(),
                ]);
                $keep[] = (int)$pk['id'];
            }
        }

        $db->createCommand()->delete(
            self::ANSWERS,
            ['and', ['pollId' => $pollId], ['not', ['id' => $keep]]]
        )->execute();
    }
}
