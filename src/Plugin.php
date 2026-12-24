<?php

namespace urgesta\polls;

use Craft;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterGqlQueriesEvent;
use craft\events\RegisterGqlSchemaComponentsEvent;
use craft\services\Gql;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\Elements;
use craft\services\UserPermissions;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use urgesta\polls\elements\Poll;
use urgesta\polls\gql\PollGql;
use urgesta\polls\services\Votes;
use urgesta\polls\services\VoterToken;
use urgesta\polls\variables\PollsVariable;
use yii\base\Event;

/**
 * Polls: a question, 2 to 10 answers, and votes that are counted without keeping
 * an IP address, a user id or a user agent.
 *
 * @property-read Votes $votes
 * @property-read VoterToken $voterToken
 */
class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';

    public bool $hasCpSection = true;

    public static function config(): array
    {
        return [
            'components' => [
                'votes' => ['class' => Votes::class],
                'voterToken' => ['class' => VoterToken::class],
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        $this->voterToken->secret = (string)Craft::$app->getConfig()->getGeneral()->securityKey;

        Event::on(
            Elements::class,
            Elements::EVENT_REGISTER_ELEMENT_TYPES,
            static function (RegisterComponentTypesEvent $event) {
                $event->types[] = Poll::class;
            }
        );

        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            static function (RegisterUrlRulesEvent $event) {
                $event->rules['urgesta-polls'] = 'urgesta-polls/polls/index';
                $event->rules['urgesta-polls/new'] = 'urgesta-polls/polls/edit';
                $event->rules['urgesta-polls/<pollId:\d+>'] = 'urgesta-polls/polls/edit';
                $event->rules['urgesta-polls/<pollId:\d+>/export'] = 'urgesta-polls/polls/export';
            }
        );

        Event::on(
            Gql::class,
            Gql::EVENT_REGISTER_GQL_QUERIES,
            static function (RegisterGqlQueriesEvent $event) {
                $event->queries = array_merge($event->queries, PollGql::getQueries());
            }
        );

        Event::on(
            Gql::class,
            Gql::EVENT_REGISTER_GQL_SCHEMA_COMPONENTS,
            static function (RegisterGqlSchemaComponentsEvent $event) {
                $event->queries['Polls'] = [
                    PollGql::SCOPE => ['label' => Craft::t('urgesta-polls', 'View polls and their results')],
                ];
            }
        );

        Event::on(
            UserPermissions::class,
            UserPermissions::EVENT_REGISTER_PERMISSIONS,
            static function (RegisterUserPermissionsEvent $event) {
                $event->permissions[] = [
                    'heading' => 'Polls',
                    'permissions' => [
                        'urgesta-polls:manage' => ['label' => Craft::t('urgesta-polls', 'Create, edit and delete polls')],
                    ],
                ];
            }
        );

        Event::on(
            CraftVariable::class,
            CraftVariable::EVENT_INIT,
            static function (Event $event) {
                /** @var CraftVariable $variable */
                $variable = $event->sender;
                $variable->set('polls', PollsVariable::class);
            }
        );
    }

    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        if ($item === null) {
            return null;
        }
        $item['label'] = Craft::t('urgesta-polls', 'Polls');

        return $item;
    }
}
