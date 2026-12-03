<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Controllers;

use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Moderation\Exceptions\WriteRestrictedException;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxHistory;
use Flute\Core\Moderation\StaffLists;
use Flute\Core\Moderation\StaffNotes;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Players\Actor;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\BaseController;
use InvalidArgumentException;

/**
 * Staff notes of the moderation page: both requests answer with the notes of the panel
 * they came from, so only that tab is redrawn.
 */
final class StaffNotesController extends BaseController
{
    public const WRITE_SCOPE = 'staff.notes';

    public function __construct(
        private readonly Inbox $inbox,
        private readonly StaffLists $lists,
        private readonly StaffNotes $notes,
        private readonly InboxHistory $history,
        private readonly WriteRestrictions $restrictions,
    ) {
    }

    #[Post(uri: '/staff/notes', name: 'staff.notes.add', middleware: ['auth', 'csrf'])]
    public function add(): mixed
    {
        $actor = Actor::fromUser(user()->getCurrentUser());
        $subjects = $this->subjects($actor);
        if ($subjects === null) {
            return $this->errors()->forbidden();
        }

        $to = (string) request()->input('to', '');
        $to = isset($subjects[$to]) ? $to : (string) array_key_first($subjects);
        $text = (string) request()->input('text', '');
        $error = null;
        try {
            if ($actor->user() !== null) {
                $this->restrictions->assertCanWrite($actor->user(), self::WRITE_SCOPE);
            }
            throttler()->throttle(['action' => 'staff.note', 'user' => (string) $actor->id()], 10, 60, 5);
            $this->notes->add($to, $subjects[$to], (int) $actor->id(), $text);
            $text = '';
            if ($to === StaffNotes::ITEM) {
                [$source, $id] = explode(':', $subjects[$to], 2);
                $this->history->record($source, $id, InboxHistory::NOTE);
            }
        } catch (WriteRestrictedException $e) {
            $error = $e->getMessage();
        } catch (TooManyRequestsException) {
            $error = __('staff.notes.too_fast');
        } catch (InvalidArgumentException $e) {
            $error = __('staff.notes.error_' . $e->getMessage(), ['max' => StaffNotes::MAX_LENGTH]);
        }

        return $this->drawn($actor, $subjects, $to, $text, $error);
    }

    #[Post(uri: '/staff/notes/delete', name: 'staff.notes.delete', middleware: ['auth', 'csrf'])]
    public function delete(): mixed
    {
        $actor = Actor::fromUser(user()->getCurrentUser());
        $subjects = $this->subjects($actor);
        if ($subjects === null || !$this->notes->delete((int) request()->input('id', 0), $actor, $subjects)) {
            return $this->errors()->forbidden();
        }

        return $this->drawn($actor, $subjects);
    }

    /**
     * What the panel the request came from keeps notes on, as this actor may read it:
     * a record only with the right of its queue or list.
     *
     * @return ?array<string, string> type => key; null = not allowed
     */
    private function subjects(Actor $actor): ?array
    {
        if (!$actor->can(StaffNotes::PERMISSION) || !$this->inbox->opensFor($actor)) {
            return null;
        }

        $subjects = [];
        [$source, $id] = explode(':', (string) request()->input('item', ''), 2) + ['', ''];
        if ($source !== '' && $id !== '') {
            if ($this->inbox->source($source, $actor) === null && $this->lists->source($source, $actor) === null) {
                return null;
            }
            $subjects[StaffNotes::ITEM] = StaffNotes::itemKey($source, $id);
        }
        $player = (int) request()->input('player', 0);
        if ($player > 0) {
            $subjects[StaffNotes::PLAYER] = (string) $player;
        }

        return $subjects === [] ? null : $subjects;
    }

    /** @param array<string, string> $subjects */
    private function drawn(
        Actor $actor,
        array $subjects,
        ?string $to = null,
        string $draft = '',
        ?string $error = null,
    ): mixed {
        $read = $this->notes->list($subjects);

        return response()->make(
            (string) view('flute::partials.staff.notes', [
                'notes' => ['subjects' => $subjects, 'rows' => $read['rows']],
                'people' => $read['people'],
                'actor' => $actor,
                'noteTo' => $to,
                'draft' => $draft,
                'error' => $error,
                'oob' => true,
            ]),
            200,
            ['X-Robots-Tag' => 'noindex', 'Cache-Control' => 'no-store'],
        );
    }
}
