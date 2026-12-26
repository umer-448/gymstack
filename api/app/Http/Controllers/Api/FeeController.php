<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\InteractsWithGym;
use App\Http\Controllers\Controller;
use App\Models\Fee;
use App\Models\Member;
use App\Services\FeeCollector;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

#[Group('Fees', weight: 3)]
class FeeController extends Controller
{
    use InteractsWithGym;

    public function __construct(private readonly FeeCollector $collector) {}

    /**
     * Fee receipts for the gym.
     */
    public function index(Request $request)
    {
        $gymId = $this->gymId($request);
        $query = Fee::query()->with(['member', 'package', 'collector'])->where('gym_id', $gymId);
        if ($request->filled('member_id')) {
            $query->where('member_id', $request->integer('member_id'));
        }
        if ($request->filled('from')) {
            $query->whereDate('paid_at', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('paid_at', '<=', $request->date('to'));
        }
        $page = $query->latest('paid_at')->paginate(min(100, (int) $request->input('per_page', 20)));

        return response()->json([
            'data' => $page->getCollection()->map->toApi()->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * Collect a fee and extend the due date.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'member_id' => ['required', 'integer'],
            'package_id' => ['nullable', 'integer'],
            'kind' => ['nullable', 'in:subscription,registration,training,freeze,other'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tax' => ['nullable', 'numeric', 'min:0'],
            'payment_mode' => ['nullable', 'in:cash,bank,card,wallet,online'],
            'period_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'period_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'note' => ['nullable', 'string'],
            'allow_duplicate' => ['nullable', 'boolean'],
        ]);
        $member = Member::query()->where('gym_id', $this->gymId($request))->findOrFail($data['member_id']);
        $fee = $this->collector->collect($request->user(), $member, $data);

        return response()->json(['data' => $fee->toApi()], 201);
    }

    /**
     * Remove a receipt. The member due date stays as it is.
     */
    public function destroy(Request $request, Fee $fee)
    {
        abort_unless((int) $fee->gym_id === $this->gymId($request), 404);
        $fee->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
