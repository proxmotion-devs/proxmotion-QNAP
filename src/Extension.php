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
            $system = $client->read('management/manaRequest.cgi?subfunc=sysinfo&hd=no&multicpu=1');
            $health = $client->read('management/manaRequest.cgi?subfunc=sysinfo&sysHealth=1');
            $disks = $client->read('disk/qsmart.cgi?func=all_hd_data');
            $volumes = $client->read('management/chartReq.cgi?chart_func=disk_usage&disk_select=all&include=all');
        } finally {
            $client->signOut();
        }
        if ($client->succeeded() === 0) {
            throw $client->denied() > 0
                ? new AccessDenied('This account may not read the system status. Use an administrator account of its own for the panel.')
                : new CollectFailed('The NAS answered none of the requests for its status.');
        }

        $observation = new Observation;
        Reader::system($observation, $system, $health);
        Reader::disks($observation, $disks);
        Reader::volumes($observation, $volumes, $device->settings['volume_warning_percent'] ?? null);
        if ($client->incomplete()) {
            $observation->component('system', 'reading', 'Reading', 'unknown', [], 'Some parts did not answer. What is missing here may still exist.');
        }

        return $observation;
    }
}
