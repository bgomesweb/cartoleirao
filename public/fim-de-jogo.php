<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Config/bootstrap.php';

\Cartoleirao\Models\Season::guardPublicPage(false);

use Cartoleirao\Models\OfficialLeagueTeam;
use Cartoleirao\Models\Season;
use Cartoleirao\Services\CartolaApiClient;
use Cartoleirao\Services\PerformanceService;
use Cartoleirao\Services\SeasonRecap;

$team = OfficialLeagueTeam::findById((int) ($_GET['id'] ?? 0));
if (!$team) {
    http_response_code(404);
}

$season = $team ? Season::findById((int) $team['season_id']) : null;
// The recap only exists once the season is closed; before that the team's performance page is the right place.
if ($team && (!$season || empty($season['finished_at']))) {
    redirect('desempenho.php?id=' . (int) $team['id']);
}

$teamName = $team ? ($team['team_name'] ?: 'Time ' . $team['cartola_team_id']) : 'Time não encontrado';
$recap = $team ? (new SeasonRecap(new PerformanceService(new CartolaApiClient())))->forTeam($team) : null;
$perf = $recap['perf'] ?? null;
$crest = $team['crest_url'] ?? ($perf['crest'] ?? null);
$hasData = $recap && $recap['rounds'] > 0;

$fmt = fn(float $v): string => number_format($v, 2, ',', '.');
$money = fn(float $v): string => 'R$ ' . number_format($v, 2, ',', '.');
$medals = [1 => '🥇', 2 => '🥈', 3 => '🥉'];
$position = $recap['position'] ?? null;

$headline = match (true) {
    $position === 1 => 'Campeão!',
    $position !== null && $position <= 3 => 'No pódio!',
    $position !== null && $position <= 8 => 'Entre os premiados',
    default => 'Temporada encerrada',
};

$patrimony = $perf && $perf['rounds'] ? end($perf['rounds'])['patrimony'] : null;
$patrimonyGain = $perf ? array_sum(array_map(fn($r) => (float) $r['variation'], $perf['rounds'])) : 0.0;
$mvp = $perf['top_scorers'][0] ?? null;
$captain = $perf['most_captain'][0] ?? null;
$formation = $perf['formations'][0] ?? null;

function recapPlayerRank(array $players, string $metric): string
{
    ob_start(); ?>
    <div class="rk-list">
        <?php foreach ($players as $i => $p): ?>
            <div class="rk-row <?= $i === 0 ? 'top-1' : '' ?>">
                <div class="rk-pos"><b><?= $i + 1 ?></b></div>
                <?php if (!empty($p['photo'])): ?>
                    <img src="<?= e($p['photo']) ?>" class="player-photo" alt="" loading="lazy">
                <?php else: ?>
                    <span class="crest-fallback player-photo"><i class="fa-solid fa-user"></i></span>
                <?php endif; ?>
                <div class="min-w-0">
                    <div class="rk-name"><?= e($p['name']) ?></div>
                    <div class="rk-sub"><?= e($p['position'] ?? '') ?> · <?= (int) $p['count'] ?> rodada(s)</div>
                </div>
                <div class="rk-points"><?= $metric === 'total' ? number_format((float) $p['total'], 2, ',', '.') : (int) $p['count'] ?>
                    <small><?= $metric === 'total' ? 'pts' : 'vezes' ?></small></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

$pageTitle = 'Resumo da temporada — ' . $teamName;
$extraScripts = $hasData ? ['https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js', 'assets/js/fim-de-jogo.js?v=' . (@filemtime(__DIR__ . '/assets/js/fim-de-jogo.js') ?: time())] : [];
require __DIR__ . '/includes/header.php';
?>

<div class="container eg">
    <a href="classificacao.php?liga_id=<?= (int) ($team['league_id'] ?? 0) ?>" class="back-link"><i class="fa-solid fa-chevron-left"></i> Classificação</a>

    <?php if (!$team): ?>
        <div class="empty-state"><i class="fa-regular fa-face-frown"></i>Time não encontrado.</div>
    <?php else: ?>
        <section class="eg-hero <?= $position !== null && $position <= 3 ? 'pos-' . $position : '' ?>">
            <div class="eg-hero-year">Temporada <?= (int) $season['year'] ?> · <?= e($recap['league']['name'] ?? '') ?></div>
            <?php if (!empty($crest)): ?>
                <img src="<?= e($crest) ?>" class="eg-crest" alt="">
            <?php else: ?>
                <span class="crest-fallback eg-crest"><i class="fa-solid fa-shield"></i></span>
            <?php endif; ?>
            <h1><?= e($teamName) ?></h1>
            <?php if (!empty($team['owner_name'])): ?><div class="eg-owner"><?= e($team['owner_name']) ?></div><?php endif; ?>

            <?php if ($position !== null): ?>
                <div class="eg-position">
                    <?php if (isset($medals[$position])): ?><span class="eg-medal"><?= $medals[$position] ?></span><?php endif; ?>
                    <b><?= $position ?>º</b>
                    <span>de <?= (int) $recap['teams'] ?> times</span>
                </div>
            <?php endif; ?>
            <div class="eg-headline"><?= e($headline) ?></div>
            <?php if ($recap['prize'] !== null): ?>
                <div class="eg-prize"><i class="fa-solid fa-trophy"></i> Prêmio: <?= $money($recap['prize']) ?></div>
            <?php endif; ?>
        </section>

        <?php if (!$hasData): ?>
            <div class="empty-state"><i class="fa-solid fa-chart-line"></i>Esse time não tem rodadas pontuadas na temporada.</div>
        <?php else: ?>
            <?php if ($perf && $perf['missing'] > 0): ?>
                <div class="live-note">Não foi possível carregar <?= (int) $perf['missing'] ?> rodada(s) do Cartola agora; os destaques de jogadores podem estar incompletos.</div>
            <?php endif; ?>

            <div class="eg-cards">
                <div class="eg-card eg-card-wide">
                    <small>Pontuação total</small>
                    <b><?= $fmt($recap['total']) ?></b>
                    <span>
                        <?php if ($recap['standing']): ?>
                            <?= $recap['standing']['points'] ?> pts · <?= $recap['standing']['wins'] ?>V <?= $recap['standing']['draws'] ?>E <?= $recap['standing']['losses'] ?>D no confronto
                        <?php elseif ($position === 1): ?>
                            Líder da liga
                        <?php else: ?>
                            <?= $fmt($recap['gap_to_leader']) ?> pts atrás do 1º colocado
                        <?php endif; ?>
                    </span>
                </div>
                <div class="eg-card">
                    <small>Média por rodada</small>
                    <b><?= $fmt($recap['average']) ?></b>
                    <span><?= (int) $recap['rounds'] ?> rodadas</span>
                </div>
                <div class="eg-card eg-good">
                    <small>Melhor rodada</small>
                    <b><?= $fmt($recap['best']['points']) ?></b>
                    <span>Rodada <?= (int) $recap['best']['round'] ?> · <?= (int) $recap['best']['round_rank'] ?>º da rodada</span>
                </div>
                <div class="eg-card eg-bad">
                    <small>Pior rodada</small>
                    <b><?= $fmt($recap['worst']['points']) ?></b>
                    <span>Rodada <?= (int) $recap['worst']['round'] ?> · <?= (int) $recap['worst']['round_rank'] ?>º da rodada</span>
                </div>
                <div class="eg-card">
                    <small>Rodadas vencidas</small>
                    <b><?= (int) $recap['round_wins'] ?></b>
                    <span>1º lugar na rodada</span>
                </div>
                <div class="eg-card">
                    <small>Na liderança</small>
                    <b><?= (int) $recap['rounds_led'] ?></b>
                    <span>rodadas · melhor <?= (int) $recap['best_position'] ?>º, pior <?= (int) $recap['worst_position'] ?>º</span>
                </div>
                <?php if ($recap['bonus_won']): ?>
                    <div class="eg-card eg-gold">
                        <small>Rodadas bônus vencidas</small>
                        <b><?= count($recap['bonus_won']) ?></b>
                        <span>
                            <?= e(implode(', ', array_map(fn($b) => 'R' . $b['round'], $recap['bonus_won']))) ?>
                            <?php $bonusTotal = array_sum(array_map(fn($b) => (float) $b['prize'], $recap['bonus_won'])); ?>
                            <?= $bonusTotal > 0 ? ' · ' . $money($bonusTotal) : '' ?>
                        </span>
                    </div>
                <?php endif; ?>
                <?php if ($patrimony !== null): ?>
                    <div class="eg-card">
                        <small>Patrimônio final</small>
                        <b>C$ <?= $fmt((float) $patrimony) ?></b>
                        <span class="<?= $patrimonyGain >= 0 ? 'variacao-up' : 'variacao-down' ?>"><?= ($patrimonyGain >= 0 ? '+' : '') . $fmt($patrimonyGain) ?> na temporada</span>
                    </div>
                <?php endif; ?>
                <?php if ($formation): ?>
                    <div class="eg-card">
                        <small>Esquema preferido</small>
                        <b><?= e($formation['name']) ?></b>
                        <span>usado em <?= (int) $formation['count'] ?> rodadas</span>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($mvp || !empty($perf['best_single']) || $captain): ?>
                <div class="eg-cards eg-players">
                    <?php if ($mvp): ?>
                        <div class="eg-card eg-player">
                            <?php if (!empty($mvp['photo'])): ?><img src="<?= e($mvp['photo']) ?>" alt="" loading="lazy"><?php endif; ?>
                            <small>Craque do time</small>
                            <b><?= e($mvp['name']) ?></b>
                            <span><?= $fmt((float) $mvp['total']) ?> pts em <?= (int) $mvp['count'] ?> rodadas</span>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($perf['best_single'])): ?>
                        <div class="eg-card eg-player">
                            <?php if (!empty($perf['best_single']['photo'])): ?><img src="<?= e($perf['best_single']['photo']) ?>" alt="" loading="lazy"><?php endif; ?>
                            <small>Melhor atuação</small>
                            <b><?= e($perf['best_single']['name']) ?></b>
                            <span><?= $fmt((float) $perf['best_single']['points']) ?> pts na rodada <?= (int) $perf['best_single']['round'] ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if ($captain): ?>
                        <div class="eg-card eg-player">
                            <?php if (!empty($captain['photo'])): ?><img src="<?= e($captain['photo']) ?>" alt="" loading="lazy"><?php endif; ?>
                            <small>Capitão da temporada</small>
                            <b><?= e($captain['name']) ?></b>
                            <span><?= (int) $captain['count'] ?>x capitão · <?= $fmt((float) $captain['total']) ?> pts</span>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <h2 class="bench-title">Posição na liga rodada a rodada</h2>
            <div class="perf-chart"><canvas id="chart-posicao" aria-label="Posição na liga por rodada"></canvas></div>

            <h2 class="bench-title">Pontos por rodada</h2>
            <div class="perf-chart"><canvas id="chart-pontos" aria-label="Pontos por rodada"></canvas></div>

            <?php if ($perf && $perf['top_scorers']): ?>
                <h2 class="bench-title">Jogadores que mais pontuaram</h2>
                <?= recapPlayerRank($perf['top_scorers'], 'total') ?>
            <?php endif; ?>
            <?php if ($perf && $perf['most_picked']): ?>
                <h2 class="bench-title">Jogadores mais escalados</h2>
                <?= recapPlayerRank($perf['most_picked'], 'count') ?>
            <?php endif; ?>
            <?php if ($perf && $perf['most_captain']): ?>
                <h2 class="bench-title">Jogadores que mais foram capitão</h2>
                <?= recapPlayerRank($perf['most_captain'], 'count') ?>
            <?php endif; ?>

            <div class="eg-actions">
                <a href="desempenho.php?id=<?= (int) $team['id'] ?>" class="btn btn-outline-secondary"><i class="fa-solid fa-chart-line"></i> Ver desempenho completo</a>
                <button type="button" class="btn btn-brand" id="eg-share" data-title="<?= e($teamName . ' na temporada ' . $season['year']) ?>"><i class="fa-solid fa-share-nodes"></i> Compartilhar</button>
            </div>

            <script>window.EG_HISTORY = <?= json_encode($recap['history'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>; window.EG_TEAMS = <?= (int) $recap['teams'] ?>;</script>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
