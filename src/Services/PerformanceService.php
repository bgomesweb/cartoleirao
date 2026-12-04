<?php

declare(strict_types=1);

namespace Cartoleirao\Services;

/**
 * Season performance of one team, built from the Cartola API's per-round view of the team
 * (/time/id/{id}/{round}): points, patrimony and its variation, starters and captain. Past rounds
 * never change, so each one is cached on disk after the first fetch.
 */
class PerformanceService
{
    private const ROUND_TTL = 21600;
    private const TOP = 5;

    private string $dir;

    public function __construct(private CartolaApiClient $api)
    {
        $this->dir = sys_get_temp_dir() . '/cartoleirao-perf';
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
    }

    /**
     * @param int[] $rounds round numbers that have a score
     * @return array{rounds: array[], crest: ?string, most_picked: array[], most_captain: array[], missing: int}
     */
    public function forTeam(int $cartolaTeamId, array $rounds): array
    {
        $responses = [];
        $missing = [];
        foreach ($rounds as $n) {
            $cached = $this->read("v2-{$cartolaTeamId}-{$n}");
            if ($cached !== null) {
                $responses[$n] = $cached;
            } else {
                $missing[] = $n;
            }
        }
        if ($missing) {
            foreach ($this->api->teamRounds($cartolaTeamId, $missing) as $n => $response) {
                $responses[$n] = $this->compact($response);
                $this->write("v2-{$cartolaTeamId}-{$n}", $responses[$n]);
            }
        }
        ksort($responses);

        $picked = [];
        $captains = [];
        $series = [];
        $scorers = [];
        $bestSingle = null;
        $formations = [];
        $crest = null;
        foreach ($responses as $n => $r) {
            $crest = $r['crest'] ?? $crest;
            $series[] = ['round' => $n, 'points' => $r['points'], 'patrimony' => $r['patrimony'], 'variation' => $r['variation']];
            if ($r['formation'] !== null) {
                $formations[$r['formation']] = ($formations[$r['formation']] ?? 0) + 1;
            }
            foreach ($r['players'] as $p) {
                $picked[$p['id']] ??= $p + ['count' => 0];
                $picked[$p['id']]['count']++;
                $scorers[$p['id']] ??= $p + ['count' => 0, 'total' => 0.0];
                $scorers[$p['id']]['count']++;
                $scorers[$p['id']]['total'] += $p['points'];
                if ($bestSingle === null || $p['points'] > $bestSingle['points']) {
                    $bestSingle = $p + ['round' => $n];
                }
                if ($p['id'] === $r['captain_id']) {
                    $captains[$p['id']] ??= $p + ['count' => 0, 'total' => 0.0];
                    $captains[$p['id']]['count']++;
                    $captains[$p['id']]['total'] += $p['points'];
                }
            }
        }

        return [
            'rounds' => $series,
            'crest' => $crest,
            'most_picked' => self::top($picked),
            'most_captain' => self::top($captains),
            'top_scorers' => self::topBy($scorers, 'total'),
            'best_single' => $bestSingle,
            'formations' => self::formationList($formations),
            'missing' => count($rounds) - count($responses),
        ];
    }

    private static function top(array $players): array
    {
        usort($players, fn($a, $b) => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

        return array_slice($players, 0, self::TOP);
    }

    /** @return array[] players sorted by a numeric field (best first), then by name */
    private static function topBy(array $players, string $field): array
    {
        usort($players, fn($a, $b) => [$b[$field], $a['name']] <=> [$a[$field], $b['name']]);

        return array_slice($players, 0, self::TOP);
    }

    /** @return array[] [['name' => '4-3-3', 'count' => n], ...] most used first */
    private static function formationList(array $counts): array
    {
        arsort($counts);
        $list = [];
        foreach ($counts as $name => $count) {
            $list[] = ['name' => (string) $name, 'count' => $count];
        }

        return $list;
    }

    /** Cartola's esquema_id => formation. */
    private const FORMATIONS = [1 => '3-4-3', 2 => '3-5-2', 3 => '4-3-3', 4 => '4-4-2', 5 => '4-5-1', 6 => '5-3-2', 7 => '5-4-1'];
    private const POSITIONS = [1 => 'Goleiro', 2 => 'Lateral', 3 => 'Zagueiro', 4 => 'Meia', 5 => 'Atacante', 6 => 'Técnico'];

    private function compact(array $response): array
    {
        $players = [];
        foreach ($response['atletas'] ?? [] as $a) {
            $players[] = [
                'id' => (int) $a['atleta_id'],
                'name' => $a['apelido'] ?? '',
                'photo' => isset($a['foto']) ? str_replace('FORMATO', '220x220', $a['foto']) : null,
                'points' => round((float) ($a['pontos_num'] ?? 0), 2),
                'position' => self::POSITIONS[(int) ($a['posicao_id'] ?? 0)] ?? '',
            ];
        }

        return [
            'points' => round((float) ($response['pontos'] ?? 0), 2),
            'patrimony' => isset($response['patrimonio']) ? round((float) $response['patrimonio'], 2) : null,
            'variation' => isset($response['variacao_patrimonio']) ? round((float) $response['variacao_patrimonio'], 2) : null,
            'crest' => $response['time']['url_escudo_png'] ?? $response['time']['url_escudo_svg'] ?? null,
            'formation' => self::FORMATIONS[(int) ($response['esquema_id'] ?? 0)] ?? null,
            'captain_id' => isset($response['capitao_id']) ? (int) $response['capitao_id'] : null,
            'players' => $players,
        ];
    }

    private function read(string $key): ?array
    {
        $file = "{$this->dir}/{$key}.json";
        if (!is_file($file) || (time() - (int) filemtime($file)) > self::ROUND_TTL) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : null;
    }

    private function write(string $key, array $data): void
    {
        $file = "{$this->dir}/{$key}.json";
        $tmp = $file . '.' . getmypid();
        if (@file_put_contents($tmp, json_encode($data)) !== false) {
            @rename($tmp, $file);
        }
    }
}
