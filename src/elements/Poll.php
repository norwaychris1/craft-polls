<?php

namespace urgesta\polls\elements;

use Craft;
use craft\base\Element;
use craft\elements\User;
use craft\helpers\Db;
use craft\helpers\UrlHelper;
use urgesta\polls\elements\db\PollQuery;
use urgesta\polls\Plugin;
use urgesta\polls\services\PollRules;
use urgesta\polls\services\Votes;

/**
 * A poll. The question is the element title.
 */
class Poll extends Element
{
    public string $selectionMode = PollRules::SINGLE;
    public string $resultsSetting = PollRules::RESULTS_AFTER_VOTING;
    public ?\DateTime $openAt = null;
    public ?\DateTime $closeAt = null;

    /** Answer labels typed in the editor, one per line. Only used when saving from the edit page. */
    public ?string $answerText = null;

    public function datetimeAttributes(): array
    {
        $a = parent::datetimeAttributes();
        $a[] = 'openAt';
        $a[] = 'closeAt';

        return $a;
    }

    public static function displayName(): string
    {
        return Craft::t('urgesta-polls', 'Poll');
    }

    public static function lowerDisplayName(): string
    {
        return Craft::t('urgesta-polls', 'poll');
    }

    public static function pluralDisplayName(): string
    {
        return Craft::t('urgesta-polls', 'Polls');
    }

    public static function pluralLowerDisplayName(): string
    {
        return Craft::t('urgesta-polls', 'polls');
    }

    public static function refHandle(): ?string
    {
        return 'poll';
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    public static function isLocalized(): bool
    {
        return false;
    }

    public static function find(): PollQuery
    {
        return new PollQuery(static::class);
    }

    protected static function defineSources(string $context): array
    {
        return [
            ['key' => '*', 'label' => Craft::t('urgesta-polls', 'All polls')],
        ];
    }

    protected static function defineTableAttributes(): array
    {
        return [
            'title' => ['label' => Craft::t('urgesta-polls', 'Question')],
            'selectionMode' => ['label' => Craft::t('urgesta-polls', 'Choice')],
            'openAt' => ['label' => Craft::t('urgesta-polls', 'Opens')],
            'closeAt' => ['label' => Craft::t('urgesta-polls', 'Closes')],
            'voters' => ['label' => Craft::t('urgesta-polls', 'Voters')],
        ];
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['selectionMode', 'openAt', 'closeAt', 'voters'];
    }

    protected function attributeHtml(string $attribute): string
    {
        if ($attribute === 'voters' && $this->id) {
            return number_format(Plugin::getInstance()->votes->voterCount((int)$this->id));
        }
        if ($attribute === 'selectionMode') {
            return $this->selectionMode === PollRules::MULTIPLE ? 'Several answers' : 'One answer';
        }

        return parent::attributeHtml($attribute);
    }

    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['selectionMode'], 'in', 'range' => [PollRules::SINGLE, PollRules::MULTIPLE]];
        $rules[] = [['resultsSetting'], 'in', 'range' => PollRules::RESULT_SETTINGS];
        $rules[] = [['openAt', 'closeAt'], 'safe'];
        $rules[] = [['closeAt'], function () {
            if ($this->openAt && $this->closeAt && $this->closeAt <= $this->openAt) {
                $this->addError('closeAt', 'The close date must come after the open date.');
            }
        }];
        $rules[] = [['answerText'], function () {
            if ($this->answerText === null) {
                return;
            }
            $error = PollRules::answerCountError(count(PollRules::parseAnswerLines($this->answerText)));
            if ($error !== null) {
                $this->addError('answerText', $error);
            }
        }];

        return $rules;
    }

    public function canView(User $user): bool
    {
        return $user->can('urgesta-polls:manage');
    }

    public function canSave(User $user): bool
    {
        return $user->can('urgesta-polls:manage');
    }

    public function canDelete(User $user): bool
    {
        return $user->can('urgesta-polls:manage');
    }

    public function canDuplicate(User $user): bool
    {
        return false;
    }

    public function canCreateDrafts(User $user): bool
    {
        return false;
    }

    protected function cpEditUrl(): ?string
    {
        return UrlHelper::cpUrl('urgesta-polls/' . $this->id);
    }

    protected function crumbs(): array
    {
        return [['label' => Craft::t('urgesta-polls', 'Polls'), 'url' => UrlHelper::cpUrl('urgesta-polls')]];
    }

    public function isOpen(?\DateTimeInterface $now = null): bool
    {
        return PollRules::isOpen($this->openAt, $this->closeAt, $now ?? new \DateTimeImmutable());
    }

    public function isClosed(?\DateTimeInterface $now = null): bool
    {
        return PollRules::isClosed($this->closeAt, $now ?? new \DateTimeImmutable());
    }

    public function afterSave(bool $isNew): void
    {
        if (!$this->propagating) {
            $values = [
                'selectionMode' => $this->selectionMode,
                'resultsSetting' => $this->resultsSetting,
                'openAt' => Db::prepareDateForDb($this->openAt),
                'closeAt' => Db::prepareDateForDb($this->closeAt),
            ];

            if ($isNew) {
                Craft::$app->getDb()->createCommand()
                    ->insert(Votes::POLLS, $values + ['id' => $this->id])
                    ->execute();
            } else {
                Craft::$app->getDb()->createCommand()
                    ->update(Votes::POLLS, $values, ['id' => $this->id])
                    ->execute();
            }

            if ($this->answerText !== null) {
                Plugin::getInstance()->votes->saveAnswers((int)$this->id, PollRules::parseAnswerLines($this->answerText));
            }
        }

        parent::afterSave($isNew);
    }
}
