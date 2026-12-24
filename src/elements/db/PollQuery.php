<?php

namespace urgesta\polls\elements\db;

use craft\elements\db\ElementQuery;
use urgesta\polls\services\Votes;

class PollQuery extends ElementQuery
{
    protected function beforePrepare(): bool
    {
        if (!parent::beforePrepare()) {
            return false;
        }

        $this->joinElementTable('urgestapolls_polls');

        $this->query->addSelect([
            'urgestapolls_polls.selectionMode',
            'urgestapolls_polls.resultsSetting',
            'urgestapolls_polls.openAt',
            'urgestapolls_polls.closeAt',
        ]);

        return true;
    }
}
