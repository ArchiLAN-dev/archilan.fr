<?php

declare(strict_types=1);

namespace App\Tests\Unit\Community;

use App\Community\Application\Support\PushMessageFactory;
use PHPUnit\Framework\TestCase;

/**
 * Story 40.2. Only an explicit list of notification types goes out as a browser push, with the
 * text of the bell and a link into the site.
 */
final class PushMessageFactoryTest extends TestCase
{
    public function testOnlyListedTypesArePushed(): void
    {
        self::assertTrue(PushMessageFactory::isPushable('slot_unblocked'));
        self::assertFalse(PushMessageFactory::isPushable('friend_request_received'));
        self::assertNull(PushMessageFactory::forNotification('friend_request_received', []));
    }

    /** Story 38.22: a followed game got a new apworld, or its first one. */
    public function testANewApworldOfAFollowedGameLeadsToTheGame(): void
    {
        $update = PushMessageFactory::forNotification('game_apworld_updated', ['gameId' => 'g1', 'gameName' => 'Hollow Knight', 'gameSlug' => 'hollow-knight', 'version' => 'v1.2.0', 'first' => false]);
        $first = PushMessageFactory::forNotification('game_apworld_updated', ['gameId' => 'g1', 'gameName' => 'Hollow Knight', 'gameSlug' => 'hollow-knight', 'version' => null, 'first' => true]);

        self::assertNotNull($update);
        self::assertSame('Nouvel apworld pour Hollow Knight (v1.2.0)', $update->body);
        self::assertSame('/jeux/hollow-knight', $update->url);
        self::assertNotNull($first);
        self::assertSame('Hollow Knight est jouable sur le site', $first->body);
    }

    /** Story 51.3: a survey opened, or still waits for the member's answer. */
    public function testASurveyNoticeLeadsToItsAnswerPage(): void
    {
        $payload = ['surveyId' => 's1', 'surveyTitle' => 'Quand viens-tu ?', 'eventId' => 'e1'];
        $opened = PushMessageFactory::forNotification('survey_opened', $payload);
        $reminder = PushMessageFactory::forNotification('survey_reminder', $payload);

        self::assertNotNull($opened);
        self::assertSame('Nouveau sondage : Quand viens-tu ?', $opened->body);
        self::assertSame('/evenements/e1/sondages/s1', $opened->url);
        self::assertNotNull($reminder);
        self::assertSame('Tu n\'as pas encore répondu : Quand viens-tu ?', $reminder->body);
        self::assertTrue(PushMessageFactory::isPushable('survey_reminder'));
    }

    /** Story 57.5: the games of an evening are chosen, or changed; the push leads to them. */
    public function testTheGamesOfAnEveningLeadToTheEvent(): void
    {
        $payload = ['eventId' => 'e1', 'eventTitle' => 'Soirée Lockdown', 'games' => ['Lockdown Protocol', 'Among Us']];
        $selected = PushMessageFactory::forNotification('event_games_selected', $payload);
        $updated = PushMessageFactory::forNotification('event_games_updated', $payload);

        self::assertSame('Au programme de « Soirée Lockdown » : Lockdown Protocol, Among Us', $selected?->body);
        self::assertSame('/evenements/e1#jeux-proposes', $selected->url);
        self::assertSame('Le programme de « Soirée Lockdown » change : Lockdown Protocol, Among Us', $updated?->body);
        self::assertTrue(PushMessageFactory::isPushable('event_games_updated'));
    }

    /** Story 51.7: a community survey has no event, it opens on its own page. */
    public function testACommunitySurveyNoticeLeadsToItsOwnPage(): void
    {
        $community = PushMessageFactory::forNotification('survey_opened', ['surveyId' => 's1', 'surveyTitle' => 'Ton avis', 'eventId' => null]);
        $unknown = PushMessageFactory::forNotification('survey_opened', ['surveyTitle' => 'Ton avis']);

        self::assertSame('/sondages/s1', $community?->url);
        self::assertSame('/compte', $unknown?->url);
    }

    public function testAnUnblockedSlotSaysWhereAndLeadsToTheRun(): void
    {
        $message = PushMessageFactory::forNotification('slot_unblocked', [
            'runId' => 'run-1',
            'runTitle' => 'Ma run',
            'slotName' => 'Alice_HK1',
            'reachableNow' => 3,
        ]);

        self::assertNotNull($message);
        self::assertSame('ArchiLAN', $message->title);
        self::assertSame('Tu n\'es plus bloqué dans « Ma run » (Alice_HK1) : 3 checks accessibles', $message->body);
        self::assertSame('/runs/run-1', $message->url);
        self::assertSame('slot_unblocked-run-1-Alice_HK1', $message->tag);
        self::assertSame(
            ['title' => 'ArchiLAN', 'body' => $message->body, 'url' => '/runs/run-1', 'tag' => 'slot_unblocked-run-1-Alice_HK1'],
            json_decode($message->toJson(), true),
        );
    }

    public function testAnUnblockedSlotWithItsNumberLeadsToItsProgression(): void
    {
        // Story 40.5.
        $message = PushMessageFactory::forNotification('slot_unblocked', ['runId' => 'run-1', 'runTitle' => 'Ma run', 'slotName' => 'Alice_HK1', 'reachableNow' => 3, 'slotIndex' => '4']);

        self::assertSame('/runs/run-1/progression/4', $message?->url);
    }

    public function testARunInvitationSaysWhoAndLeadsToMyRuns(): void
    {
        // Story 43.1.
        self::assertTrue(PushMessageFactory::isPushable('run_invitation'));
        $message = PushMessageFactory::forNotification('run_invitation', ['inviterName' => 'Alice', 'runTitle' => 'Ma run', 'invitationId' => 'inv-1']);

        self::assertNotNull($message);
        self::assertSame('Alice t\'invite dans « Ma run »', $message->body);
        self::assertSame('/compte/parties', $message->url);
        self::assertSame('run_invitation-inv-1', $message->tag);
        self::assertSame('Un ami t\'invite dans sa partie', PushMessageFactory::forNotification('run_invitation', [])?->body);
    }

    public function testARunNudgeSaysWhoWaitsAndLeadsToTheRun(): void
    {
        // Story 43.12.
        self::assertTrue(PushMessageFactory::isPushable('run_nudge'));
        $message = PushMessageFactory::forNotification('run_nudge', ['senderName' => 'Alice', 'runTitle' => 'Ma run', 'runId' => 'run-1']);

        self::assertNotNull($message);
        self::assertSame('Alice attend ta prochaine session dans « Ma run »', $message->body);
        self::assertSame('/runs/run-1', $message->url);
        self::assertSame('run_nudge-run-1', $message->tag);
        self::assertSame('/compte/parties', PushMessageFactory::forNotification('run_nudge', [])?->url);
    }

    public function testASingleCheckAndABarePayloadStayReadable(): void
    {
        $single = PushMessageFactory::forNotification('slot_unblocked', ['runId' => 'run-1', 'runTitle' => 'Ma run', 'slotName' => 'Alice_HK1', 'reachableNow' => 1]);
        self::assertSame('Tu n\'es plus bloqué dans « Ma run » (Alice_HK1) : 1 check accessible', $single?->body);

        $bare = PushMessageFactory::forNotification('slot_unblocked', []);
        self::assertNotNull($bare);
        self::assertSame('Tu n\'es plus bloqué dans ta partie', $bare->body);
        self::assertSame('/compte/parties', $bare->url);
    }
}
