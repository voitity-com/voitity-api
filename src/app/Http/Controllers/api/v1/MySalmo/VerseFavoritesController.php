<?php

namespace App\Http\Controllers\api\v1\MySalmo;

use App\Support\MySalmo\Catalog;
use App\Support\MySalmo\Storage;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class VerseFavoritesController
{
    public function index(Request $request, Catalog $catalog): JsonResponse
    {
        $options = $request->validate(['page' => 'sometimes|integer|min:1|max:10000', 'per_page' => 'sometimes|integer|min:1|max:30']);
        $paginator = $this->query($request)->orderByDesc('created_at')->orderBy('language')->orderBy('psalm')->orderBy('verse')
            ->paginate((int) ($options['per_page'] ?? 20), ['language', 'psalm', 'verse'], 'page', (int) ($options['page'] ?? 1));
        $editions = [];
        $data = $paginator->getCollection()->map(function ($row) use ($catalog, &$editions) {
            $language = $row->language;
            $chapters = $editions[$language] ??= $catalog->psalms($language);
            $text = $chapters[$row->psalm][$row->verse] ?? null;
            if ($text !== null) {
                return [...$catalog->verse((int) $row->psalm, (int) $row->verse, $text), 'language' => $language];
            }
            foreach ($chapters[$row->psalm] ?? [] as $reference => $text) {
                if ((int) $reference === (int) $row->verse) {
                    return [...$catalog->verse((int) $row->psalm, $reference, $text), 'language' => $language];
                }
            }

            return null;
        })->filter()->values();

        return response()->json(['data' => $data, 'meta' => ['page' => $paginator->currentPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage()]]);
    }

    public function show(Request $request, Catalog $catalog, string $language, int $psalm, int $verse): JsonResponse
    {
        [$key, $query] = $this->favorite($request, $catalog, $language, $psalm, $verse);

        return $this->status($key, $query->exists());
    }

    public function store(Request $request, Catalog $catalog, string $language, int $psalm, int $verse): JsonResponse
    {
        [$key] = $this->favorite($request, $catalog, $language, $psalm, $verse);
        DB::table(Storage::table('verse_favorites'))->insertOrIgnore([
            ...$key, 'account_id' => $request->attributes->get('mysalmo.account')->id, 'created_at' => now(),
        ]);

        return $this->status($key, true);
    }

    public function destroy(Request $request, Catalog $catalog, string $language, int $psalm, int $verse): JsonResponse
    {
        [$key, $query] = $this->favorite($request, $catalog, $language, $psalm, $verse);
        $query->delete();

        return $this->status($key, false);
    }

    private function favorite(Request $request, Catalog $catalog, string $language, int $psalm, int $verse): array
    {
        abort_unless($psalm >= 1 && $psalm <= 150 && $verse >= 1 && $verse <= 176, 404);
        $key = ['language' => $language, 'psalm' => $psalm, 'verse' => $catalog->findVerse($language, $psalm, $verse)['verse']];

        return [$key, $this->query($request)->where($key)];
    }

    private function query(Request $request): Builder
    {
        return DB::table(Storage::table('verse_favorites'))->where('account_id', $request->attributes->get('mysalmo.account')->id);
    }

    private function status(array $key, bool $saved): JsonResponse
    {
        return response()->json(['data' => [...$key, 'saved' => $saved]]);
    }
}
