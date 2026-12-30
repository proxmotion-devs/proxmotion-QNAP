<?php

declare(strict_types=1);

namespace Proxmotion\QnapNas;

use Proxmotion\Extension\AccessDenied;
use Proxmotion\Extension\CollectFailed;
use Proxmotion\Extension\Device;
use Proxmotion\Extension\DeviceExtension;
use Proxmotion\Extension\Observation;

final class Extension implements DeviceExtension
{
    public function collect(Device $device): Observation
    {
        $client = new QtsClient($device);
        $client->signIn();
        try {
            $system = $client->read('System status', 'management/manaRequest.cgi?subfunc=sysinfo&hd=no&multicpu=1', 'func');
            $health = $client->read('System health', 'management/manaRequest.cgi?subfunc=sysinfo&sysHealth=1', 'func');
            $disks = $client->read('Disks', 'disk/qsmart.cgi?func=all_hd_data', 'Disk_Info');
            $volumes = $client->read('Volumes', 'management/chartReq.cgi?chart_func=disk_usage&disk_select=all&include=all', 'volumeList');
            $pools = self::pools($client);
            $ports = $client->networkPorts();
        } finally {
            $client->signOut();
        }
        if ($client->succeeded() === 0) {
            throw $client->denied() > 0
                ? new AccessDenied('This account may not read the system status. Use an administrator account of its own for the panel.')
                : new CollectFailed('The NAS answered none of the requests for its status.');
        }

        $observation = new Observation;
        Reader::system($observation, $system, $health, $ports);
        Reader::disks($observation, $disks);
        Reader::volumes($observation, $volumes, $device->settings['volume_warning_percent'] ?? null);
        Reader::pools($observation, $pools ?? []);
        $observation->component('system', 'reading', 'Reading', $client->incomplete() ? 'unknown' : 'ok', $client->parts(),
            $client->incomplete() ? 'Some parts did not answer. What is missing here may still exist.' : null);

        $memory = new Memory($device->state, $device->now);

        return $observation->remember(array_filter([
            'disk' => $memory->compare($observation, 'disk', $disks !== null),
            'volume' => $memory->compare($observation, 'volume', $volumes !== null),
            'raid' => $memory->compare($observation, 'raid', $pools !== null),
        ], static fn (?array $known): bool => $known !== null));
    }

    /** @return array<string, Xml>|null by the number of the pool; null when the NAS did not give them */
    private static function pools(QtsClient $client): ?array
    {
        $list = $client->read('Storage pools', 'disk/disk_manage.cgi?func=extra_get&extra_pool_index=1', 'Pool_Index', optional: true);
        if ($list === null) {
            return null;
        }
        $pools = [];
        foreach (array_slice($list->child('Pool_Index')?->children('row') ?? [], 0, 8) as $row) {
            $id = $row->text('poolID');
            if ($id === null || preg_match('/\A\d{1,6}\z/', $id) !== 1) {
                continue;
            }
            $pool = $client->read('Storage pools', 'disk/disk_manage.cgi?func=extra_get&Pool_Info=1&poolID='.$id, 'Pool_Index', optional: true)?->child('Pool_Index')?->child('row');
            if ($pool === null) {
                return null;
            }
            $pools[$id] = $pool;
        }

        return $pools;
    }
}
