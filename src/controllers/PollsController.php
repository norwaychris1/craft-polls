<?php

namespace urgesta\polls\controllers;

use Craft;
use craft\helpers\DateTimeHelper;
use craft\web\Controller;
use urgesta\polls\elements\Poll;
use urgesta\polls\Plugin;
use urgesta\polls\services\CsvExport;
use urgesta\polls\services\PollRules;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/** The control panel pages: list, edit and save. */
class PollsController extends Controller
{
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        $this->requirePermission('urgesta-polls:manage');

        return true;
    }

    public function actionIndex(): Response
    {
        return $this->renderTemplate('urgesta-polls/index.twig');
    }

    public function actionEdit(?int $pollId = null, ?Poll $poll = null): Response
    {
        if ($poll === null) {
            if ($pollId) {
                $poll = Poll::find()->id($pollId)->status(null)->one();
                if (!$poll) {
                    throw new NotFoundHttpException('Poll not found');
                }
            } else {
                $poll = new Poll();
            }
        }

        $answerText = $poll->answerText;
        if ($answerText === null && $poll->id) {
            $answerText = implode("\n", array_column(Plugin::getInstance()->votes->answers((int)$poll->id), 'label'));
        }

        return $this->renderTemplate('urgesta-polls/edit.twig', [
            'poll' => $poll,
            'answerText' => (string)$answerText,
            'results' => $poll->id ? Plugin::getInstance()->votes->answers((int)$poll->id) : [],
            'voters' => $poll->id ? Plugin::getInstance()->votes->voterCount((int)$poll->id) : 0,
        ]);
    }

    /** Downloads the counts of one poll as a CSV file. */
    public function actionExport(int $pollId): Response
    {
        $poll = Poll::find()->id($pollId)->status(null)->one();
        if (!$poll) {
            throw new NotFoundHttpException('Poll not found');
        }
        $votes = Plugin::getInstance()->votes;
        $csv = CsvExport::build((string)$poll->title, $votes->answers($pollId), $votes->voterCount($pollId));

        return Craft::$app->getResponse()->sendContentAsFile(
            $csv,
            CsvExport::fileName((string)$poll->title, $pollId),
            ['mimeType' => 'text/csv', 'inline' => false]
        );
    }

    public function actionSave(): ?Response
    {
        $this->requirePostRequest();
        $request = Craft::$app->getRequest();

        $pollId = (int)$request->getBodyParam('pollId');
        $poll = $pollId ? Poll::find()->id($pollId)->status(null)->one() : new Poll();
        if (!$poll) {
            throw new NotFoundHttpException('Poll not found');
        }

        $poll->title = (string)$request->getBodyParam('title');
        $poll->selectionMode = (string)$request->getBodyParam('selectionMode', PollRules::SINGLE);
        $poll->resultsSetting = (string)$request->getBodyParam('resultsSetting', PollRules::RESULTS_AFTER_VOTING);
        $poll->openAt = DateTimeHelper::toDateTime($request->getBodyParam('openAt')) ?: null;
        $poll->closeAt = DateTimeHelper::toDateTime($request->getBodyParam('closeAt')) ?: null;
        $poll->answerText = (string)$request->getBodyParam('answerText');
        $poll->enabled = true;

        if (!Craft::$app->getElements()->saveElement($poll)) {
            return $this->asModelFailure($poll, 'Couldn’t save the poll.', 'poll');
        }

        return $this->asModelSuccess($poll, 'Poll saved.', 'poll');
    }
}
