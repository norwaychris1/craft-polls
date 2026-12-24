<?php

namespace urgesta\polls\migrations;

use craft\db\Migration;
use craft\db\Table;
use urgesta\polls\services\Votes;

class Install extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(Votes::POLLS)) {
            $this->createTable(Votes::POLLS, [
                'id' => $this->integer()->notNull(),
                'selectionMode' => $this->string(16)->notNull()->defaultValue('single'),
                'resultsSetting' => $this->string(16)->notNull()->defaultValue('afterVoting'),
                'openAt' => $this->dateTime()->null(),
                'closeAt' => $this->dateTime()->null(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
                'PRIMARY KEY([[id]])',
            ]);
            $this->addForeignKey(null, Votes::POLLS, ['id'], Table::ELEMENTS, ['id'], 'CASCADE', null);
        }

        if (!$this->db->tableExists(Votes::ANSWERS)) {
            $this->createTable(Votes::ANSWERS, [
                'id' => $this->primaryKey(),
                'pollId' => $this->integer()->notNull(),
                'label' => $this->string(255)->notNull(),
                'sortOrder' => $this->smallInteger()->notNull()->defaultValue(0),
                'votes' => $this->integer()->notNull()->defaultValue(0),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);
            $this->createIndex(null, Votes::ANSWERS, ['pollId']);
            $this->addForeignKey(null, Votes::ANSWERS, ['pollId'], Votes::POLLS, ['id'], 'CASCADE', null);
        }

        // One row per poll and browser. The tokenHash is a keyed hash, never the cookie itself.
        if (!$this->db->tableExists(Votes::VOTERS)) {
            $this->createTable(Votes::VOTERS, [
                'pollId' => $this->integer()->notNull(),
                'tokenHash' => $this->char(64)->notNull(),
                'PRIMARY KEY([[pollId]], [[tokenHash]])',
            ]);
            $this->addForeignKey(null, Votes::VOTERS, ['pollId'], Votes::POLLS, ['id'], 'CASCADE', null);
        }

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(Votes::VOTERS);
        $this->dropTableIfExists(Votes::ANSWERS);
        $this->dropTableIfExists(Votes::POLLS);

        return true;
    }
}
