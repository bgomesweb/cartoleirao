<?php

declare(strict_types=1);

namespace Cartoleirao\Services;

use Cartoleirao\Database\Connection;
use Cartoleirao\Models\League;
use Cartoleirao\Models\Score;

/**
 * End-of-season recap of one team of a league: final position, prize, how the position evolved
 * round by round, round wins, bonus rounds won and (from the Cartola API) lineup highlights.
 * Everything from the local database is computed here; the player/formation highlights come
 * from PerformanceService.
 */
class SeasonRecap
{
    public function __construct(private PerformanceService $performance)
    {
    }

    /**
     * @param array $team official_league_teams row
     * @return array<string, mixed>
     */
    public function forTeam(array $team): array
    {
        $teamId = (int) $team['id'];
        $leagueId = (int) $team['league_id'];
        $seasonId = (int) $team['season_id'];

        $league = League::findById($leagueId);
        $ranking = Score::overallRanking($leagueId, $seasonId);
        $position = null;
        foreach ($ranking as $i => $row) {
            if ((int) $row['official_league_team_id'] === $teamId) {
                $position = $i + 1;
                break;
            }
        }

        $byTeam = Score::pointsByTeamAndRound($leagueId, $seasonId);
        $mine = $byTeam[$teamId] ?? [];
        ksort($mine);

        // Round-by-round standings: rank inside each round and in the running total.
        $roundNumbers = [];
        foreach ($byTeam as $points) {
            $roundNumbers = array_merge($roundNumbers, array_keys($points));
        }
        $roundNumbers = array_values(array_unique($roundNumbers));
        sort($roundNumbers);

        $running = [];
        $history = [];
        $roundWins = 0;
        $roundsLed = 0;
        foreach ($roundNumbers as $n) {
            $roundPoints = [];
            foreach ($byTeam as $id => $points) {
                if (isset($points[$n])) {
                    $roundPoints[$id] = $points[$n];
                }
                $running[$id] = ($running[$id] ?? 0.0) + ($points[$n] ?? 0.0);
            }
            arsort($roundPoints);
            arsort($running);
            if (!isset($mine[$n])) {
                continue;
            }
            $roundRank = array_search($teamId, array_keys($roundPoints), true) + 1;
            $overallRank = array_search($teamId, array_keys($running), true) + 1;
            $roundWins += $roundRank === 1 ? 1 : 0;
            $roundsLed += $overallRank === 1 ? 1 : 0;
            $history[] = ['round' => $n, 'points' => $mine[$n], 'round_rank' => $roundRank, 'position' => $overallRank];
        }

        $total = array_sum($mine);
        $best = null;
        $worst = null;
        foreach ($history as $h) {
            $best = $best === null || $h['points'] > $best['points'] ? $h : $best;
            $worst = $worst === null || $h['points'] < $worst['points'] ? $h : $worst;
        }
        $positions = array_column($history, 'position');

        $bonusWon = [];
        foreach ($this->bonusRounds($leagueId, $seasonId) as $bonus) {
            foreach ($history as $h) {
                if ($h['round'] === (int) $bonus['round_number'] && $h['round_rank'] === 1) {
                    $bonusWon[] = ['round' => $h['round'], 'prize' => $bonus['prize_amount'] !== null ? (float) $bonus['prize_amount'] : null];
                }
            }
        }

        $standing = null;
        if (($league['type'] ?? '') === 'round_robin' && $team['standing_position'] !== null) {
            $position = (int) $team['standing_position'];
            $standing = [
                'points' => (int) $team['standing_points'],
                'wins' => (int) $team['standing_wins'],
                'draws' => (int) $team['standing_draws'],
                'losses' => (int) $team['standing_losses'],
            ];
        }

        $leaderPoints = $ranking ? (float) $ranking[0]['total_points'] : 0.0;
        $prize = $position !== null && $position <= 8 && isset($league["prize_{$position}"]) && $league["prize_{$position}"] !== null
            ? (float) $league["prize_{$position}"]
            : null;

        $perf = $history ? $this->performance->forTeam((int) $team['cartola_team_id'], array_column($history, 'round')) : null;

        return [
            'league' => $league,
            'position' => $position,
            'teams' => count($ranking),
            'total' => $total,
            'average' => $history ? $total / count($history) : 0.0,
            'rounds' => count($history),
            'gap_to_leader' => $position === 1 ? 0.0 : max(0.0, $leaderPoints - $total),
            'prize' => $prize,
            'standing' => $standing,
            'history' => $history,
            'best' => $best,
            'worst' => $worst,
            'round_wins' => $roundWins,
            'rounds_led' => $roundsLed,
            'best_position' => $positions ? min($positions) : null,
            'worst_position' => $positions ? max($positions) : null,
            'bonus_won' => $bonusWon,
            'perf' => $perf,
        ];
    }

    private function bonusRounds(int $leagueId, int $seasonId): array
    {
        $stmt = Connection::get()->prepare('SELECT round_number, prize_amount FROM bonus_rounds WHERE league_id = ? AND season_id = ?');
        $stmt->execute([$leagueId, $seasonId]);

        return $stmt->fetchAll();
    }
}
