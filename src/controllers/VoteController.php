<?php

namespace urgesta\polls\controllers;

use Craft;
use craft\web\Controller;
use urgesta\polls\elements\Poll;
use urgesta\polls\Plugin;
use urgesta\polls\services\PollRules;
use urgesta\polls\variables\PollsVariable;
use yii\web\Cookie;
use yii\web\Response;

/**
 * Takes a vote. Posted to /actions/urgesta-polls/vote/cast with the usual CSRF token
 * (Craft checks it for every POST), the poll id and the chosen answer ids.
 */
class VoteController extends Controller
{
    protected array|bool|int $allowAnonymous = ['cast'];

    public function actionCast(): ?Response
    {
        $this->requirePostRequest();
        $request = Craft::$app->getRequest();
        $plugin = Plugin::getInstance();

        $pollId = (int)$request->getRequiredBodyParam('pollId');
        /** @var Poll|null $poll */
        $poll = Poll::find()->id($pollId)->one();
        if (!$poll) {
            return $this->fail('This poll does not exist.');
        }
        if (!$poll->isOpen()) {
            return $this->fail($poll->isClosed() ? 'This poll is closed.' : 'This poll has not opened yet.');
        }

        $answers = $request->getBodyParam('answers', []);
        $answers = is_array($answers) ? $answers : [$answers];
        $answers = array_values(array_filter($answers, static fn($v) => is_scalar($v)));
        $validIds = array_column($plugin->votes->answers($pollId), 'id');
        [$ids, $error] = PollRules::checkBallot($poll->selectionMode, $answers, $validIds);
        if ($error !== null) {
            return $this->fail($error);
        }

        $tokens = $plugin->voterToken;
        $token = $request->getCookies()->getValue($tokens::COOKIE);
        $isNew = !$tokens->isWellFormed(is_string($token) ? $token : null);
        if ($isNew) {
            $token = $tokens->generate();
        }

        if (!$plugin->votes->cast($pollId, $tokens->hash((string)$token, $pollId), $ids)) {
            return $this->fail('You have already voted in this poll.');
        }

        if ($isNew) {
            Craft::$app->getResponse()->getCookies()->add(new Cookie([
                'name' => $tokens::COOKIE,
                'value' => $token,
                'expire' => time() + 31536000,
                'path' => '/',
                'httpOnly' => true,
                'secure' => $request->getIsSecureConnection(),
                'sameSite' => Cookie::SAME_SITE_LAX,
            ]));
        }

        $data = ['pollId' => $pollId];
        if ($request->getAcceptsJson()) {
            // Right after a vote this browser has voted, whatever the cookie says yet.
            $state = (new PollsVariable())->stateFor($poll, true);
            if ($state['canSeeResults']) {
                $data['results'] = [
                    'answers' => $state['answers'],
                    'totalVotes' => $state['totalVotes'],
                    'voters' => $state['voters'],
                ];
            }
        }

        return $this->asSuccess('Thank you for voting.', $data, $request->getValidatedBodyParam('redirect'));
    }

    /**
     * A refusal. Ajax gets JSON with a 400. A plain form post goes back to the page
     * it came from (the redirect field, which Craft signs) with the message in a flash,
     * which the ready-made poll prints in its status area.
     */
    private function fail(string $message): ?Response
    {
        $request = Craft::$app->getRequest();
        if ($request->getAcceptsJson()) {
            return $this->asFailure($message);
        }
        Craft::$app->getSession()->setFlash('urgesta-polls-error', $message);

        return $this->redirect($request->getValidatedBodyParam('redirect') ?: '/');
    }
}
