<?php

declare(strict_types=1);

namespace Proxmotion\QnapNas;

use Proxmotion\Extension\AccessDenied;
use Proxmotion\Extension\CollectFailed;
use Proxmotion\Extension\Device;

/** One session with the web interface of QTS, only for reading. */
final class QtsClient
{
    private ?string $sid = null;

    private int $succeeded = 0;

    private int $denied = 0;

    private string $reason = 'No answer';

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
        $answer = $this->ask($target, $optional);
        if ($answer !== null && $answer->child($holds) === null) {
            $this->parts[$part] = 'Not in the answer';

            return null;
        }
        $this->parts[$part] = $answer === null ? $this->reason : 'Read';

        return $answer;
    }

    /** @return array<string, string> */
    public function parts(): array
    {
        return $this->parts;
    }

    private function ask(string $target, bool $optional): ?Xml
    {
        try {
            $response = $this->device->get('/cgi-bin/'.$target.'&sid='.$this->sid);
        } catch (AccessDenied) {
            return $this->without('Refused', $optional);
        } catch (CollectFailed) {
            return $this->without('No answer', $optional);
        }
        if ($response->status === 404) {
            $this->reason = 'Not offered by this QTS';

            return null;
        }
        $answer = $response->ok() ? Xml::parse($response->body) : null;
        if ($answer === null) {
            return $this->without('No answer', $optional);
        }
        if ($answer->text('authPassed') === '0') {
            return $this->without('Refused', $optional);
        }
        $this->succeeded++;

        return $answer;
    }

    private function without(string $reason, bool $optional): null
    {
        $this->reason = $reason;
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
