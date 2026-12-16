<?php

namespace App\Support\MySalmo;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class Catalog
{
    public const EDITIONS = [
        'es' => ['code' => 'NBV', 'name' => 'Biblica® Open Nueva Biblia Viva™'],
        'en' => ['code' => 'BSB', 'name' => 'Berean Standard Bible'],
    ];

    private const DAILY = [
        [23, 1], [46, 1], [121, 2], [27, 1], [118, 24], [34, 8], [91, 2],
        [16, 11], [42, 1], [119, 105], [37, 5], [62, 5], [103, 2], [100, 5],
        [90, 12], [4, 8], [51, 10], [19, 14], [63, 3], [130, 5], [139, 14],
        [32, 8], [56, 3], [65, 11], [73, 26], [40, 1], [145, 18], [150, 6],
        [5, 3], [9, 1], [18, 2], [25, 4], [133, 1], [117, 1], [138, 8],
    ];

    public function psalms(string $language): array
    {
        return json_decode(file_get_contents(resource_path("mysalmo/{$language}.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    public function verse(int $psalm, string|int $reference, string $text): array
    {
        $parts = explode('-', (string) $reference);

        return ['psalm' => $psalm, 'verse' => (int) $parts[0], 'end_verse' => (int) end($parts), 'reference' => (string) $reference, 'text' => $text];
    }

    public function daily(string $language): array
    {
        $today = now('America/Bogota')->startOfDay();
        $epoch = Carbon::parse('2026-12-16', 'America/Bogota');
        $offset = (int) $epoch->diffInDays($today, false);
        $count = count(self::DAILY);
        [$psalm, $verse] = self::DAILY[(($offset % $count) + $count) % $count];

        return [...$this->findVerse($language, $psalm, $verse), 'date' => $today->toDateString()];
    }

    public function findVerse(string $language, int $psalm, int $number): array
    {
        foreach ($this->psalms($language)[$psalm] as $reference => $text) {
            $item = $this->verse($psalm, $reference, $text);
            if ($item['verse'] <= $number && $item['end_verse'] >= $number) {
                return $item;
            }
        }
        abort(404, 'Verse not found.');
    }

    public function random(string $language): array
    {
        $all = $this->psalms($language);
        $count = array_sum(array_map('count', $all));
        $offset = random_int(0, $count - 1);
        foreach ($all as $psalm => $verses) {
            if ($offset < count($verses)) {
                $reference = array_keys($verses)[$offset];

                return $this->verse($psalm, $reference, $verses[$reference]);
            }
            $offset -= count($verses);
        }
        throw new \LogicException('The catalog is empty.');
    }

    public function summary(int $number, array $verses, ?array $match = null): array
    {
        return ['psalm' => $number, 'verse_count' => count($verses), 'excerpt' => Str::limit((string) reset($verses), 160), 'match' => $match];
    }

    public function search(string $language, string $query): array
    {
        $query = Str::lower(Str::ascii(trim($query)));
        $reference = null;
        if (preg_match('/^(?:(?:salmos?|psalms?)\s+)?(\d{1,3})(?:\s*:\s*(\d{1,3}))?$/', $query, $matches)) {
            $reference = [(int) $matches[1], (int) ($matches[2] ?? 0)];
        }
        $words = preg_split('/\s+/', $query, -1, PREG_SPLIT_NO_EMPTY);
        $results = [];
        foreach ($this->psalms($language) as $number => $verses) {
            if ($reference && $number !== $reference[0]) {
                continue;
            }
            $matched = null;
            if ($query !== '' && (! $reference || $reference[1] > 0)) {
                foreach ($verses as $key => $text) {
                    $verse = $this->verse($number, $key, $text);
                    $normalized = Str::lower(Str::ascii($text));
                    $found = $reference
                        ? $verse['verse'] <= $reference[1] && $verse['end_verse'] >= $reference[1]
                        : collect($words)->every(fn ($word) => str_contains($normalized, $word));
                    if ($found) {
                        $matched = [...$verse, 'text' => Str::limit($text, 200)];
                        break;
                    }
                }
                if (! $matched) {
                    continue;
                }
            }
            $results[] = $this->summary($number, $verses, $matched);
        }

        return $results;
    }
}
