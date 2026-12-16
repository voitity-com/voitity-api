<?php

namespace App\Http\Controllers\api\v1\MySalmo;

use App\Support\MySalmo\Catalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReadingController
{
    public function daily(Request $request, Catalog $catalog): JsonResponse
    {
        $language = $this->language($request);

        return $this->response($language, $catalog->daily($language));
    }

    public function random(Request $request, Catalog $catalog): JsonResponse
    {
        $language = $this->language($request);

        return $this->response($language, $catalog->random($language))->header('Cache-Control', 'no-store');
    }

    public function index(Request $request, Catalog $catalog): JsonResponse
    {
        $language = $this->language($request);
        $options = $request->validate([
            'q' => 'sometimes|nullable|string|max:100',
            'page' => 'sometimes|integer|min:1|max:10000',
            'per_page' => 'sometimes|integer|min:1|max:30',
        ]);
        $items = $catalog->search($language, $options['q'] ?? '');
        $page = (int) ($options['page'] ?? 1);
        $limit = (int) ($options['per_page'] ?? 20);

        return response()->json([
            'data' => array_slice($items, ($page - 1) * $limit, $limit),
            'edition' => Catalog::EDITIONS[$language],
            'meta' => ['page' => $page, 'per_page' => $limit, 'total' => count($items), 'last_page' => max(1, (int) ceil(count($items) / $limit))],
        ]);
    }

    public function show(Request $request, int $psalm, Catalog $catalog): JsonResponse
    {
        $language = $this->language($request);
        $verses = $catalog->psalms($language)[$psalm] ?? abort(404);

        return $this->response($language, [
            'psalm' => $psalm,
            'verses' => array_values(array_map(fn ($reference, $text) => $catalog->verse($psalm, $reference, $text), array_keys($verses), $verses)),
        ]);
    }

    private function response(string $language, array $data): JsonResponse
    {
        return response()->json(['data' => $data, 'edition' => Catalog::EDITIONS[$language]]);
    }

    private function language(Request $request): string
    {
        return $request->validate(['lang' => 'sometimes|in:es,en'])['lang'] ?? 'es';
    }
}
