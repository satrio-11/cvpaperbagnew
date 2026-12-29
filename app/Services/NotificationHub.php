<?php

namespace App\Services;

use App\Models\InterdivisionNotification;
use App\Models\User;

class NotificationHub
{
    public static function notifyRoles(
        array $roles,
        string $eventKey,
        string $title,
        string $message,
        string $url,
        string $subjectType,
        int $subjectId,
        ?User $actor = null,
    ): void {
        $userIds = User::whereIn('role', $roles)
            ->where('active', true)
            ->when($actor, fn ($q) => $q->where('id', '!=', $actor->id))
            ->pluck('id');

        self::notifyUsers($userIds, $eventKey, $title, $message, $url, $subjectType, $subjectId, $actor);
    }

    public static function notifyUsers(
        iterable $userIds,
        string $eventKey,
        string $title,
        string $message,
        string $url,
        string $subjectType,
        int $subjectId,
        ?User $actor = null,
    ): void {
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $query = parse_url($url, PHP_URL_QUERY);
        $fragment = parse_url($url, PHP_URL_FRAGMENT);
        $relativeUrl = $path.($query ? '?'.$query : '').($fragment ? '#'.$fragment : '');

        $now = now();
        $rows = [];
        $candidateIds = collect($userIds)->filter()->unique()->map(fn ($id) => (int) $id)->values();
        $existingUnread = $candidateIds->isEmpty()
            ? collect()
            : InterdivisionNotification::whereIn('user_id', $candidateIds)
                ->where('event_key', mb_substr($eventKey, 0, 60))
                ->where('subject_type', mb_substr($subjectType, 0, 40))
                ->where('subject_id', $subjectId)
                ->whereNull('read_at')
                ->pluck('user_id')
                ->flip();

        foreach ($candidateIds as $uid) {
            if ($actor && $uid === (int) $actor->id) {
                continue;
            }
            if ($existingUnread->has($uid)) {
                continue;
            }
            $rows[] = [
                'user_id' => $uid,
                'event_key' => mb_substr($eventKey, 0, 60),
                'title' => mb_substr($title, 0, 160),
                'message' => mb_substr($message, 0, 500),
                'url' => mb_substr($relativeUrl, 0, 255),
                'subject_type' => mb_substr($subjectType, 0, 40),
                'subject_id' => $subjectId,
                'actor_id' => $actor?->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        if ($rows !== []) {
            InterdivisionNotification::insert($rows);
        }
    }
}
