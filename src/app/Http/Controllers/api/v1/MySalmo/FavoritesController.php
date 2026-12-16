<?php

namespace App\Http\Controllers\api\v1\MySalmo;

use App\Support\MySalmo\Catalog;
use App\Support\MySalmo\Storage;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class FavoritesController
{
    public function index(Request $request, Catalog $catalog): JsonResponse
    {
        $options = $request->validate(['lang' => 'sometimes|in:es,en', 'page' => 'sometimes|integer|min:1|max:10000', 'per_page' => 'sometimes|integer|min:1|max:30']);
        $language = $options['lang'] ?? 'es';
        $psalms = $catalog->psalms($language);
        $paginator = $this->query($request)->orderByDesc('created_at')->orderBy('psalm')
            ->paginate((int) ($options['per_page'] ?? 20), ['psalm', 'created_at'], 'page', (int) ($options['page'] ?? 1));
        $data = $paginator->getCollection()->map(fn ($row) => $catalog->summary((int) $row->psalm, $psalms[$row->psalm]))->values();

        return response()->json(['data' => $data, 'meta' => ['page' => $paginator->currentPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage()]]);
    }

    public function show(Request $request, int $psalm): JsonResponse
    {
        $this->validPsalm($psalm);

        return response()->json(['data' => ['psalm' => $psalm, 'saved' => $this->query($request)->where('psalm', $psalm)->exists()]]);
    }

    public function store(Request $request, int $psalm): JsonResponse
    {
        $this->validPsalm($psalm);
        DB::table(Storage::table('favorites'))->insertOrIgnore([
            'account_id' => $request->attributes->get('mysalmo.account')->id, 'psalm' => $psalm, 'created_at' => now(),
        ]);

        return response()->json(['data' => ['psalm' => $psalm, 'saved' => true]]);
    }

    public function destroy(Request $request, int $psalm): JsonResponse
    {
        $this->validPsalm($psalm);
        $this->query($request)->where('psalm', $psalm)->delete();

        return response()->json(['data' => ['psalm' => $psalm, 'saved' => false]]);
    }

    private function query(Request $request): Builder
    {
        return DB::table(Storage::table('favorites'))->where('account_id', $request->attributes->get('mysalmo.account')->id);
    }

    private function validPsalm(int $psalm): void
    {
        abort_unless($psalm >= 1 && $psalm <= 150, 404);
    }
}
