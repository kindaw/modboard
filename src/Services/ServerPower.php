<?php

namespace Kindaw\Modboard\Services;

use App\Models\Server;
use App\Repositories\Daemon\DaemonServerRepository;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Kindaw\Modboard\Exceptions\ApplyException;

/**
 * Start, stop and console messages, for Force apply only. The one class besides ServerFiles that talks
 * to Wings (docs/design.md section 10). power() is async (202); wait with ServerStatus.
 * power() logs server:power.* activity with no user when run from a job, so the job logs its own.
 */
class ServerPower
{
    public function stop(Server $server): void
    {
        $this->power($server, 'stop');
    }

    public function start(Server $server): void
    {
        $this->power($server, 'start');
    }

    /**
     * Say something to the players. Never throws: a 502 just means the server is offline.
     */
    public function say(Server $server, string $message): bool
    {
        // One console line: no newlines or control characters.
        $message = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $message));
        if ($message === '') {
            return false;
        }
        try {
            $response = $server->send('say '.mb_substr($message, 0, 200));
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        return is_object($response) && method_exists($response, 'getStatusCode') && $response->getStatusCode() < 300;
    }

    protected function power(Server $server, string $action): void
    {
        try {
            app(DaemonServerRepository::class)->setServer($server)->power($action);
        } catch (ConnectionException|TransferException $e) {
            throw new ApplyException('wings_unreachable', [], $e);
        } catch (RequestException $e) {
            throw new ApplyException('power_failed', ['action' => $action, 'status' => $e->response->status()], $e);
        }
    }
}
