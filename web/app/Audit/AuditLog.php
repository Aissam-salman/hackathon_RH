<?php

namespace App\Audit;

use App\Models\AuditEvent;
use App\Models\Dossier;
use App\Models\User;
use App\Support\Canonical;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Writes and verifies the hash-chained audit log (CDC 6.3: tampering must be detectable).
 *
 * Each entry hashes its content plus the previous entry's hash. unique(prev_hash) guarantees
 * a single linear chain: a concurrent writer loses the race and retries.
 */
final class AuditLog
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * @param  array<string, mixed>  $payload
     * @param  array{type: string, id?: string|int|null, label?: string|null}|User|null  $actor
     */
    public static function record(string $event, ?Dossier $dossier = null, User|array|null $actor = null, array $payload = []): AuditEvent
    {
        $actor = match (true) {
            $actor instanceof User => ['type' => 'user', 'id' => $actor->id, 'label' => $actor->email],
            is_array($actor) => $actor,
            default => ['type' => 'system'],
        };

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                return DB::transaction(function () use ($event, $dossier, $actor, $payload) {
                    $entry = new AuditEvent([
                        'dossier_id' => $dossier?->getKey(),
                        'event' => $event,
                        'actor_type' => $actor['type'],
                        'actor_id' => isset($actor['id']) ? (string) $actor['id'] : null,
                        'actor_label' => $actor['label'] ?? null,
                        'payload' => $payload ?: null,
                        'prev_hash' => AuditEvent::query()->orderByDesc('id')->value('hash') ?? self::GENESIS,
                        'occurred_at' => now()->utc()->format('Y-m-d\TH:i:s.u\Z'),
                    ]);
                    $entry->hash = Canonical::hash($entry->hashedContent());
                    $entry->save();

                    return $entry;
                });
            } catch (UniqueConstraintViolationException) {
                usleep(random_int(5_000, 25_000));
            }
        }

        throw new RuntimeException('Could not append to the audit log.');
    }

    /**
     * Verifies the whole chain. Returns the id of the first broken entry, or null if intact.
     */
    public static function firstBrokenEntry(): ?int
    {
        $expectedPrev = self::GENESIS;
        $broken = null;

        AuditEvent::query()->orderBy('id')->chunk(500, function ($entries) use (&$expectedPrev, &$broken) {
            foreach ($entries as $entry) {
                if ($entry->prev_hash !== $expectedPrev || ! hash_equals($entry->hash, Canonical::hash($entry->hashedContent()))) {
                    $broken = $entry->id;

                    return false;
                }
                $expectedPrev = $entry->hash;
            }
        });

        return $broken;
    }
}
