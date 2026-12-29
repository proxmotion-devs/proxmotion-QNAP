<?php

declare(strict_types=1);

namespace Proxmotion\QnapNas;

use Proxmotion\Extension\Observation;

/**
 * What earlier readings found, so that a part that was not read (stale) and a
 * part that is gone (missing) never look like a healthy one.
 *
 * @phpstan-type Part array{id: string, label: string, health: string, problem?: string, details?: array<string, string>, gone?: int}
 */
final readonly class Memory
{
    /** The panel keeps 64 KB between readings. */
    private const int MAX_PARTS = 100;

    /** A warning that was not read again counts this long. */
    private const int TRUSTED_SECONDS = 86400;

    /** So long a part that went missing is named; then it was taken out on purpose. */
    private const int GONE_SECONDS = 7 * 86400;

    /** @param array<string, mixed> $state */
    public function __construct(private array $state, private int $now) {}

    /**
     * @param  'disk'|'volume'|'raid'  $kind
     * @param  bool  $read  whether the NAS gave these parts this time
     * @return array{at: int, parts: list<Part>}|null what to remember
     */
    public function compare(Observation $observation, string $kind, bool $read): ?array
    {
        $known = $this->known($kind);
        if (! $read) {
            foreach ($known['parts'] ?? [] as $part) {
                $trusted = in_array($part['health'], ['warning', 'critical'], true) && $this->now - $known['at'] < self::TRUSTED_SECONDS;
                $observation->component($kind, $part['id'], $part['label'], $trusted ? $part['health'] : 'unknown',
                    [...$part['details'] ?? [], 'Last read' => gmdate('Y-m-d H:i', $known['at']).' UTC'],
                    $trusted && isset($part['problem']) ? $part['problem'] : 'The NAS did not report this part this time. This is what the last reading found.');
            }

            return $known;
        }

        $parts = [];
        $serials = [];
        foreach ($observation->toArray()['components'] as $component) {
            if ($component['kind'] !== $kind) {
                continue;
            }
            $details = (array) $component['details'];
            $kept = array_intersect_key($details, ['Bay' => true, 'Model' => true, 'Serial number' => true]);
            $parts[$component['id']] = ['id' => $component['id'], 'label' => $component['label'], 'health' => $component['health'],
                ...($component['problem'] === null ? [] : ['problem' => $component['problem']]), ...($kept === [] ? [] : ['details' => $kept])];
            if (isset($details['Serial number'])) {
                $serials[$details['Serial number']] = true;
            }
        }
        // Pools are named through their volumes.
        foreach ($kind === 'raid' ? [] : $known['parts'] ?? [] as $part) {
            $since = $part['gone'] ?? $this->now;
            // Replaced, or in another bay now.
            if (isset($parts[$part['id']]) || isset($serials[$part['details']['Serial number'] ?? '']) || $this->now - $since >= self::GONE_SECONDS) {
                continue;
            }
            $problem = $kind === 'disk'
                ? 'The NAS no longer reports this disk. It was taken out, or it failed completely.'
                : 'The NAS no longer reports this volume. It was removed, or it could not be opened.';
            $observation->component($kind, $part['id'], $part['label'], 'warning', [...$part['details'] ?? [], 'Missing since' => gmdate('Y-m-d H:i', $since).' UTC'], $problem);
            $parts[$part['id']] = [...$part, 'health' => 'warning', 'problem' => $problem, 'gone' => $since];
        }

        return ['at' => $this->now, 'parts' => array_slice(array_values($parts), 0, self::MAX_PARTS)];
    }

    /** @return array{at: int, parts: list<Part>}|null */
    private function known(string $kind): ?array
    {
        $known = $this->state[$kind] ?? null;

        return is_array($known) && is_int($known['at'] ?? null) && is_array($known['parts'] ?? null) ? $known : null;
    }
}
