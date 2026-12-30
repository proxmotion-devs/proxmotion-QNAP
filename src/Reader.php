<?php

declare(strict_types=1);

namespace Proxmotion\QnapNas;

use Proxmotion\Extension\Observation;

/**
 * What the answers of QTS mean. Whatever it does not say stays out, never 0.
 *
 * @phpstan-import-type Port from QtsClient
 */
final class Reader
{
    /** @param array<int, Port>|null $ports */
    public static function system(Observation $observation, ?Xml $system, ?Xml $health, ?array $ports = null): void
    {
        $about = $system ?? $health;
        $root = $system?->child('func')?->child('ownContent')?->child('root');
        $firmware = $about?->child('firmware');
        $observation->device(
            vendor: 'QNAP',
            model: $about?->child('model')?->text('displayModelName') ?? $about?->child('model')?->text('modelName'),
            serial: $root?->text('serial_number'),
            firmware: $firmware === null ? null : trim(($firmware->text('version') ?? '').' '.($firmware->text('build') ?? '')),
            name: $root?->text('server_name') ?? $about?->text('hostname'),
        );

        $status = $health?->child('func')?->child('ownContent')?->child('sysHealth')?->text('status');
        if ($status !== null) {
            $state = self::health($status);
            $observation->component('system', 'system', 'System', $state, ['Reported state' => $status], match ($state) {
                'critical' => 'The NAS reports a problem with its system health.',
                'warning' => 'The NAS reports a warning about its system health.',
                default => null,
            });
        }
        if ($root !== null) {
            self::systemDetails($observation, $root);
        }
        if ($ports !== null) {
            self::ports($observation, $ports);
        } elseif ($root !== null) {
            self::sysinfoPorts($observation, $root);
        }
    }

    private static function systemDetails(Observation $observation, Xml $root): void
    {
        $uptime = [$root->number('uptime_day'), $root->number('uptime_hour'), $root->number('uptime_min'), $root->number('uptime_sec')];
        if (! in_array(null, $uptime, true)) {
            $observation->metric('system.uptime', 'Uptime', $uptime[0] * 86400 + $uptime[1] * 3600 + $uptime[2] * 60 + $uptime[3], 'seconds');
        }
        $cpu = $root->number('cpu_usage');
        if ($cpu !== null && $cpu >= 0 && $cpu <= 100) {
            $observation->metric('cpu.used_percent', 'Processor use', $cpu, 'percent');
        }
        [$total, $free] = [$root->number('total_memory'), $root->number('free_memory')];
        if ($total !== null && $free !== null && $total > 0 && $free >= 0 && $free <= $total) {
            $observation->metric('memory.used_percent', 'Memory use', round(($total - $free) / $total * 100, 1), 'percent');
        }

        self::temperature($observation, $root, 'cpu', 'CPU');
        self::temperature($observation, $root, 'sys', 'Sys');
        self::fans($observation, $root);
        self::powerSupplies($observation, $root);
    }

    public static function disks(Observation $observation, ?Xml $answer): void
    {
        $entries = $answer?->child('Disk_Info')?->children('entry');
        if ($entries === null) {
            return;
        }
        $count = 0;
        $empty = 0;
        $seen = [];
        foreach ($entries as $i => $disk) {
            $model = $disk->text('Model');
            // An empty bay has a number, but no model.
            if ($model === null) {
                $empty++;

                continue;
            }
            if ($i >= 200) {
                continue;
            }
            $count++;
            $bay = $disk->text('HDNo') ?? (string) ($i + 1);
            $id = 'disk-'.self::slug($bay, $i);
            // An expansion unit may count its bays from 1 again.
            $id = isset($seen[$id]) ? $id.'-n'.$i : $id;
            $seen[$id] = true;
            $ssd = $disk->text('hd_is_ssd') === '1';
            $reported = $disk->text('Health');
            $io = $disk->text('io_health');
            $health = self::worst(self::health($reported), $io === null ? 'ok' : self::health($io));
            $celsius = self::celsius($disk->child('Temperature')?->number('oC'));
            $heat = self::heat($celsius, $answer->number($ssd ? 'SSDTempWarnT' : 'HDTempWarnT'), $answer->number($ssd ? 'SSDTempErrT' : 'HDTempErrT'));

            $observation->component('disk', $id, $disk->text('Disk_Alias') ?? 'Disk '.$bay, self::worst($health, $heat), array_filter([
                'Bay' => $bay,
                'Model' => $model,
                'Serial number' => $disk->text('Serial'),
                'Firmware' => $disk->text('FirmVersion'),
                'Capacity' => $disk->text('Capacity'),
                'Type' => $disk->text('hd_is_ssd') === null ? null : ($ssd ? 'SSD' : 'HDD'),
                'SMART state' => $reported,
                'Input and output' => $io,
            ], static fn (?string $value): bool => $value !== null), match (true) {
                $health === 'critical' => 'The NAS reports this disk as failing. Check it and have a replacement ready.',
                $health === 'warning' => 'The NAS reports a warning for this disk.',
                $heat !== 'ok' => 'The disk is hotter than the limit set on the NAS.',
                default => null,
            });
            if ($celsius !== null) {
                $observation->metric($id.'.celsius', $count <= 24 ? "Disk {$count} temperature" : 'Disk temperature', $celsius, 'celsius', $id);
            }
        }
        $observation->metric('disks.installed', 'Disks installed', $count, 'count');
        $observation->metric('disks.empty_bays', 'Empty bays', $empty, 'count');
    }

    /** @param array<string, Xml> $pools */
    public static function pools(Observation $observation, array $pools): void
    {
        foreach (array_keys($pools) as $i => $number) {
            $pool = $pools[$number];
            $id = 'pool-'.$number;
            $state = $pool->text('pool_status');
            $over = $pool->text('pool_over_threshold') === '1';
            [$total, $free] = [$pool->number('capacity_bytes'), $pool->number('freesize_bytes')];
            // Only 0 is known to be ready; another number is shown, not judged.
            $observation->component('raid', $id, 'Storage pool '.($i + 1), $over ? 'warning' : ($state === '0' ? 'ok' : 'unknown'), array_filter([
                'Number on the NAS' => (string) $number,
                'State code' => $state,
            ], static fn (?string $value): bool => $value !== null), match (true) {
                $over => 'The storage pool is fuller than the limit set on the NAS.',
                $state === '0' => null,
                default => 'The NAS gives a state for this storage pool that is not known here. Look at it in Storage & Snapshots on the NAS.',
            });
            if ($total !== null && $free !== null && $total > 0 && $free >= 0 && $free <= $total) {
                $observation->metric($id.'.used_percent', 'Storage pool '.($i + 1).' use', round(($total - $free) / $total * 100, 1), 'percent', $id);
            }
        }
    }

    public static function volumes(Observation $observation, ?Xml $answer, mixed $warnAt): void
    {
        $warnAt = is_numeric($warnAt) && $warnAt >= 1 && $warnAt <= 100 ? (float) $warnAt : 90.0;
        $use = [];
        $seen = [];
        foreach ($answer?->child('volumeUseList')?->children('volumeUse') ?? [] as $volume) {
            $use[$volume->text('volumeValue') ?? ''] = $volume;
        }
        foreach ($answer?->child('volumeList')?->children('volume') ?? [] as $i => $volume) {
            $number = $volume->text('volumeValue');
            if ($number === null || $i >= 100) {
                continue;
            }
            $id = 'volume-'.self::slug($number, $i);
            $id = isset($seen[$id]) ? $id.'-n'.$i : $id;
            $seen[$id] = true;
            $label = $volume->text('volumeLabel') ?? 'Volume '.$number;
            $state = $volume->text('volumeStatus');
            $progress = $volume->number('Progress');
            // Anything else is a volume that is not simply ready: degraded, rebuilding, unmounted.
            $health = match ($state) {
                '0', '-7' => 'ok',
                null => 'unknown',
                '-4' => 'critical',
                default => 'warning',
            };
            // An idle volume may carry any number here.
            $running = in_array($health, ['warning', 'critical'], true) && $progress !== null && $progress >= 0 && $progress < 100;
            [$total, $free] = [($use[$number] ?? null)?->number('total_size'), ($use[$number] ?? null)?->number('free_size')];
            $known = $total !== null && $free !== null && $total > 0 && $free >= 0 && $free <= $total;
            $percent = $known ? round(($total - $free) / $total * 100, 1) : null;
            $room = match (true) {
                $percent === null || $percent < $warnAt => 'ok',
                $percent >= 98 => 'critical',
                default => 'warning',
            };

            $observation->component('volume', $id, $label, self::worst($health, $room), array_filter([
                'RAID' => $volume->text('volumeStat'),
                'Disks' => $volume->text('volumeDisks'),
                'State code' => $state,
                'Progress (%)' => $running ? $progress : null,
            ], static fn (string|int|float|null $value): bool => $value !== null), match (true) {
                $health === 'critical' => 'The NAS reports an error on this volume. Look at it in Storage & Snapshots on the NAS.',
                $running => 'The volume is being rebuilt, checked or changed. Until that is done, another failed disk may cost the data.',
                $state === '-5' => 'The volume is degraded: a disk is missing or has failed.',
                $health === 'warning' => 'The volume is not in its normal state. It may be degraded, rebuilding or not mounted; look at it in Storage & Snapshots on the NAS.',
                $room !== 'ok' => 'The volume is nearly full. New backups may fail.',
                default => null,
            });
            // The part carries the name given on the NAS; these stay translatable.
            $name = $i < 8 ? 'Volume '.($i + 1) : 'Volume';
            if ($running) {
                $observation->metric($id.'.progress_percent', $name.' progress', $progress, 'percent', $id);
            }
            if ($known) {
                $observation->metric($id.'.used_bytes', $name.' used', $total - $free, 'bytes', $id);
                $observation->metric($id.'.free_bytes', $name.' free', $free, 'bytes', $id);
                $observation->metric($id.'.used_percent', $name.' use', $percent, 'percent', $id);
            }
        }
    }

    private static function temperature(Observation $observation, Xml $root, string $key, string $limits): void
    {
        $celsius = self::celsius($root->number($key.'_tempc'));
        if ($celsius === null) {
            return;
        }
        [$id, $label] = $key === 'cpu' ? ['temp-cpu', 'Processor temperature'] : ['temp-system', 'System temperature'];
        $health = self::heat($celsius, $root->number($limits.'TempWarnT'), $root->number($limits.'TempErrT'));
        $observation->component('temperature', $id, $label, $health, [], $health === 'ok' ? null : 'It is hotter than the limit set on the NAS.');
        $observation->metric($id.'.celsius', $label, $celsius, 'celsius', $id);
    }

    private static function fans(Observation $observation, Xml $root): void
    {
        $count = min(20, (int) ($root->number('sysfan_count') ?? 0));
        for ($i = 1; $i <= $count; $i++) {
            $state = $root->number("sysfan{$i}_stat");
            $failed = $root->number("sysfan_fail{$i}");
            $speed = $root->number("sysfan{$i}");
            if ($state === null && $failed === null && $speed === null) {
                continue;
            }
            $health = match (true) {
                ($state !== null && $state < 0) || ($failed !== null && $failed > 0) => 'critical',
                $state === 0 || $failed === 0 => 'ok',
                default => 'unknown',
            };
            $observation->component('fan', 'fan-'.$i, 'Fan '.$i, $health, [], $health === 'critical' ? 'The NAS reports this fan as failed.' : null);
            if ($speed !== null && $speed >= 0) {
                $observation->metric("fan-{$i}.rpm", 'Fan '.$i, $speed, 'rpm', 'fan-'.$i);
            }
        }
    }

    private static function powerSupplies(Observation $observation, Xml $root): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $state = $root->number("Power{$i}Status");
            // -2: this model does not watch the power supply.
            if ($state === null || $state === -2) {
                continue;
            }
            $observation->component('psu', 'psu-'.$i, 'Power supply '.$i, $state === 0 ? 'ok' : 'warning', ['State code' => $state],
                $state === 0 ? null : 'The NAS does not report this power supply as working.');
        }
    }

    /** @param array<int, Port> $ports */
    private static function ports(Observation $observation, array $ports): void
    {
        foreach ($ports as $i => $port) {
            $slow = $port['speed'] > 0 && $port['speed'] < 1000 && $port['highest'] >= 1000;
            $observation->component('network', 'port-'.$i, $port['label'], $slow ? 'warning' : 'ok', [
                'Speed (Mbit/s)' => $port['speed'],
                'Highest speed (Mbit/s)' => $port['highest'],
            ], $slow ? 'The port is connected below 1000 Mbit/s although it can do more. Check the cable and the switch port.' : null);
        }
    }

    private static function sysinfoPorts(Observation $observation, Xml $root): void
    {
        $count = min(32, (int) ($root->number('nic_cnt') ?? 0));
        for ($i = 1; $i <= $count; $i++) {
            // A port without a cable is no fault, so only connected ones are listed.
            if ($root->text('eth_status'.$i) !== '1') {
                continue;
            }
            $observation->component('network', 'port-'.$i, $root->text('dname'.$i) ?? 'Network port '.$i, 'ok', array_filter([
                'Highest speed (Mbit/s)' => $root->number('eth_max_speed'.$i),
            ], static fn (int|float|null $value): bool => $value !== null));
        }
    }

    /** @return 'ok'|'warning'|'critical'|'unknown' */
    private static function health(?string $reported): string
    {
        return match (strtolower($reported ?? '')) {
            'ok', 'good', 'normal' => 'ok',
            'warning' => 'warning',
            'abnormal', 'bad', 'error', 'critical', 'failed', 'fail' => 'critical',
            default => 'unknown',
        };
    }

    /** @return 'ok'|'warning'|'critical' */
    private static function heat(?int $celsius, int|float|null $warning, int|float|null $critical): string
    {
        return match (true) {
            $celsius === null => 'ok',
            $critical !== null && $critical > 0 && $celsius >= $critical => 'critical',
            $warning !== null && $warning > 0 && $celsius >= $warning => 'warning',
            default => 'ok',
        };
    }

    /** QTS sends numbers such as 32763 or -2 where there is no sensor. */
    private static function celsius(int|float|null $value): ?int
    {
        return $value !== null && $value > 0 && $value < 150 ? (int) round($value) : null;
    }

    /**
     * @param  'ok'|'warning'|'critical'|'unknown'  $a
     * @param  'ok'|'warning'|'critical'|'unknown'  $b
     * @return 'ok'|'warning'|'critical'|'unknown'
     */
    private static function worst(string $a, string $b): string
    {
        $order = ['ok' => 0, 'unknown' => 1, 'warning' => 2, 'critical' => 3];

        return $order[$a] >= $order[$b] ? $a : $b;
    }

    private static function slug(string $value, int $position): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-');

        return $slug === '' ? 'n'.$position : substr($slug, 0, 30);
    }
}
