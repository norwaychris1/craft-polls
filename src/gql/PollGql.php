<?php

namespace urgesta\polls\gql;

use Craft;
use craft\gql\base\Query;
use craft\gql\GqlEntityRegistry;
use craft\helpers\Gql as GqlHelper;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use urgesta\polls\elements\Poll;
use urgesta\polls\Plugin;
use urgesta\polls\services\PollRules;

/**
 * GraphQL for Polls: one query, urgestaPolls, which returns polls with their answers.
 *
 * A GraphQL request has no voter, so it follows the poll's results setting as a
 * visitor who has not voted: counts show for "always", and for the other settings
 * once the poll has closed (except "never"). Otherwise votes and percent are null.
 * Needs the schema component "urgestapolls:read".
 */
class PollGql extends Query
{
    public const SCOPE = 'urgestapolls:read';

    public static function answerType(): Type
    {
        $name = 'UrgestaPollAnswer';

        return GqlEntityRegistry::getOrCreate($name, fn() => new ObjectType([
            'name' => $name,
            'fields' => [
                'id' => ['type' => Type::nonNull(Type::int())],
                'label' => ['type' => Type::nonNull(Type::string())],
                'votes' => ['type' => Type::int(), 'description' => 'Null while the results setting hides the count.'],
                'percent' => ['type' => Type::float(), 'description' => 'Null while the results setting hides the count.'],
            ],
        ]));
    }

    public static function pollType(): Type
    {
        $name = 'UrgestaPoll';

        return GqlEntityRegistry::getOrCreate($name, fn() => new ObjectType([
            'name' => $name,
            'fields' => [
                'id' => ['type' => Type::nonNull(Type::int())],
                'question' => ['type' => Type::nonNull(Type::string())],
                'selectionMode' => ['type' => Type::nonNull(Type::string()), 'description' => 'single or multiple'],
                'resultsSetting' => ['type' => Type::nonNull(Type::string())],
                'open' => ['type' => Type::nonNull(Type::boolean())],
                'closed' => ['type' => Type::nonNull(Type::boolean())],
                'canSeeResults' => ['type' => Type::nonNull(Type::boolean())],
                'voters' => ['type' => Type::int(), 'description' => 'Null while the results setting hides the count.'],
                'answers' => ['type' => Type::nonNull(Type::listOf(Type::nonNull(self::answerType())))],
            ],
        ]));
    }

    public static function getQueries(bool $checkToken = true): array
    {
        if ($checkToken && !GqlHelper::canSchema('urgestapolls', 'read')) {
            return [];
        }

        return [
            'urgestaPolls' => [
                'type' => Type::nonNull(Type::listOf(Type::nonNull(self::pollType()))),
                'args' => [
                    'id' => ['type' => Type::int(), 'description' => 'Only the poll with this id.'],
                    'limit' => ['type' => Type::int(), 'description' => 'At most this many polls (default 100).'],
                ],
                'resolve' => static function ($source, array $args) {
                    $query = Poll::find()->orderBy(['elements.dateCreated' => SORT_DESC]);
                    if (!empty($args['id'])) {
                        $query->id((int)$args['id']);
                    }
                    $query->limit(max(1, min(100, (int)($args['limit'] ?? 100))));

                    $out = [];
                    foreach ($query->all() as $poll) {
                        $out[] = self::row($poll);
                    }

                    return $out;
                },
                'description' => 'Polls, with results as the results setting allows an anonymous visitor to see them.',
            ],
        ];
    }

    /** @return array<string,mixed> */
    public static function row(Poll $poll): array
    {
        $votes = Plugin::getInstance()->votes;
        $id = (int)$poll->id;
        $closed = $poll->isClosed();
        $canSee = PollRules::canSeeResults($poll->resultsSetting, false, $closed);

        return self::shape(
            $id,
            (string)$poll->title,
            (string)$poll->selectionMode,
            (string)$poll->resultsSetting,
            $poll->isOpen(),
            $closed,
            $canSee,
            $votes->answers($id),
            $canSee ? $votes->voterCount($id) : null
        );
    }

    /**
     * Builds the GraphQL row from plain values (no database), so it can be tested alone.
     *
     * @param array<int,array{id:int,label:string,votes:int}> $answers
     * @return array<string,mixed>
     */
    public static function shape(int $id, string $question, string $mode, string $setting, bool $open, bool $closed, bool $canSee, array $answers, ?int $voters): array
    {
        $total = array_sum(array_column($answers, 'votes'));

        return [
            'id' => $id,
            'question' => $question,
            'selectionMode' => $mode,
            'resultsSetting' => $setting,
            'open' => $open,
            'closed' => $closed,
            'canSeeResults' => $canSee,
            'voters' => $canSee ? $voters : null,
            'answers' => array_map(static fn(array $a) => [
                'id' => (int)$a['id'],
                'label' => (string)$a['label'],
                'votes' => $canSee ? (int)$a['votes'] : null,
                'percent' => $canSee ? PollRules::percent((int)$a['votes'], (int)$total) : null,
            ], $answers),
        ];
    }
}
