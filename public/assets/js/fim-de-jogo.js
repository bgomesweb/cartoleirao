(function () {
    var history = window.EG_HISTORY || [];
    var share = document.getElementById('eg-share');

    if (share) {
        share.addEventListener('click', function () {
            var data = { title: share.dataset.title, url: location.href };
            if (navigator.share) {
                navigator.share(data).catch(function () {});
            } else if (navigator.clipboard) {
                navigator.clipboard.writeText(location.href).then(function () { share.textContent = 'Link copiado!'; });
            }
        });
    }

    if (!window.Chart || !history.length) { return; }

    var labels = history.map(function (h) { return 'R' + h.round; });
    var fmt = function (v) { return Number(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    var tooltipTitle = function (i) { return 'Rodada ' + history[i[0].dataIndex].round; };

    new Chart(document.getElementById('chart-posicao'), {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Posição',
                data: history.map(function (h) { return h.position; }),
                borderColor: '#eb8202',
                backgroundColor: 'rgba(235, 130, 2, .15)',
                fill: true,
                stepped: false,
                tension: .25,
                pointRadius: 3,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { title: tooltipTitle, label: function (c) { return c.parsed.y + 'º na liga'; } } }
            },
            scales: {
                x: { grid: { display: false } },
                y: { reverse: true, min: 1, max: Math.max(window.EG_TEAMS || 2, 2), ticks: { precision: 0, callback: function (v) { return v + 'º'; } } }
            }
        }
    });

    new Chart(document.getElementById('chart-pontos'), {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Pontos',
                data: history.map(function (h) { return h.points; }),
                backgroundColor: history.map(function (h) { return h.round_rank === 1 ? '#e5a800' : '#00165a'; }),
                borderRadius: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { title: tooltipTitle, label: function (c) { return fmt(c.parsed.y) + ' pts · ' + history[c.dataIndex].round_rank + 'º na rodada'; } } }
            },
            scales: { x: { grid: { display: false } } }
        }
    });
})();
