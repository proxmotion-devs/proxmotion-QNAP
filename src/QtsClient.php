<?php

declare(strict_types=1);

namespace Proxmotion\QnapNas;

use Proxmotion\Extension\AccessDenied;
use Proxmotion\Extension\CollectFailed;
use Proxmotion\Extension\Device;

/**
 * One session with the web interface of QTS, only for reading.
 *
 * @phpstan-type Port array{label: string, speed: int, highest: int}
 */
final class QtsClient
{
    private const int MAX_JSON_BYTES = 2_000_000;

    private const int MAX_JSON_DEPTH = 32;

    // Many small objects can exhaust the panel's 64 MB even in a short answer.
    private const int MAX_JSON_CONTAINERS = 50_000;

    private ?string $sid = null;

    private int $succeeded = 0;

    private int $denied = 0;

    private bool $incomplete = false;

    /** @var array<string, string> how each part of the reading went */
    private array $parts = [];

    public function __construct(private readonly Device $device) {}

    public function signIn(): void
    {
        $response = $this->device->post('/cgi-bin/authLogin.cgi', 'user='.Device::secret('username', 'form').'&pwd='.Device::secret('password', 'base64form'), ['Content-Type' => 'application/x-www-form-urlencoded']);
        $answer = $response->ok() ? Xml::parse($response->body) : null;
        if ($answer === null) {
            throw new CollectFailed('This does not look like the web interface of a QNAP NAS.');
        }
        if ($answer->text('need_2sv') === '1') {
            throw new AccessDenied('This account uses 2-step verification. Use an account of its own for the panel without it.');
        }
        if ($answer->text('authPassed') !== '1') {
            throw new AccessDenied('The NAS refused the user name or password.');
        }
        $sid = $answer->text('authSid');
        if ($sid === null || preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $sid) !== 1) {
            throw new CollectFailed('The NAS accepted the account but opened no session for it.');
        }
        $this->sid = $sid;
    }

    public function signOut(): void
    {
        if ($this->sid === null) {
            return;
        }
        try {
            $this->device->get('/cgi-bin/authLogout.cgi?sid='.$this->sid);
        } catch (CollectFailed|AccessDenied) {
            // The session ends on its own.
        }
        $this->sid = null;
    }

    /**
     * Null when the NAS did not give this part.
     *
     * @param  string  $part  its name on the page
     * @param  string  $holds  the element an answer has to have
     * @param  bool  $optional  whether QTS versions without it are normal
     */
    public function read(string $part, string $target, string $holds, bool $optional = false): ?Xml
    {
        $body = $this->get($part, '/cgi-bin/'.$target.'&sid='.$this->sid, $optional);
        if ($body === null) {
            return null;
        }
        $answer = Xml::parse($body);
        if ($answer === null) {
            return $this->without($part, 'No answer', $optional);
        }
        if ($answer->text('authPassed') === '0') {
            return $this->without($part, 'Refused', $optional);
        }
        $this->succeeded++;
        if ($answer->child($holds) === null) {
            $this->parts[$part] = 'Not in the answer';

            return null;
        }
        $this->parts[$part] = 'Read';

        return $answer;
    }

    /** @return array<int, Port>|null connected ports by physical position, or null for sysinfo fallback */
    public function networkPorts(): ?array
    {
        $part = 'Network ports';
        $body = $this->get($part, '/netmgr/api.fcgi/api/net/list/v2?sid='.$this->sid, optional: true);
        if ($body === null) {
            return null;
        }
        $ports = self::parsePorts($body);
        if ($ports === null) {
            return $this->without($part, 'Not in the answer', optional: true);
        }
        $this->succeeded++;
        $this->parts[$part] = 'Read';

        return $ports;
    }

    /** @return array<int, Port>|null */
    private static function parsePorts(string $body): ?array
    {
        if (strlen($body) > self::MAX_JSON_BYTES || substr_count($body, '{') + substr_count($body, '[') > self::MAX_JSON_CONTAINERS) {
            return null;
        }
        $answer = json_decode($body, false, self::MAX_JSON_DEPTH);
        if (! is_array($answer->interface_list ?? null)) {
            return null;
        }
        $ports = [];
        $i = 0;
        foreach ($answer->interface_list as $interface) {
            if (! is_string($interface->type ?? null)) {
                return null;
            }
            if ($interface->type !== 'physical') {
                continue;
            }
            // An unplugged port still has a number. Virtual interfaces do not.
            if (++$i > 32) {
                break;
            }
            if (in_array($interface->status ?? null, ['0', 0], true)) {
                continue;
            }
            if (! in_array($interface->status ?? null, ['1', 1], true)) {
                return null;
            }
            $label = $interface->display_name ?? null;
            $speed = self::speed($interface->speed ?? null, withUnit: true);
            $highest = self::speed($interface->MaxSpeed ?? null);
            if (! is_string($label) || trim($label) === '' || strlen($label) > 120 || $speed === null || $highest === null) {
                return null;
            }
            $ports[$i] = ['label' => trim($label), 'speed' => $speed, 'highest' => $highest];
        }

        return $ports;
    }

    private static function speed(mixed $value, bool $withUnit = false): ?int
    {
        if (is_int($value) || is_float($value)) {
            return $value >= 0 && $value < 1e18 ? (int) $value : null;
        }
        if (! is_string($value) || preg_match($withUnit ? '/^\d+/' : '/^\d+\z/', $value, $match) !== 1 || strlen($match[0]) > 18) {
            return null;
        }

        return (int) $match[0];
    }

    /** @return array<string, string> */
    public function parts(): array
    {
        return $this->parts;
    }

    private function get(string $part, string $target, bool $optional): ?string
    {
        try {
            $response = $this->device->get($target);
        } catch (AccessDenied) {
            return $this->without($part, 'Refused', $optional);
        } catch (CollectFailed) {
            return $this->without($part, 'No answer', $optional);
        }
        if ($response->status === 404) {
            $this->parts[$part] = 'Not offered by this QTS';

            return null;
        }

        return $response->ok() ? $response->body : $this->without($part, 'No answer', $optional);
    }

    private function without(string $part, string $reason, bool $optional): null
    {
        $this->parts[$part] = $reason;
        $this->denied += $reason === 'Refused' ? 1 : 0;
        $this->incomplete = $this->incomplete || ! $optional;

        return null;
    }

    public function succeeded(): int
    {
        return $this->succeeded;
    }

    public function denied(): int
    {
        return $this->denied;
    }

    public function incomplete(): bool
    {
        return $this->incomplete;
    }
}
