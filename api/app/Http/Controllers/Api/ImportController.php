<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\InteractsWithGym;
use App\Http\Controllers\Controller;
use App\Models\AttendanceLog;
use App\Models\Enquiry;
use App\Models\Fee;
use App\Models\ImportBatch;
use App\Models\Member;
use App\Models\Package;
use App\Models\Visitor;
use App\Services\TecGymImporter;
use App\Services\TecGymPuller;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

#[Group('Import', weight: 5)]
class ImportController extends Controller
{
    use InteractsWithGym;

    public function __construct(
        private readonly TecGymImporter $importer,
        private readonly TecGymPuller $puller,
    ) {}

    /**
     * Past imports for this gym. Passwords from those runs are not stored.
     */
    public function index(Request $request)
    {
        return response()->json($this->pagePayload(
            ImportBatch::query()->where('gym_id', $this->gymId($request))->latest(),
            $request,
            fn (ImportBatch $batch) => $batch->toApi(),
        ));
    }

    /**
     * Import a TecGym-shaped JSON file. Passwords from the old system are ignored.
     */
    public function json(Request $request)
    {
        $data = $request->validate([
            'file' => ['nullable', 'file', 'max:20480'],
            'payload' => ['nullable', 'array'],
        ]);
        $payload = $data['payload'] ?? null;
        if ($request->file('file')) {
            $decoded = json_decode(file_get_contents($request->file('file')->getRealPath()), true);
            if (! is_array($decoded)) {
                abort(422, 'The file is not JSON.');
            }
            $payload = $decoded;
        }
        if (! is_array($payload)) {
            abort(422, 'Upload a JSON file or send a payload object.');
        }
        $result = $this->importer->import($request->user(), $payload);

        return response()->json([
            'data' => $this->importer->responseSummary($result['batch'], $result['passwords']),
        ], 201);
    }

    /**
     * Read TecGym over HTTPS and copy lists into this gym. Login is the only write sent to TecGym.
     */
    public function pull(Request $request)
    {
        $data = $request->validate([
            'base_url' => ['required', 'string', 'max:200'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $result = $this->puller->pull($request->user(), $data['base_url'], $data['email'], $data['password']);

        return response()->json([
            'data' => $this->importer->responseSummary($result['batch'], $result['passwords']),
        ], 201);
    }

    /**
     * Download this gym as JSON so it can be moved again.
     */
    public function export(Request $request)
    {
        $gymId = $this->gymId($request);

        return response()->json(['data' => [
            'packages' => Package::query()->where('gym_id', $gymId)->get()->map->toApi()->values(),
            'members' => Member::query()->with(['package', 'trainer', 'gym'])->where('gym_id', $gymId)->get()->map->toApi()->values(),
            'fees' => Fee::query()->with(['member', 'package'])->where('gym_id', $gymId)->get()->map->toApi()->values(),
            'visitors' => Visitor::query()->where('gym_id', $gymId)->get()->map->toApi()->values(),
            'enquiries' => Enquiry::query()->where('gym_id', $gymId)->get()->map->toApi()->values(),
            'attendance' => AttendanceLog::query()->where('gym_id', $gymId)->latest('punched_at')->limit(5000)->get()->map->toApi()->values(),
        ]]);
    }
}
