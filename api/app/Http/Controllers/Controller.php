<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

abstract class Controller
{
    protected function perPage(Request $request): int
    {
        $perPage = (int) $request->input('per_page', 15);
        if ($perPage < 1) {
            $perPage = 15;
        }

        return min(100, $perPage);
    }

    /**
     * @param  Builder<Model>  $query
     * @return array{data: Collection, meta: array<string, int|null>}
     */
    protected function pagePayload($query, Request $request, callable $present): array
    {
        $page = $query->paginate($this->perPage($request));

        return [
            'data' => collect($page->items())->map($present)->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => max(1, $page->lastPage()),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
        ];
    }
}
