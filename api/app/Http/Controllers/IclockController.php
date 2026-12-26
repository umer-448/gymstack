<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\Member;
use App\Services\AttendanceRecorder;
use Carbon\Carbon;
use Illuminate\Http\Request;

class IclockController extends Controller
{
    public function __construct(private readonly AttendanceRecorder $attendance) {}

    /**
     * ZKTeco ADMS handshake. Devices call this on their own. It is not part of the staff API.
     */
    public function handshake(Request $request)
    {
        $device = $this->device($request);
        $device->forceFill(['status' => 'online', 'last_seen_at' => now(), 'ip_address' => $request->ip()])->save();

        return response("GET OPTION FROM: {$device->serial_number}\nATTLOGStamp=0\nOPERLOGStamp=0\nErrorDelay=60\nDelay=30\nTransInterval=1\nRealtime=1\n", 200)
            ->header('Content-Type', 'text/plain');
    }

    /**
     * Receive ATTLOG punches pushed by a ZKTeco terminal.
     */
    public function receive(Request $request)
    {
        $device = $this->device($request);
        $device->forceFill(['status' => 'online', 'last_seen_at' => now()])->save();
        $table = strtoupper((string) $request->query('table', ''));
        $body = $request->getContent();
        if ($table === 'ATTLOG' || str_contains($body, "\t")) {
            foreach (preg_split("/\r\n|\n|\r/", $body) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $parts = preg_split("/\t+/", $line);
                if (count($parts) < 2) {
                    $parts = preg_split('/\s+/', $line);
                }
                $pin = $parts[0] ?? null;
                $time = $parts[1] ?? null;
                $status = (int) ($parts[2] ?? 0);
                if (! $pin || ! $time) {
                    continue;
                }
                try {
                    $at = Carbon::parse($time);
                } catch (\Throwable) {
                    continue;
                }
                $this->attendance->punch(
                    gymId: $device->gym_id,
                    branchId: $device->branch_id,
                    at: $at,
                    direction: $status === 1 ? 'out' : 'in',
                    source: 'device',
                    device: $device,
                    pin: (string) $pin,
                );
            }
        }

        return response('OK', 200)->header('Content-Type', 'text/plain');
    }

    /**
     * Device asks for the next allow or block command.
     */
    public function getRequest(Request $request)
    {
        $device = $this->device($request);
        $device->forceFill(['status' => 'online', 'last_seen_at' => now()])->save();
        $command = DeviceCommand::query()
            ->where('device_id', $device->id)
            ->where('status', 'pending')
            ->orderBy('id')
            ->first();
        if (! $command) {
            return response('OK', 200)->header('Content-Type', 'text/plain');
        }
        $command->status = 'sent';
        $command->save();

        return response('C:'.$command->id.':'.$command->body, 200)->header('Content-Type', 'text/plain');
    }

    /**
     * Device reports that a command finished.
     */
    public function deviceCmd(Request $request)
    {
        $device = $this->device($request);
        $body = $request->getContent();
        if (preg_match('/ID=(\d+)/', $body, $match)) {
            $command = DeviceCommand::query()->where('device_id', $device->id)->find($match[1]);
            if ($command) {
                $command->status = 'done';
                $command->save();
                $this->markSynced($device, $command->body, str_contains($command->body, 'UPDATE USERINFO'));
            }
        }

        return response('OK', 200)->header('Content-Type', 'text/plain');
    }

    private function device(Request $request): Device
    {
        $serial = (string) $request->query('SN', '');
        abort_if($serial === '', 400, 'Missing SN');
        $device = Device::query()->where('serial_number', $serial)->first();
        abort_unless($device, 401, 'Unknown device');

        return $device;
    }

    private function markSynced(Device $device, string $body, bool $synced): void
    {
        if (! preg_match('/PIN=([^\s]+)/', $body, $match)) {
            return;
        }
        Member::query()
            ->where('gym_id', $device->gym_id)
            ->where('membership_no', $match[1])
            ->update(['is_synced' => $synced]);
    }
}
