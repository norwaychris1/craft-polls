<?php

namespace urgesta\polls\variables;

use Craft;
use craft\helpers\Template;
use craft\web\View;
use urgesta\polls\elements\db\PollQuery;
use urgesta\polls\elements\Poll;
use urgesta\polls\Plugin;
use urgesta\polls\services\PollRules;

/** The craft.polls Twig variable. */
class PollsVariable
{
    /** A poll by id, or null. */
    public function poll(int $id): ?Poll
    {
        return Poll::find()->id($id)->one();
    }

    /** A query for polls, for example craft.polls.polls().all(). */
    public function polls(): PollQuery
    {
        return Poll::find();
    }

    /**
     * What a visitor may see of a poll right now.
     *
     * @return array{open:bool,closed:bool,hasVoted:bool,canSeeResults:bool,answers:array,totalVotes:int,voters:int}
     */
    public function state(Poll $poll): array
    {
        $plugin = Plugin::getInstance();
        $id = (int)$poll->id;

        $tokens = $plugin->voterToken;
        $token = Craft::$app->getRequest()->getCookies()->getValue($tokens::COOKIE);
        $hasVoted = $tokens->isWellFormed(is_string($token) ? $token : null)
            && $plugin->votes->hasVoted($id, $tokens->hash((string)$token, $id));

        return $this->stateFor($poll, $hasVoted);
    }

    /**
     * The same as state(), for a visitor whose voted status is already known
     * (the vote action uses it right after a vote, before the cookie exists).
     *
     * @return array{open:bool,closed:bool,hasVoted:bool,canSeeResults:bool,answers:array,totalVotes:int,voters:int}
     */
    public function stateFor(Poll $poll, bool $hasVoted): array
    {
        $plugin = Plugin::getInstance();
        $id = (int)$poll->id;

        $closed = $poll->isClosed();
        $canSee = PollRules::canSeeResults($poll->resultsSetting, $hasVoted, $closed);

        $answers = $plugin->votes->answers($id);
        $total = array_sum(array_column($answers, 'votes'));
        foreach ($answers as &$a) {
            // Counts and percentages are only handed to the template when the setting lets this visitor see them.
            $a['percent'] = $canSee ? PollRules::percent($a['votes'], $total) : null;
            $a['votes'] = $canSee ? $a['votes'] : null;
        }
        unset($a);

        return [
            'open' => $poll->isOpen(),
            'closed' => $closed,
            'hasVoted' => $hasVoted,
            'canSeeResults' => $canSee,
            'answers' => $answers,
            'totalVotes' => $canSee ? $total : 0,
            'voters' => $canSee ? $plugin->votes->voterCount($id) : 0,
        ];
    }

    /**
     * A ready-made poll: the form while it is open and not yet voted, the results when the setting allows.
     * Pass {ajax: true} to add a small script that votes without reloading the page.
     */
    public function render(Poll $poll, array $options = []): \Twig\Markup
    {
        $flash = Craft::$app->getSession()->getFlash('urgesta-polls-error', null, true);
        $html = Craft::$app->getView()->renderTemplate('urgesta-polls/_poll.twig', [
            'poll' => $poll,
            'state' => $this->state($poll),
            'ajax' => (bool)($options['ajax'] ?? false),
            'error' => is_string($flash) ? $flash : null,
        ], View::TEMPLATE_MODE_CP);

        return Template::raw($html);
    }
}
